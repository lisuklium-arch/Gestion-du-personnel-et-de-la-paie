<?php

require_once __DIR__ . '/../models/Paie.php';
require_once __DIR__ . '/../models/ParametreSysteme.php';
require_once __DIR__ . '/JournalService.php';
require_once __DIR__ . '/NotificationService.php';

/**
 * Bulletins de paie : calcul du mois, génération (brouillons), vérification et validation par le RH.
 * Le calcul fige aussi l'instantané des jours du mois (colonne de gauche du bulletin).
 */
class PaieService
{
    public const MOIS_FR = [1 => 'Janvier', 'Février', 'Mars', 'Avril', 'Mai', 'Juin', 'Juillet', 'Août', 'Septembre', 'Octobre', 'Novembre', 'Décembre'];
    public const CNPS_SALARIE_DEFAUT = 4.2;
    public const CNPS_PLAFOND_DEFAUT = 750000.0;
    public const CNPS_PATRONALE_DEFAUT = 11.2;
    public const SEUIL_ANOMALIE_DEFAUT = 30.0;
    /** Rubriques calculées par le système : jamais reprises depuis les rubriques de poste ou d'employé. */
    private const CODES_AUTO = ['CNPS', 'RET_ABSENCE', 'RET_AVANCE'];
    /** Libellés des codes de jour du bulletin. */
    public const CODES_JOUR = ['T' => 'Travaillé', 'A' => 'Absence non justifiée', 'J' => 'Absence justifiée', 'C' => 'Congé', 'F' => 'Jour férié', 'W' => 'Week-end', 'N' => 'Hors contrat'];

    private Paie $paie;
    private ParametreSysteme $parametres;
    private JournalService $journal;
    private NotificationService $notifications;
    /** @var callable(string):bool */
    private $estOuvrable;
    /** @var callable():DateTimeImmutable */
    private $aujourdhui;

    public function __construct(Paie $paie, ParametreSysteme $parametres, JournalService $journal, NotificationService $notifications, callable $estOuvrable, ?callable $aujourdhui = null)
    {
        $this->paie = $paie;
        $this->parametres = $parametres;
        $this->journal = $journal;
        $this->notifications = $notifications;
        $this->estOuvrable = $estOuvrable;
        $this->aujourdhui = $aujourdhui ?? static fn () => new DateTimeImmutable('today');
    }

    private function parametre(string $cle, float $defaut): float
    {
        $l = $this->parametres->trouver($cle);
        return ($l !== null && is_numeric($l['valeur'])) ? (float) $l['valeur'] : $defaut;
    }

    public static function libelleMois(int $annee, int $mois): string
    {
        return (self::MOIS_FR[$mois] ?? '') . ' ' . $annee;
    }

    /** Mois proposés : les 13 derniers, du plus récent au plus ancien. */
    public function moisProposes(): array
    {
        $d = $this->aujourdhui()->modify('first day of this month');
        $liste = [];
        for ($i = 0; $i < 13; $i++) {
            $liste[$d->format('Y-m')] = self::libelleMois((int) $d->format('Y'), (int) $d->format('n'));
            $d = $d->modify('-1 month');
        }
        return $liste;
    }

    private function aujourdhui(): DateTimeImmutable
    {
        return ($this->aujourdhui)();
    }

    /** Lit « AAAA-MM » ; null si invalide ou postérieur au mois courant. */
    public function lirePeriode($valeur): ?array
    {
        if (!is_string($valeur) || !preg_match('/^(\d{4})-(\d{2})$/', $valeur, $m)) {
            return null;
        }
        $a = (int) $m[1];
        $mo = (int) $m[2];
        if ($mo < 1 || $mo > 12 || $a < 2000 || sprintf('%04d-%02d', $a, $mo) > $this->aujourdhui()->format('Y-m')) {
            return null;
        }
        return [$a, $mo];
    }

    /**
     * Calcule la fiche d'un employé pour un mois, sans rien écrire.
     * @return array{erreur:string}|array{fiche:array,lignes:list<array>,hs_ids:list<int>,avance_ids:list<int>}
     */
    public function calculer(array $emp, int $annee, int $mois): array
    {
        $debut = sprintf('%04d-%02d-01', $annee, $mois);
        $dernier = (int) (new DateTimeImmutable($debut))->format('t');
        $fin = sprintf('%04d-%02d-%02d', $annee, $mois, $dernier);

        $contrat = $this->paie->contratPeriode((int) $emp['id'], $debut, $fin);
        if ($contrat === null) {
            return ['erreur' => 'Aucun contrat sur la période.'];
        }
        $salaire = (int) $contrat['salaire_base'];
        $fenDebut = max($debut, $contrat['date_debut'], $emp['date_embauche']);
        $fenFin = $contrat['date_fin'] !== null ? min($fin, $contrat['date_fin']) : $fin;

        $absences = [];
        foreach ($this->paie->absences((int) $emp['id'], $debut, $fin) as $a) {
            $absences[$a['date_absence']] = (int) $a['justifiee'] === 1;
        }
        $conges = $this->paie->conges((int) $emp['id'], $debut, $fin);

        $jours = [];
        $ouvMois = 0;
        $ouvFen = 0;
        $nT = $nA = $nJ = $nC = 0;
        for ($j = 1; $j <= $dernier; $j++) {
            $date = sprintf('%04d-%02d-%02d', $annee, $mois, $j);
            $semaine = (int) (new DateTimeImmutable($date))->format('N');
            $ouvre = $semaine < 6 && ($this->estOuvrable)($date);
            if ($ouvre) {
                $ouvMois++;
            }
            if ($date < $fenDebut || $date > $fenFin) {
                $jours[$j] = 'N';
                continue;
            }
            if ($semaine >= 6) {
                $jours[$j] = 'W';
            } elseif (!$ouvre) {
                $jours[$j] = 'F';
            } else {
                $ouvFen++;
                $enConge = false;
                foreach ($conges as $c) {
                    if ($date >= $c['date_debut'] && $date <= $c['date_fin']) {
                        $enConge = true;
                        break;
                    }
                }
                if ($enConge) {
                    $jours[$j] = 'C';
                    $nC++;
                } elseif (isset($absences[$date])) {
                    $jours[$j] = $absences[$date] ? 'J' : 'A';
                    $absences[$date] ? $nJ++ : $nA++;
                } else {
                    $jours[$j] = 'T';
                    $nT++;
                }
            }
        }

        $base = $ouvMois > 0 ? (int) round($salaire * $ouvFen / $ouvMois) : $salaire;
        $lignes = [];

        // Heures supplémentaires validées par le chef (montant figé à la validation).
        $hsIds = [];
        $hsHeures = 0.0;
        $hsMontant = 0;
        $tauxHs = null;
        foreach ($this->paie->heuresSupValidees((int) $emp['id'], $debut, $fin) as $h) {
            $hsIds[] = (int) $h['id'];
            $hsHeures += (float) $h['nb_heures'];
            $hsMontant += (int) $h['montant'];
            $tauxHs = $h['taux_majoration'] !== null ? (float) $h['taux_majoration'] : $tauxHs;
        }
        if ($hsIds) {
            $lignes[] = $this->ligne(null, 'Heures supplémentaires', 'prime', $hsHeures, $tauxHs, $hsMontant, 'auto', count($hsIds) . ' déclaration(s) validée(s)');
        }

        // Rubriques du poste, surchargées par celles de l'employé.
        $rubriques = [];
        foreach ($this->paie->rubriquesPoste((int) $emp['poste_id']) as $r) {
            $rubriques[$r['id']] = $r + ['origine' => 'poste'];
        }
        foreach ($this->paie->rubriquesEmploye((int) $emp['id'], $debut, $fin) as $r) {
            $rubriques[$r['id']] = $r + ['origine' => 'employe'];
        }
        $primes = 0;
        $retRub = 0;
        foreach ($rubriques as $r) {
            if (in_array($r['code'], self::CODES_AUTO, true)) {
                continue;
            }
            $pct = $r['mode_calcul'] === 'pourcentage';
            $m = $pct ? (int) round($base * (float) $r['montant'] / 100) : (int) round((float) $r['montant']);
            $lignes[] = $this->ligne((int) $r['id'], $r['libelle'], $r['nature'], $pct ? $base : null, $pct ? (float) $r['montant'] : null, $m, $r['origine'], null);
            $r['nature'] === 'prime' ? $primes += $m : $retRub += $m;
        }

        $brut = $base + $hsMontant + $primes;

        // Retenues automatiques.
        $retenues = $retRub;
        if ($nA > 0 && $ouvMois > 0) {
            $m = (int) round($salaire * $nA / $ouvMois);
            $rub = $this->paie->rubriqueParCode('RET_ABSENCE');
            $lignes[] = $this->ligne($rub['id'] ?? null, 'Retenue pour absence non justifiée', 'retenue', (float) $nA, null, $m, 'auto', $nA . ' jour(s) sur ' . $ouvMois);
            $retenues += $m;
        }
        $tauxS = $this->parametre('cotisation_cnps_pct', self::CNPS_SALARIE_DEFAUT);
        $tauxP = $this->parametre('cotisation_cnps_patronale_pct', self::CNPS_PATRONALE_DEFAUT);
        $plafond = $this->parametre('cotisation_cnps_plafond', self::CNPS_PLAFOND_DEFAUT);
        $assiette = $plafond > 0 ? min($brut, (int) round($plafond)) : $brut;
        $employeur = 0;
        if ($assiette > 0 && ($tauxS > 0 || $tauxP > 0)) {
            $m = (int) round($assiette * $tauxS / 100);
            $employeur = (int) round($assiette * $tauxP / 100);
            $rub = $this->paie->rubriqueParCode('CNPS');
            $lignes[] = $this->ligne($rub['id'] ?? null, 'Cotisation CNPS', 'retenue', (float) $assiette, $tauxS, $m, 'auto', $assiette < $brut ? 'Assiette plafonnée' : null, $employeur);
            $retenues += $m;
        }
        $avIds = [];
        $rubAv = null;
        foreach ($this->paie->avancesARetenir((int) $emp['id'], $annee, $mois) as $a) {
            $rubAv = $rubAv ?? ($this->paie->rubriqueParCode('RET_AVANCE') ?? ['id' => null]);
            $avIds[] = (int) $a['id'];
            $lignes[] = $this->ligne($rubAv['id'], 'Remboursement d’avance', 'retenue', null, null, (int) $a['montant'], 'avance', 'AV-' . str_pad((string) $a['id'], 4, '0', STR_PAD_LEFT));
            $retenues += (int) $a['montant'];
        }

        return [
            'fiche' => [
                'employe_id' => (int) $emp['id'], 'contrat_id' => (int) $contrat['id'], 'annee' => $annee, 'mois' => $mois,
                'salaire_base' => $base, 'total_heures_sup' => $hsMontant, 'salaire_brut' => $brut, 'total_primes' => $primes,
                'total_retenues' => $retenues, 'salaire_net' => $brut - $retenues,
                'jours_ouvrables' => $ouvFen, 'jours_travailles' => $nT, 'jours_absence' => $nA, 'jours_absence_justifiee' => $nJ,
                'jours_conge' => $nC, 'jours_json' => json_encode($jours), 'cotisations_employeur' => $employeur,
            ],
            'lignes' => $lignes,
            'hs_ids' => $hsIds,
            'avance_ids' => $avIds,
        ];
    }

    private function ligne(?int $rubriqueId, string $libelle, string $nature, ?float $base, ?float $taux, int $montant, string $origine, ?string $justification, ?int $employeur = null): array
    {
        return ['rubrique_id' => $rubriqueId, 'libelle' => $libelle, 'nature' => $nature, 'base_calcul' => $base, 'taux' => $taux,
            'montant' => $montant, 'montant_employeur' => $employeur, 'origine' => $origine, 'justification' => $justification];
    }

    /** Génère (ou régénère) les brouillons du mois ; les fiches vérifiées ou validées ne sont jamais touchées. */
    public function generer(int $auteurId, $periode, ?int $employeId = null): array
    {
        $p = $this->lirePeriode($periode);
        if ($p === null) {
            return ['ok' => false, 'message' => 'Choisissez un mois valide (pas dans le futur).'];
        }
        [$annee, $mois] = $p;
        if ($this->paie->cloture($annee, $mois) !== null) {
            return ['ok' => false, 'message' => 'Ce mois est clôturé : la paie ne peut plus être générée.'];
        }
        $fin = (new DateTimeImmutable(sprintf('%04d-%02d-01', $annee, $mois)))->format('Y-m-t');

        $crees = 0;
        $regeneres = 0;
        $verrouillees = 0;
        $ignores = [];
        $this->paie->commencer();
        try {
            foreach ($this->paie->employesAPayer($fin, $employeId) as $emp) {
                $existante = $this->paie->ficheExistante((int) $emp['id'], $annee, $mois);
                if ($existante !== null && $existante['statut'] !== 'brouillon') {
                    $verrouillees++;
                    continue;
                }
                if ($existante !== null) {
                    $this->paie->supprimerBrouillon((int) $existante['id']);
                }
                $calc = $this->calculer($emp, $annee, $mois);
                if (isset($calc['erreur'])) {
                    $ignores[] = $emp['prenom'] . ' ' . $emp['nom'] . ' (' . $calc['erreur'] . ')';
                    continue;
                }
                $id = $this->paie->creerFiche($calc['fiche']);
                foreach ($calc['lignes'] as $l) {
                    $this->paie->creerLigne($id, $l);
                }
                $this->paie->lierHeuresSup($calc['hs_ids'], $id);
                $this->paie->lierAvances($calc['avance_ids'], $id);
                $existante !== null ? $regeneres++ : $crees++;
            }
            $this->paie->valider();
        } catch (Throwable $e) {
            $this->paie->annuler();
            error_log('Génération de la paie : ' . $e->getMessage());
            return ['ok' => false, 'message' => 'La génération a échoué ; aucune fiche n’a été modifiée.'];
        }

        $this->journal->enregistrer($auteurId, 'generation_paie', 'fiche_paie', null, null, [
            'periode' => sprintf('%04d-%02d', $annee, $mois), 'creees' => $crees, 'regenerees' => $regeneres, 'verrouillees' => $verrouillees,
        ]);

        $msg = ($crees + $regeneres) . ' fiche(s) générée(s) pour ' . mb_strtolower(self::libelleMois($annee, $mois));
        if ($regeneres > 0) {
            $msg .= ' (dont ' . $regeneres . ' brouillon(s) recalculé(s))';
        }
        $msg .= '.';
        if ($verrouillees > 0) {
            $msg .= ' ' . $verrouillees . ' fiche(s) déjà vérifiée(s) ou validée(s) conservée(s).';
        }
        if ($ignores) {
            $msg .= ' Ignoré(s) : ' . implode(', ', $ignores) . '.';
        }
        return ['ok' => true, 'message' => $msg, 'creees' => $crees, 'regenerees' => $regeneres];
    }

    private const ACTIONS = [
        'verifier' => ['brouillon', 'verifiee', 'verification_fiche_paie', 'vérifiée'],
        'valider'  => ['verifiee', 'validee', 'validation_fiche_paie', 'validée'],
        'rouvrir'  => ['verifiee', 'brouillon', 'reouverture_fiche_paie', 'remise en brouillon'],
    ];

    public function changer(int $auteurId, string $action, int $id): array
    {
        if (!isset(self::ACTIONS[$action])) {
            return ['ok' => false, 'message' => 'Action inconnue.'];
        }
        [$depuis, $vers, $journal, $libelle] = self::ACTIONS[$action];
        $f = $this->paie->trouverFiche($id);
        if ($f === null) {
            return ['ok' => false, 'message' => 'Fiche introuvable.', 'http' => 404];
        }
        if ($f['statut'] !== $depuis) {
            return ['ok' => false, 'message' => 'Cette fiche n’est pas à l’état attendu (état actuel : ' . $f['statut'] . ').'];
        }
        if ($action === 'verifier' && (int) $f['salaire_net'] < 0) {
            return ['ok' => false, 'message' => 'Net négatif : les retenues dépassent le brut. Corrigez avant de vérifier (avance, absences).'];
        }
        if (!$this->paie->changerStatut($id, $depuis, $vers, $auteurId)) {
            return ['ok' => false, 'message' => 'La fiche a déjà été modifiée par quelqu’un d’autre.'];
        }
        $this->journal->enregistrer($auteurId, $journal, 'fiche_paie', $id, ['statut' => $depuis], ['statut' => $vers]);

        if ($action === 'valider') {
            $this->notifications->notifier(
                (int) $f['utilisateur_id'], 'fiche_paie', 'Bulletin de paie disponible',
                'Votre bulletin de ' . mb_strtolower(self::libelleMois((int) $f['annee'], (int) $f['mois'])) . ' est disponible.',
                '/views/employe/fiche_paie_detail_employe.php?id=' . $id
            );
        }
        return ['ok' => true, 'message' => 'Fiche de ' . $f['prenom'] . ' ' . $f['nom'] . ' ' . $libelle . '.'];
    }

    /** Applique l'action à toutes les fiches du mois qui sont à l'état de départ. */
    public function changerTout(int $auteurId, string $action, $periode): array
    {
        $p = $this->lirePeriode($periode);
        if ($p === null || !isset(self::ACTIONS[$action]) || $action === 'rouvrir') {
            return ['ok' => false, 'message' => 'Demande invalide.'];
        }
        $ok = 0;
        $refus = 0;
        foreach ($this->paie->idsParStatut($p[0], $p[1], self::ACTIONS[$action][0]) as $id) {
            $this->changer($auteurId, $action, $id)['ok'] ? $ok++ : $refus++;
        }
        if ($ok + $refus === 0) {
            return ['ok' => false, 'message' => 'Aucune fiche à traiter pour ce mois.'];
        }
        return ['ok' => $ok > 0, 'message' => $ok . ' fiche(s) ' . self::ACTIONS[$action][3] . '(s)' . ($refus ? ', ' . $refus . ' refusée(s) (net négatif ou déjà modifiée)' : '') . '.'];
    }

    /** Liste du mois avec anomalies (net négatif ou écart important par rapport au mois précédent). */
    public function tableau(int $annee, int $mois, ?int $departementId): array
    {
        $seuil = $this->parametre('seuil_anomalie_net_pct', self::SEUIL_ANOMALIE_DEFAUT);
        $fiches = $this->paie->listerFiches($annee, $mois, $departementId);
        foreach ($fiches as &$f) {
            $f['anomalie'] = null;
            $net = (int) $f['salaire_net'];
            if ($net < 0) {
                $f['anomalie'] = 'Net négatif';
            } else {
                $prec = $this->paie->netPrecedent((int) $f['employe_id'], $annee, $mois);
                if ($prec !== null && $prec > 0 && abs($net - $prec) / $prec * 100 > $seuil) {
                    $f['anomalie'] = 'Écart de ' . (int) round(($net - $prec) / $prec * 100) . ' % vs mois précédent';
                }
            }
        }
        unset($f);

        $c = $this->paie->compteurs($annee, $mois);
        $fin = (new DateTimeImmutable(sprintf('%04d-%02d-01', $annee, $mois)))->format('Y-m-t');
        $total = array_sum(array_column($c, 'nb'));
        return [
            'fiches' => $fiches,
            'compteurs' => $c,
            'total' => $total,
            'net_total' => array_sum(array_column($c, 'net')),
            'a_generer' => max(0, count($this->paie->employesAPayer($fin)) - $total),
            'cloture' => $this->paie->cloture($annee, $mois),
        ];
    }

    /** Bulletin complet prêt à afficher. */
    public function bulletin(int $id): ?array
    {
        $f = $this->paie->trouverFiche($id);
        if ($f === null) {
            return null;
        }
        $gains = [];
        $retenues = [];
        foreach ($this->paie->lignesFiche($id) as $l) {
            $l['nature'] === 'prime' ? $gains[] = $l : $retenues[] = $l;
        }
        $jours = json_decode((string) $f['jours_json'], true);
        return [
            'fiche' => $f,
            'gains' => $gains,
            'retenues' => $retenues,
            'jours' => is_array($jours) ? $jours : [],
            'cumuls' => $this->paie->cumulsAnnee((int) $f['employe_id'], (int) $f['annee'], (int) $f['mois']),
            'solde' => $this->paie->soldeConges((int) $f['employe_id'], (int) $f['annee']),
            'periode' => self::libelleMois((int) $f['annee'], (int) $f['mois']),
            'reference' => sprintf('FP-%04d-%02d-%04d', $f['annee'], $f['mois'], $f['id']),
        ];
    }

    /** Bulletins validés d'un employé (les brouillons ne sont jamais visibles). */
    public function bulletinsEmploye(int $employeId): array
    {
        return $this->paie->listerValideesEmploye($employeId);
    }

    /** Bulletin d'un employé : uniquement le sien et seulement s'il est validé. */
    public function bulletinPourEmploye(int $id, int $employeId): ?array
    {
        $b = $this->bulletin($id);
        if ($b === null || (int) $b['fiche']['employe_id'] !== $employeId || !in_array($b['fiche']['statut'], ['validee', 'archivee'], true)) {
            return null;
        }
        return $b;
    }

    /**
     * Clôture le mois : toutes les fiches doivent être validées ; elles passent à « archivée » (plus aucune modification).
     * Irréversible. $forcer autorise la clôture même si des employés n'ont pas de fiche.
     */
    public function cloturer(int $auteurId, $periode, bool $forcer = false): array
    {
        $p = $this->lirePeriode($periode);
        if ($p === null) {
            return ['ok' => false, 'message' => 'Choisissez un mois valide.'];
        }
        [$annee, $mois] = $p;
        if ($this->paie->cloture($annee, $mois) !== null) {
            return ['ok' => false, 'message' => 'Ce mois est déjà clôturé.'];
        }
        $c = $this->paie->compteurs($annee, $mois);
        $total = array_sum(array_column($c, 'nb'));
        if ($total === 0) {
            return ['ok' => false, 'message' => 'Aucune fiche à clôturer pour ce mois.'];
        }
        $enCours = (int) ($c['brouillon']['nb'] ?? 0) + (int) ($c['verifiee']['nb'] ?? 0);
        if ($enCours > 0) {
            return ['ok' => false, 'message' => $enCours . ' fiche(s) ne sont pas encore validées : validez-les avant de clôturer.'];
        }
        $fin = (new DateTimeImmutable(sprintf('%04d-%02d-01', $annee, $mois)))->format('Y-m-t');
        $manquants = max(0, count($this->paie->employesAPayer($fin)) - $total);
        if ($manquants > 0 && !$forcer) {
            return ['ok' => false, 'message' => $manquants . ' employé(s) n’ont pas de fiche pour ce mois. Générez-les, ou confirmez la clôture malgré tout.', 'manquants' => $manquants];
        }
        $brut = array_sum(array_column($c, 'brut'));
        $net = array_sum(array_column($c, 'net'));
        $this->paie->commencer();
        try {
            $this->paie->creerCloture($annee, $mois, $auteurId, $total, $brut, $net);
            $this->paie->archiverMois($annee, $mois);
            $this->paie->valider();
        } catch (Throwable $e) {
            $this->paie->annuler();
            error_log('Clôture de la paie : ' . $e->getMessage());
            return ['ok' => false, 'message' => 'La clôture a échoué ; rien n’a été modifié.'];
        }
        $this->journal->enregistrer($auteurId, 'cloture_paie', 'fiche_paie', null, null,
            ['periode' => sprintf('%04d-%02d', $annee, $mois), 'fiches' => $total, 'brut' => $brut, 'net' => $net, 'sans_fiche' => $manquants]);
        return ['ok' => true, 'message' => self::libelleMois($annee, $mois) . ' clôturé : ' . $total . ' fiche(s) archivée(s), net total ' . number_format($net, 0, ',', "\u{00A0}") . ' FCFA.'];
    }

    /** Données des graphiques : masse salariale de l'année et répartition du mois par département. */
    public function statistiques(int $annee, int $mois): array
    {
        $parMois = [];
        foreach ($this->paie->totauxParMois($annee) as $l) {
            $parMois[(int) $l['mois']] = $l;
        }
        $labels = [];
        $brut = [];
        $net = [];
        $retenues = [];
        $employeur = [];
        $fiches = [];
        for ($m = 1; $m <= 12; $m++) {
            $labels[] = ['Janv.', 'Févr.', 'Mars', 'Avr.', 'Mai', 'Juin', 'Juil.', 'Août', 'Sept.', 'Oct.', 'Nov.', 'Déc.'][$m - 1];
            $l = $parMois[$m] ?? null;
            $brut[] = (int) ($l['brut'] ?? 0);
            $net[] = (int) ($l['net'] ?? 0);
            $retenues[] = (int) ($l['retenues'] ?? 0);
            $employeur[] = (int) ($l['employeur'] ?? 0);
            $fiches[] = (int) ($l['nb'] ?? 0);
        }
        $dep = $this->paie->totauxParDepartement($annee, $mois);
        return [
            'annee' => $annee, 'mois' => $mois, 'mois_libelle' => self::libelleMois($annee, $mois),
            'labels' => $labels, 'brut' => $brut, 'net' => $net, 'retenues' => $retenues, 'employeur' => $employeur, 'fiches' => $fiches,
            'departements' => [
                'noms' => array_column($dep, 'nom'),
                'net' => array_map('intval', array_column($dep, 'net')),
                'brut' => array_map('intval', array_column($dep, 'brut')),
                'effectifs' => array_map('intval', array_column($dep, 'nb')),
            ],
        ];
    }
}
