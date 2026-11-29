<?php

require_once __DIR__ . '/AvanceService.php';

/** Avances de salaire : traitement par la RH et statistiques. */
class AvanceRhService
{
    private AvanceSalaire $avances;
    private JournalService $journal;
    private NotificationService $notifications;

    public function __construct(AvanceSalaire $avances, JournalService $journal, NotificationService $notifications)
    {
        $this->avances = $avances;
        $this->journal = $journal;
        $this->notifications = $notifications;
    }

    public function file(): array
    {
        return $this->avances->listerEnAttente();
    }

    public function compteurs(int $annee): array
    {
        return $this->avances->compteurs($annee);
    }

    /** Dossier complet d'une demande pour l'écran de décision. */
    public function dossier(int $id): ?array
    {
        $d = $this->avances->trouverDetail($id);
        if ($d === null) {
            return null;
        }
        $d['justificatifs'] = $this->avances->listerJustificatifs($id);
        $d['derniere'] = $this->avances->derniereAccordee((int) $d['employe_id'], $id);
        return $d;
    }

    /**
     * Mois de retenue que la RH peut choisir : du mois en cours aux 11 suivants,
     * sans les mois dont la fiche de l'employé est déjà validée ou archivée.
     * @return array<int,array{valeur:string,libelle:string,annee:int,mois:int}>
     */
    public function moisDisponibles(int $employeId, ?DateTimeImmutable $aujourdhui = null): array
    {
        $debut = ($aujourdhui ?? new DateTimeImmutable('today'))->modify('first day of this month');
        $liste = [];
        for ($i = 0; $i < 12; $i++) {
            $m = $debut->modify('+' . $i . ' month');
            $a = (int) $m->format('Y');
            $n = (int) $m->format('n');
            if (!$this->avances->ficheFigee($employeId, $a, $n)) {
                $liste[] = ['valeur' => sprintf('%04d-%02d', $a, $n), 'libelle' => AvanceService::MOIS_FR[$n] . ' ' . $a, 'annee' => $a, 'mois' => $n];
            }
        }
        return $liste;
    }

    /**
     * @param string $decision 'accorder' ou 'refuser'
     * @return array{ok:bool,message:string,http?:int}
     */
    public function decider(int $rhUtilisateurId, int $avanceId, string $decision, string $moisRetenue, string $commentaire, ?DateTimeImmutable $aujourdhui = null): array
    {
        $echec = static fn (string $m, int $http = 422): array => ['ok' => false, 'message' => $m, 'http' => $http];

        if (!in_array($decision, ['accorder', 'refuser'], true)) {
            return $echec('Décision invalide.');
        }
        $avance = $this->avances->trouverDetail($avanceId);
        if ($avance === null) {
            return $echec('Demande introuvable.', 404);
        }
        if ((int) $avance['utilisateur_id'] === $rhUtilisateurId) {
            return $echec('Vous ne pouvez pas décider de votre propre demande d’avance.', 403);
        }
        if ($avance['statut'] !== 'en_attente') {
            return $echec('Cette demande a déjà été traitée ou annulée.', 409);
        }

        $commentaire = trim(preg_replace('/\s+/u', ' ', $commentaire));
        if (mb_strlen($commentaire) > 255) {
            return $echec('Le commentaire ne doit pas dépasser 255 caractères.');
        }

        $annee = (int) $avance['annee_retenue'];
        $mois = (int) $avance['mois_retenue'];
        if ($decision === 'accorder') {
            $choisi = null;
            foreach ($this->moisDisponibles((int) $avance['employe_id'], $aujourdhui) as $m) {
                if ($m['valeur'] === $moisRetenue) {
                    $choisi = $m;
                }
            }
            if ($choisi === null) {
                return $echec('Choisissez un mois de retenue valide (mois en cours ou à venir, fiche non validée).');
            }
            $annee = $choisi['annee'];
            $mois = $choisi['mois'];
            $statut = 'accordee';
        } else {
            if (mb_strlen($commentaire) < 5) {
                return $echec('Indiquez le motif du refus (5 caractères minimum).');
            }
            $statut = 'refusee';
        }

        if (!$this->avances->decider($avanceId, $statut, $rhUtilisateurId, $annee, $mois, $commentaire !== '' ? $commentaire : null)) {
            return $echec('Cette demande vient d’être traitée par quelqu’un d’autre.', 409);
        }

        $montant = (int) $avance['montant'];
        $this->journal->enregistrer($rhUtilisateurId, 'decision_avance', 'avance_salaire', $avanceId,
            ['statut' => 'en_attente', 'retenue' => sprintf('%04d-%02d', $avance['annee_retenue'], $avance['mois_retenue'])],
            ['statut' => $statut, 'montant' => $montant, 'retenue' => sprintf('%04d-%02d', $annee, $mois), 'commentaire' => $commentaire]);

        $libelleMois = AvanceService::MOIS_FR[$mois] . ' ' . $annee;
        if ($statut === 'accordee') {
            $titre = 'Avance accordée';
            $texte = 'Votre avance de ' . AvanceService::formaterMontant($montant) . ' est accordée. Elle sera retenue sur la paie de ' . $libelleMois . '.';
        } else {
            $titre = 'Avance refusée';
            $texte = 'Votre demande de ' . AvanceService::formaterMontant($montant) . ' est refusée. Motif : ' . $commentaire;
        }
        $this->notifications->notifier((int) $avance['utilisateur_id'], 'avance_decision', $titre, $texte, '/views/employe/avances_employe.php');

        return [
            'ok' => true,
            'message' => $statut === 'accordee'
                ? 'Avance accordée. Elle sera retenue sur la paie de ' . $libelleMois . ' ; l’employé est notifié.'
                : 'Avance refusée. L’employé est notifié avec le motif.',
        ];
    }

    /**
     * Séries mensuelles pour les graphiques de l'année donnée.
     * @return array{annee:int,mois:string[],demandes:array,acceptees:array}
     */
    public function statistiques(int $annee): array
    {
        $deposees = $this->avances->demandesParMois($annee);
        $accordees = $this->avances->accordeesParMois($annee);
        $court = ['Janv.', 'Févr.', 'Mars', 'Avr.', 'Mai', 'Juin', 'Juil.', 'Août', 'Sept.', 'Oct.', 'Nov.', 'Déc.'];

        $demandes = ['en_attente' => [], 'accordee' => [], 'refusee' => [], 'annulee' => [], 'total' => []];
        $acceptees = ['nombre' => [], 'montant' => []];
        for ($m = 1; $m <= 12; $m++) {
            $ligne = $deposees[$m] ?? [];
            $total = 0;
            foreach (['en_attente', 'accordee', 'refusee', 'annulee'] as $st) {
                $n = (int) ($ligne[$st] ?? 0);
                $demandes[$st][] = $n;
                $total += $n;
            }
            $demandes['total'][] = $total;
            $acceptees['nombre'][] = $accordees[$m]['n'] ?? 0;
            $acceptees['montant'][] = $accordees[$m]['total'] ?? 0;
        }
        return ['annee' => $annee, 'mois' => $court, 'demandes' => $demandes, 'acceptees' => $acceptees];
    }
}
