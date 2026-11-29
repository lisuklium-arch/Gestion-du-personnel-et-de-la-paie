<?php

require_once __DIR__ . '/../models/EquipeChef.php';
require_once __DIR__ . '/JournalService.php';
require_once __DIR__ . '/NotificationService.php';

/** Espace du chef de département : équipe, statut du jour, marquage d'une absence. */
class EquipeChefService
{
    public const MOTIFS_ABSENCE = [
        'maladie'     => 'Maladie',
        'injustifiee' => 'Absence injustifiée',
        'personnel'   => 'Raison personnelle',
        'autre'       => 'Autre',
    ];

    private const ETATS_CONGE = [
        'en_attente_chef' => ['En attente chef', 'warning'],
        'en_attente_rh'   => ['En attente RH',   'warning'],
        'en_attente_dg'   => ['En attente DG',   'warning'],
        'approuvee'       => ['Approuvé',        'success'],
        'refusee'         => ['Refusé',          'danger'],
        'en_cours'        => ['En cours',        'success'],
        'terminee'        => ['Terminé',         'neutral'],
    ];

    private EquipeChef $equipe;
    private JournalService $journal;
    private NotificationService $notifications;
    /** @var callable(string):bool */
    private $estOuvrable;

    public function __construct(EquipeChef $equipe, JournalService $journal, NotificationService $notifications, callable $estOuvrable)
    {
        $this->equipe = $equipe;
        $this->journal = $journal;
        $this->notifications = $notifications;
        $this->estOuvrable = $estOuvrable;
    }

    public function chef(int $utilisateurId): ?array
    {
        return $this->equipe->trouverChef($utilisateurId);
    }

    public function estOuvrable(string $date): bool
    {
        return (bool) ($this->estOuvrable)($date);
    }

    /** Dernier jour ouvrable jusqu'à $jour inclus (valeur par défaut des formulaires). */
    public function dernierJourOuvrable(DateTimeImmutable $jour): string
    {
        for ($i = 0; $i < 15; $i++) {
            $d = $jour->modify('-' . $i . ' day')->format('Y-m-d');
            if ($this->estOuvrable($d)) {
                return $d;
            }
        }
        return $jour->format('Y-m-d');
    }

    /** Données pour les validations côté navigateur (le serveur revérifie toujours). */
    public function calendrierNavigateur(DateTimeImmutable $aujourdhui): array
    {
        $annee = (int) $aujourdhui->format('Y');
        return ['feries' => $this->equipe->joursFeries($annee - 1, $annee + 1)];
    }

    /** @return array{membres:array,kpi:array,lignes:array,ouvrable:bool} */
    public function tableau(array $chef, DateTimeImmutable $aujourdhui): array
    {
        $dept = (int) $chef['departement_id'];
        // Jour de référence : aujourd'hui, ou le dernier jour ouvrable si l'on est en week-end / férié.
        $jour = $this->dernierJourOuvrable($aujourdhui);
        $ouvrable = $jour === $aujourdhui->format('Y-m-d');
        $absents = array_flip($this->equipe->absentsDuJour($dept, $jour));
        $conges = $this->equipe->congesDuJour($dept, $jour);

        $membres = [];
        $actifs = $presents = 0;
        $enConge = [];
        foreach ($this->equipe->membres($dept) as $m) {
            $id = (int) $m['id'];
            if ($m['statut'] === 'suspendu') {
                [$code, $libelle, $ton] = ['suspendu', 'Suspendu', 'neutral'];
            } elseif (isset($conges[$id])) {
                [$code, $libelle, $ton] = ['conge', 'En congé', 'neutral'];
                $enConge[] = $m['prenom'] . ' ' . $m['nom'] . ' • jusqu’au ' . date('d/m', strtotime($conges[$id]['date_fin']));
            } elseif (isset($absents[$id])) {
                [$code, $libelle, $ton] = ['absent', 'Absent(e)', 'danger'];
            } else {
                [$code, $libelle, $ton] = ['present', 'Présent(e)', 'success'];
            }
            if ($m['statut'] === 'actif') {
                $actifs++;
            }
            if ($code === 'present') {
                $presents++;
            }
            $m['est_chef'] = $id === (int) $chef['id'];
            $m['jour'] = $code;
            $m['jour_libelle'] = $libelle;
            $m['jour_ton'] = $ton;
            $membres[] = $m;
        }

        $depuis = $aujourdhui->modify('first day of last month')->format('Y-m-d');
        $lignes = [];
        foreach ($this->equipe->congesDepuis($dept, $depuis) as $c) {
            [$etat, $ton] = self::ETATS_CONGE[$c['statut']] ?? [$c['statut'], 'neutral'];
            $lignes[] = [
                'tri' => $c['date_debut'], 'nom' => $c['prenom'] . ' ' . $c['nom'],
                'periode' => $c['date_debut'] === $c['date_fin'] ? date('d/m/Y', strtotime($c['date_debut']))
                    : date('d/m', strtotime($c['date_debut'])) . ' – ' . date('d/m/Y', strtotime($c['date_fin'])),
                'type' => $c['libelle'], 'etat' => $etat, 'ton' => $ton,
            ];
        }
        foreach ($this->equipe->absencesDepuis($dept, $depuis) as $a) {
            $lignes[] = [
                'tri' => $a['date_absence'], 'nom' => $a['prenom'] . ' ' . $a['nom'],
                'periode' => date('d/m/Y', strtotime($a['date_absence'])),
                'type' => 'Absence' . ($a['motif'] ? ' • ' . $a['motif'] : ''),
                'etat' => (int) $a['justifiee'] === 1 ? 'Justifiée' : 'Non justifiée',
                'ton' => (int) $a['justifiee'] === 1 ? 'success' : 'danger',
            ];
        }
        usort($lignes, static fn (array $x, array $y): int => strcmp($y['tri'], $x['tri']));

        return [
            'membres' => $membres,
            'ouvrable' => $ouvrable,
            'jour_reference' => $jour,
            'lignes' => array_slice($lignes, 0, 30),
            'kpi' => [
                'actifs' => $actifs,
                'presents' => $presents,
                'en_conge' => count($enConge),
                'en_conge_detail' => $enConge === [] ? 'Aucun congé en cours' : implode(' ; ', array_slice($enConge, 0, 3)),
                'presents_note' => $ouvrable ? 'Présent sauf absence ou congé' : 'Statut du ' . date('d/m', strtotime($jour)) . ' (dernier jour ouvré)',
            ],
        ];
    }

    /** @return array{ok:bool,message:string,http?:int} */
    public function marquerAbsence(int $utilisateurId, array $chef, int $employeId, string $date, string $motifCode, string $commentaire, ?DateTimeImmutable $aujourdhui = null): array
    {
        $echec = static fn (string $m, int $http = 422): array => ['ok' => false, 'message' => $m, 'http' => $http];
        $aujourdhui = $aujourdhui ?? new DateTimeImmutable('today');

        $membre = $this->equipe->trouverMembre($employeId, (int) $chef['departement_id']);
        if ($membre === null || $membre['statut'] !== 'actif' || (int) $membre['id'] === (int) $chef['id']) {
            return $echec('Employé introuvable dans votre équipe.', 404);
        }
        if (!isset(self::MOTIFS_ABSENCE[$motifCode])) {
            return $echec('Choisissez un motif.');
        }
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (!$d || $d->format('Y-m-d') !== $date) {
            return $echec('Indiquez une date valide.');
        }
        if ($d > $aujourdhui) {
            return $echec('Une absence ne peut pas être marquée à l’avance : la date doit être aujourd’hui ou passée.');
        }
        if ($date < $membre['date_embauche']) {
            return $echec('La date précède l’embauche de l’employé.');
        }
        if (!$this->estOuvrable($date)) {
            return $echec('Le ' . $d->format('d/m/Y') . ' n’est pas un jour ouvrable (week-end ou jour férié).');
        }
        $commentaire = trim(preg_replace('/\s+/u', ' ', $commentaire));
        if (mb_strlen($commentaire) > 200) {
            return $echec('Le commentaire ne doit pas dépasser 200 caractères.');
        }
        if ($this->equipe->ficheFigee($employeId, $date)) {
            return $echec('La fiche de paie de ce mois est déjà validée : l’absence ne peut plus être ajoutée.', 409);
        }
        if ($this->equipe->enConge($employeId, $date)) {
            return $echec('Cet employé est en congé approuvé ce jour-là.', 409);
        }
        if ($this->equipe->absenceExiste($employeId, $date)) {
            return $echec('Une absence est déjà enregistrée pour cet employé à cette date.', 409);
        }

        $motif = self::MOTIFS_ABSENCE[$motifCode] . ($commentaire !== '' ? ' — ' . $commentaire : '');
        try {
            $id = $this->equipe->creerAbsence($employeId, $date, $motif, $utilisateurId);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                return $echec('Une absence est déjà enregistrée pour cet employé à cette date.', 409);
            }
            error_log('Absence : ' . $e->getMessage());
            return $echec('L’absence n’a pas pu être enregistrée. Réessayez.', 500);
        }

        $this->journal->enregistrer($utilisateurId, 'marquage_absence', 'absence', $id, null,
            ['employe_id' => $employeId, 'date' => $date, 'motif' => $motif]);
        $this->notifications->notifier((int) $membre['utilisateur_id'], 'absence_marquee', 'Absence enregistrée',
            'Une absence a été enregistrée le ' . $d->format('d/m/Y') . ' (' . self::MOTIFS_ABSENCE[$motifCode] . ').');

        return ['ok' => true, 'message' => 'Absence de ' . $membre['prenom'] . ' ' . $membre['nom'] . ' enregistrée.'];
    }
}
