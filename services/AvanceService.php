<?php

require_once __DIR__ . '/../models/AvanceSalaire.php';
require_once __DIR__ . '/../models/ParametreSysteme.php';
require_once __DIR__ . '/JournalService.php';
require_once __DIR__ . '/NotificationService.php';
require_once __DIR__ . '/AvanceJustificatifStorage.php';

/** Avances de salaire : règles métier côté employé. */
class AvanceService
{
    public const MONTANT_MIN = 1000;
    public const PAS_MONTANT = 1000;
    public const MAX_JUSTIFICATIFS = 2;
    public const MOIS_FR = [1 => 'Janvier', 'Février', 'Mars', 'Avril', 'Mai', 'Juin', 'Juillet', 'Août', 'Septembre', 'Octobre', 'Novembre', 'Décembre'];

    private AvanceSalaire $avances;
    private ParametreSysteme $parametres;
    private JournalService $journal;
    private NotificationService $notifications;
    private AvanceJustificatifStorage $stockage;

    public function __construct(
        AvanceSalaire $avances,
        ParametreSysteme $parametres,
        JournalService $journal,
        NotificationService $notifications,
        AvanceJustificatifStorage $stockage
    ) {
        $this->avances = $avances;
        $this->parametres = $parametres;
        $this->journal = $journal;
        $this->notifications = $notifications;
        $this->stockage = $stockage;
    }

    /** Paramètres de la politique d'avance, avec valeurs par défaut si la clé est absente. */
    public function politique(): array
    {
        $lire = function (string $cle, int $defaut): int {
            $ligne = $this->parametres->trouver($cle);
            return ($ligne !== null && ctype_digit((string) $ligne['valeur'])) ? (int) $ligne['valeur'] : $defaut;
        };
        return [
            'pct_max'         => max(1, min(100, $lire('avance_max_pct_salaire', 50))),
            'ouvertes_max'    => max(1, $lire('avance_max_demandes_ouvertes', 1)),
            'mois_max'        => max(1, min(12, $lire('avance_mois_max_retenue', 3))),
            'jour_limite'     => max(0, min(28, $lire('avance_jour_limite_demande', 0))),
        ];
    }

    public function libelleMois(int $annee, int $mois): string
    {
        return self::MOIS_FR[$mois] . ' ' . $annee;
    }

    /** Plafond d'une avance (multiple de 1 000), ou null si l'employé n'a pas de contrat en cours. */
    public function plafond(int $employeId): ?int
    {
        $base = $this->avances->salaireBaseActif($employeId);
        if ($base === null) {
            return null;
        }
        $brut = (int) floor($base * $this->politique()['pct_max'] / 100);
        return intdiv($brut, self::PAS_MONTANT) * self::PAS_MONTANT;
    }

    /**
     * Mois de retenue proposés, calculés à partir de la date du jour.
     * Par défaut le mois suivant ; le mois en cours seulement si un jour limite est fixé et pas encore dépassé.
     * Un mois dont la fiche de l'employé est déjà validée ou archivée n'est jamais proposé.
     * @return array<int,array{annee:int,mois:int,valeur:string,libelle:string}>
     */
    public function moisProposes(int $employeId, ?DateTimeImmutable $aujourdhui = null): array
    {
        $aujourdhui = $aujourdhui ?? new DateTimeImmutable('today');
        $politique = $this->politique();
        $courant = $aujourdhui->modify('first day of this month');
        $debut = ($politique['jour_limite'] > 0 && (int) $aujourdhui->format('j') <= $politique['jour_limite'])
            ? $courant : $courant->modify('+1 month');

        $mois = [];
        for ($i = 0; $i < 24 && count($mois) < $politique['mois_max']; $i++) {
            $m = $debut->modify('+' . $i . ' month');
            $a = (int) $m->format('Y');
            $n = (int) $m->format('n');
            if ($this->avances->ficheFigee($employeId, $a, $n)) {
                continue;
            }
            $mois[] = ['annee' => $a, 'mois' => $n, 'valeur' => sprintf('%04d-%02d', $a, $n), 'libelle' => $this->libelleMois($a, $n)];
        }
        return $mois;
    }

    /** Tout ce dont l'écran employé a besoin, lu en base. */
    public function etat(int $employeId, ?DateTimeImmutable $aujourdhui = null): array
    {
        $politique = $this->politique();
        $ouvertes = $this->avances->compterOuvertes($employeId);
        $plafond = $this->plafond($employeId);
        $mois = $this->moisProposes($employeId, $aujourdhui);

        $blocage = null;
        if ($plafond === null) {
            $blocage = 'Aucun contrat en cours : une avance ne peut pas être demandée.';
        } elseif ($plafond < self::MONTANT_MIN) {
            $blocage = 'Votre salaire de base ne permet pas de demander une avance.';
        } elseif ($ouvertes >= $politique['ouvertes_max']) {
            $blocage = $politique['ouvertes_max'] === 1
                ? 'Une demande est déjà en attente de traitement par la RH. Vous pourrez en déposer une autre après sa décision, ou l’annuler.'
                : 'Vous avez atteint le maximum de ' . $politique['ouvertes_max'] . ' demandes en attente.';
        } elseif ($mois === []) {
            $blocage = 'Aucun mois de retenue n’est disponible pour le moment.';
        }

        return [
            'politique'     => $politique,
            'plafond'       => $plafond,
            'ouvertes'      => $ouvertes,
            'mois'          => $mois,
            'blocage'       => $blocage,
            'peut_demander' => $blocage === null,
            'totaux'        => $this->avances->totauxParStatut($employeId),
            'historique'    => $this->avances->listerParEmploye($employeId),
        ];
    }

    /**
     * @param array $post  champs du formulaire (montant, mois_retenue, motif)
     * @param array $files $_FILES
     * @return array{ok:bool,message:string,http?:int,id?:int}
     */
    public function demander(int $employeId, int $auteurId, array $post, array $files, ?DateTimeImmutable $aujourdhui = null): array
    {
        $etat = $this->etat($employeId, $aujourdhui);
        $echec = static fn (string $m, int $http = 422): array => ['ok' => false, 'message' => $m, 'http' => $http];

        if (!$etat['peut_demander']) {
            return $echec($etat['blocage'], 409);
        }

        $brut = $post['montant'] ?? '';
        $brut = is_string($brut) ? trim($brut) : '';
        if (!preg_match('/^\d{1,9}$/', $brut)) {
            return $echec('Saisissez un montant en francs CFA, sans décimale.');
        }
        $montant = (int) $brut;
        if ($montant < self::MONTANT_MIN || $montant % self::PAS_MONTANT !== 0) {
            return $echec('Le montant doit être d’au moins ' . self::formaterMontant(self::MONTANT_MIN) . ' et un multiple de ' . self::formaterMontant(self::PAS_MONTANT) . '.');
        }
        if ($montant > $etat['plafond']) {
            return $echec('Le montant dépasse votre plafond de ' . self::formaterMontant($etat['plafond']) . ' (' . $etat['politique']['pct_max'] . ' % du salaire de base).');
        }

        $valeurMois = $post['mois_retenue'] ?? '';
        $choisi = null;
        foreach ($etat['mois'] as $m) {
            if ($m['valeur'] === $valeurMois) {
                $choisi = $m;
            }
        }
        if ($choisi === null) {
            return $echec('Choisissez un mois de retenue parmi ceux proposés.');
        }

        $motif = $post['motif'] ?? '';
        $motif = is_string($motif) ? trim(preg_replace('/\s+/u', ' ', $motif)) : '';
        if (mb_strlen($motif) < 5 || mb_strlen($motif) > 255) {
            return $echec('Le motif doit contenir entre 5 et 255 caractères.');
        }

        // Contrôle des fichiers avant toute écriture en base.
        $fichiers = [];
        try {
            for ($i = 1; $i <= self::MAX_JUSTIFICATIFS; $i++) {
                $c = isset($files['justificatif_' . $i]) && is_array($files['justificatif_' . $i])
                    ? $this->stockage->controler($files['justificatif_' . $i]) : null;
                if ($c !== null) {
                    $fichiers[] = $c;
                }
            }
        } catch (RuntimeException $e) {
            return $echec($e->getMessage());
        }

        $enregistres = [];
        try {
            $id = $this->avances->transaction(function () use ($employeId, $montant, $motif, $choisi, $fichiers, &$enregistres, $etat) {
                $this->avances->verrouillerEmploye($employeId);
                // Revérifié sous verrou : deux envois simultanés ne peuvent pas dépasser la limite.
                if ($this->avances->compterOuvertes($employeId) >= $etat['politique']['ouvertes_max']) {
                    throw new DomainException('Une demande est déjà en attente de traitement par la RH.');
                }
                $id = $this->avances->creer($employeId, $montant, $motif, $choisi['annee'], $choisi['mois']);
                foreach ($fichiers as $f) {
                    $chemin = $this->stockage->enregistrer($f, $id);
                    $enregistres[] = $chemin;
                    $this->avances->rattacherJustificatif($id, $f['nom'], $chemin, $f['mime'], $f['taille']);
                }
                return $id;
            });
        } catch (DomainException $e) {
            return $echec($e->getMessage(), 409);
        } catch (Throwable $e) {
            foreach ($enregistres as $chemin) {
                $this->stockage->supprimer($chemin);
            }
            error_log('Avance : ' . $e->getMessage());
            return $echec('La demande n’a pas pu être enregistrée. Réessayez.', 500);
        }

        $this->journal->enregistrer($auteurId, 'demande_avance', 'avance_salaire', $id, null, [
            'montant' => $montant, 'retenue' => $choisi['valeur'], 'justificatifs' => count($fichiers),
        ]);
        foreach ($this->avances->idsUtilisateursRh() as $rhId) {
            $this->notifications->notifier(
                $rhId, 'avance_demande', 'Nouvelle demande d’avance',
                'Une demande de ' . self::formaterMontant($montant) . ' est en attente (retenue : ' . $choisi['libelle'] . ').',
                '/views/rh/demandes_rh.php?type=avances'
            );
        }

        return ['ok' => true, 'message' => 'Demande d’avance envoyée. La RH la traitera prochainement.', 'id' => $id];
    }

    /** @return array{ok:bool,message:string,http?:int} */
    public function annuler(int $employeId, int $auteurId, int $avanceId): array
    {
        $avance = $this->avances->trouver($avanceId);
        // Une demande d'un autre employé est traitée comme inexistante.
        if ($avance === null || (int) $avance['employe_id'] !== $employeId) {
            return ['ok' => false, 'message' => 'Demande introuvable.', 'http' => 404];
        }
        if (!$this->avances->annuler($avanceId, $employeId)) {
            return ['ok' => false, 'message' => 'Cette demande a déjà été traitée : elle ne peut plus être annulée.', 'http' => 409];
        }
        $this->journal->enregistrer($auteurId, 'annulation_avance', 'avance_salaire', $avanceId,
            ['statut' => 'en_attente'], ['statut' => 'annulee', 'montant' => (int) $avance['montant']]);
        return ['ok' => true, 'message' => 'Demande annulée.'];
    }

    public static function formaterMontant(int $n): string
    {
        return number_format($n, 0, ',', ' ') . ' FCFA';
    }
}
