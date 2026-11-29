<?php

require_once __DIR__ . '/../models/HeureSup.php';
require_once __DIR__ . '/../models/EquipeChef.php';
require_once __DIR__ . '/../models/ParametreSysteme.php';
require_once __DIR__ . '/JournalService.php';
require_once __DIR__ . '/NotificationService.php';

/**
 * Heures supplémentaires déclarées par le chef pour son équipe.
 * Elles commencent toujours à l'heure de fin de journée (paramètre) : seule l'heure de fin est saisie.
 */
class HeuresSupService
{
    public const DEBUT_DEFAUT = 18.0;     // heures décimales
    public const FIN_MAX_DEFAUT = 21.0;
    public const MAJORATION_DEFAUT = 25.0;
    public const PAS_MINUTES = 15;

    private HeureSup $heures;
    private EquipeChef $equipe;
    private ParametreSysteme $parametres;
    private JournalService $journal;
    private NotificationService $notifications;
    /** @var callable(string):bool */
    private $estOuvrable;

    public function __construct(HeureSup $heures, EquipeChef $equipe, ParametreSysteme $parametres, JournalService $journal, NotificationService $notifications, callable $estOuvrable)
    {
        $this->heures = $heures;
        $this->equipe = $equipe;
        $this->parametres = $parametres;
        $this->journal = $journal;
        $this->notifications = $notifications;
        $this->estOuvrable = $estOuvrable;
    }

    private function parametre(string $cle, float $defaut): float
    {
        $l = $this->parametres->trouver($cle);
        return ($l !== null && is_numeric($l['valeur'])) ? (float) $l['valeur'] : $defaut;
    }

    public static function formaterMinutes(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }

    /** @return array{debut_min:int,fin_max_min:int,debut:string,fin_max:string,majoration:float} */
    public function config(): array
    {
        $debut = (int) round($this->parametre('heures_sup_heure_debut', self::DEBUT_DEFAUT) * 60);
        $finMax = (int) round($this->parametre('heures_sup_heure_fin_max', self::FIN_MAX_DEFAUT) * 60);
        return [
            'debut_min' => $debut, 'fin_max_min' => $finMax,
            'debut' => self::formaterMinutes($debut), 'fin_max' => self::formaterMinutes($finMax),
            'majoration' => $this->parametre('majoration_heures_sup_pct', self::MAJORATION_DEFAUT),
        ];
    }

    public static function formaterDuree(float $heures): string
    {
        $min = (int) round($heures * 60);
        return intdiv($min, 60) . ' h' . ($min % 60 ? ' ' . sprintf('%02d', $min % 60) : '');
    }

    /** Membres de l'équipe pour lesquels on peut déclarer des heures (le chef lui-même est exclu). */
    public function membresDeclarables(array $chef): array
    {
        return array_values(array_filter(
            $this->equipe->membres((int) $chef['departement_id']),
            static fn (array $m): bool => $m['statut'] === 'actif' && (int) $m['id'] !== (int) $chef['id']
        ));
    }

    /** @return array{ok:bool,message:string,http?:int,id?:int} */
    public function declarer(int $utilisateurId, array $chef, int $employeId, string $date, string $heureFin, string $motif, ?DateTimeImmutable $maintenant = null): array
    {
        $echec = static fn (string $m, int $http = 422): array => ['ok' => false, 'message' => $m, 'http' => $http];
        $maintenant = $maintenant ?? new DateTimeImmutable('now');
        $cfg = $this->config();
        if ($cfg['fin_max_min'] <= $cfg['debut_min']) {
            return $echec('Les paramètres des heures supplémentaires sont incohérents : contactez la RH.', 500);
        }

        $membre = $this->equipe->trouverMembre($employeId, (int) $chef['departement_id']);
        if ($membre === null || $membre['statut'] !== 'actif' || (int) $membre['id'] === (int) $chef['id']) {
            return $echec('Employé introuvable dans votre équipe.', 404);
        }

        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (!$d || $d->format('Y-m-d') !== $date) {
            return $echec('Indiquez une date valide.');
        }
        if ($date > $maintenant->format('Y-m-d')) {
            return $echec('La date ne peut pas être dans le futur.');
        }
        if ($date < $membre['date_embauche']) {
            return $echec('La date précède l’embauche de l’employé.');
        }
        if (!($this->estOuvrable)($date)) {
            return $echec('Le ' . $d->format('d/m/Y') . ' n’est pas un jour ouvrable (week-end ou jour férié).');
        }

        if (!preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $heureFin, $t)) {
            return $echec('Indiquez une heure de fin valide (HH:MM).');
        }
        $fin = (int) $t[1] * 60 + (int) $t[2];
        if ($fin % self::PAS_MINUTES !== 0) {
            return $echec('L’heure de fin doit être un multiple de ' . self::PAS_MINUTES . ' minutes.');
        }
        if ($fin > $cfg['fin_max_min']) {
            return $echec('Les heures supplémentaires ne peuvent pas dépasser ' . $cfg['fin_max'] . '.');
        }
        if ($fin <= $cfg['debut_min']) {
            return $echec('L’heure de fin doit être après ' . $cfg['debut'] . ', heure à laquelle commencent les heures supplémentaires.');
        }
        if ($date === $maintenant->format('Y-m-d') && $fin > (int) $maintenant->format('G') * 60 + (int) $maintenant->format('i')) {
            return $echec('L’heure de fin ne peut pas être dans le futur.');
        }

        $motif = trim(preg_replace('/\s+/u', ' ', $motif));
        if (mb_strlen($motif) < 5 || mb_strlen($motif) > 255) {
            return $echec('Le motif doit contenir entre 5 et 255 caractères.');
        }

        if ($this->equipe->ficheFigee($employeId, $date)) {
            return $echec('La fiche de paie de ce mois est déjà validée : des heures ne peuvent plus être ajoutées.', 409);
        }
        if ($this->equipe->enConge($employeId, $date) || $this->equipe->absenceExiste($employeId, $date)) {
            return $echec('Cet employé était absent ou en congé ce jour-là.', 409);
        }
        if ($this->heures->existeJour($employeId, $date)) {
            return $echec('Des heures supplémentaires sont déjà déclarées pour cet employé à cette date.', 409);
        }

        $nb = round(($fin - $cfg['debut_min']) / 60, 2);
        try {
            $id = $this->heures->creer($employeId, $date, $nb, $motif);
        } catch (PDOException $e) {
            error_log('Heures sup : ' . $e->getMessage());
            return $echec('La déclaration n’a pas pu être enregistrée. Réessayez.', 500);
        }

        $this->journal->enregistrer($utilisateurId, 'declaration_heures_sup', 'heure_supplementaire', $id, null,
            ['employe_id' => $employeId, 'date' => $date, 'debut' => $cfg['debut'], 'fin' => $heureFin, 'heures' => $nb]);
        $this->notifications->notifier((int) $membre['utilisateur_id'], 'hs_declaree', 'Heures supplémentaires déclarées',
            'Votre chef a déclaré ' . self::formaterDuree($nb) . ' supplémentaires le ' . $d->format('d/m/Y') . '.');

        return ['ok' => true, 'message' => 'Heures supplémentaires enregistrées (' . self::formaterDuree($nb) . '). Elles seront transmises à la paie après validation.', 'id' => $id];
    }

    /** @return array{ok:bool,message:string,http?:int} */
    public function valider(int $utilisateurId, array $chef, int $id): array
    {
        $echec = static fn (string $m, int $http = 422): array => ['ok' => false, 'message' => $m, 'http' => $http];
        $hs = $this->heures->trouverDetail($id);
        if ($hs === null || (int) $hs['departement_id'] !== (int) $chef['departement_id']) {
            return $echec('Déclaration introuvable.', 404);
        }
        if ($hs['statut'] !== 'saisie') {
            return $echec('Cette déclaration a déjà été traitée.', 409);
        }
        if ($this->equipe->ficheFigee((int) $hs['employe_id'], $hs['date_realisation'])) {
            return $echec('La fiche de paie de ce mois est déjà validée.', 409);
        }
        $contrat = $this->heures->contratActif((int) $hs['employe_id']);
        if ($contrat === null || (float) $contrat['salaire_base'] <= 0) {
            return $echec('Aucun contrat en cours : le montant ne peut pas être calculé.', 409);
        }

        // Le montant est figé à la validation : salaire horaire x heures x (1 + majoration).
        $heuresMois = (float) $contrat['heures_mensuelles'] > 0 ? (float) $contrat['heures_mensuelles'] : $this->parametre('heures_mensuelles_defaut', 173.33);
        $taux = $this->config()['majoration'];
        $montant = (int) round((float) $hs['nb_heures'] * ((float) $contrat['salaire_base'] / $heuresMois) * (1 + $taux / 100));

        if (!$this->heures->valider($id, $utilisateurId, $taux, $montant)) {
            return $echec('Cette déclaration vient d’être traitée.', 409);
        }
        $this->journal->enregistrer($utilisateurId, 'validation_heures_sup', 'heure_supplementaire', $id,
            ['statut' => 'saisie'], ['statut' => 'validee_chef', 'heures' => (float) $hs['nb_heures'], 'taux' => $taux, 'montant' => $montant]);
        $this->notifications->notifier((int) $hs['utilisateur_id'], 'hs_validee', 'Heures supplémentaires validées',
            'Vos ' . self::formaterDuree((float) $hs['nb_heures']) . ' supplémentaires du ' . date('d/m/Y', strtotime($hs['date_realisation'])) . ' sont validées et seront transmises à la paie.');

        return ['ok' => true, 'message' => 'Heures de ' . $hs['prenom'] . ' ' . $hs['nom'] . ' validées : elles seront intégrées à la paie.'];
    }

    /** @return array{lignes:array,kpi:array} */
    public function tableau(array $chef): array
    {
        $lignes = $this->heures->listerDepartement((int) $chef['departement_id']);
        $kpi = ['saisie' => ['n' => 0, 'h' => 0.0], 'validee_chef' => ['n' => 0, 'h' => 0.0], 'integree' => ['n' => 0, 'h' => 0.0]];
        foreach ($lignes as $l) {
            if (isset($kpi[$l['statut']])) {
                $kpi[$l['statut']]['n']++;
                $kpi[$l['statut']]['h'] += (float) $l['nb_heures'];
            }
        }
        return ['lignes' => $lignes, 'kpi' => $kpi];
    }

    /**
     * Heures par mois (date de réalisation) et par état, pour l'année donnée.
     * @return array{annee:int,mois:string[],heures:array<string,float[]>,total:float[]}
     */
    public function statistiques(array $chef, int $annee): array
    {
        $brut = $this->heures->heuresParMois((int) $chef['departement_id'], $annee);
        $court = ['Janv.', 'Févr.', 'Mars', 'Avr.', 'Mai', 'Juin', 'Juil.', 'Août', 'Sept.', 'Oct.', 'Nov.', 'Déc.'];
        $heures = ['saisie' => [], 'validee_chef' => [], 'integree' => []];
        $total = [];
        for ($m = 1; $m <= 12; $m++) {
            $somme = 0.0;
            foreach (array_keys($heures) as $statut) {
                $v = round((float) ($brut[$m][$statut] ?? 0), 2);
                $heures[$statut][] = $v;
                $somme += $v;
            }
            $total[] = round($somme, 2);
        }
        return ['annee' => $annee, 'mois' => $court, 'heures' => $heures, 'total' => $total];
    }
}
