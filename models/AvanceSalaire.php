<?php

/** Avances de salaire : SQL uniquement. */
class AvanceSalaire
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /** Exécute $travail dans une transaction ; annule tout si une exception remonte. */
    public function transaction(callable $travail)
    {
        $this->pdo->beginTransaction();
        try {
            $resultat = $travail();
            $this->pdo->commit();
            return $resultat;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /** Verrou sur la ligne de l'employé : sérialise les demandes simultanées du même employé. */
    public function verrouillerEmploye(int $employeId): bool
    {
        $stmt = $this->pdo->prepare('SELECT id FROM employe WHERE id = ? FOR UPDATE');
        $stmt->execute([$employeId]);
        return $stmt->fetchColumn() !== false;
    }

    public function creer(int $employeId, int $montant, string $motif, int $annee, int $mois): int
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO avance_salaire (employe_id, montant, motif, annee_retenue, mois_retenue, statut, date_demande)
             VALUES (?, ?, ?, ?, ?, 'en_attente', NOW())"
        );
        $stmt->execute([$employeId, $montant, $motif, $annee, $mois]);
        return (int) $this->pdo->lastInsertId();
    }

    public function trouver(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM avance_salaire WHERE id = ?');
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    public function listerParEmploye(int $employeId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT a.*, (SELECT COUNT(*) FROM avance_justificatif j WHERE j.avance_id = a.id) AS nb_justificatifs
             FROM avance_salaire a WHERE a.employe_id = ? ORDER BY a.date_demande DESC, a.id DESC'
        );
        $stmt->execute([$employeId]);
        return $stmt->fetchAll();
    }

    public function compterOuvertes(int $employeId): int
    {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM avance_salaire WHERE employe_id = ? AND statut = 'en_attente'");
        $stmt->execute([$employeId]);
        return (int) $stmt->fetchColumn();
    }

    /** @return array<string,int> somme des montants par statut */
    public function totauxParStatut(int $employeId): array
    {
        $stmt = $this->pdo->prepare('SELECT statut, SUM(montant) AS total FROM avance_salaire WHERE employe_id = ? GROUP BY statut');
        $stmt->execute([$employeId]);
        $totaux = ['en_attente' => 0, 'accordee' => 0, 'refusee' => 0, 'annulee' => 0];
        foreach ($stmt->fetchAll() as $ligne) {
            $totaux[$ligne['statut']] = (int) $ligne['total'];
        }
        return $totaux;
    }

    /** Annule uniquement si la demande appartient à l'employé et attend encore la RH. */
    public function annuler(int $id, int $employeId): bool
    {
        $stmt = $this->pdo->prepare(
            "UPDATE avance_salaire SET statut = 'annulee', date_decision = NOW()
             WHERE id = ? AND employe_id = ? AND statut = 'en_attente'"
        );
        $stmt->execute([$id, $employeId]);
        return $stmt->rowCount() === 1;
    }

    public function rattacherJustificatif(int $avanceId, string $nomOriginal, string $chemin, string $mime, int $taille): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO avance_justificatif (avance_id, nom_original, chemin, mime, taille) VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([$avanceId, $nomOriginal, $chemin, $mime, $taille]);
        return (int) $this->pdo->lastInsertId();
    }

    public function salaireBaseActif(int $employeId): ?int
    {
        $stmt = $this->pdo->prepare(
            "SELECT salaire_base FROM contrat WHERE employe_id = ? AND statut = 'en_cours' ORDER BY date_debut DESC, id DESC LIMIT 1"
        );
        $stmt->execute([$employeId]);
        $valeur = $stmt->fetchColumn();
        return $valeur === false ? null : (int) $valeur;
    }

    /** Une fiche validée ou archivée est figée : plus aucune retenue ne peut s'y ajouter. */
    public function ficheFigee(int $employeId, int $annee, int $mois): bool
    {
        $stmt = $this->pdo->prepare(
            "SELECT 1 FROM fiche_paie WHERE employe_id = ? AND annee = ? AND mois = ? AND statut IN ('validee','archivee') LIMIT 1"
        );
        $stmt->execute([$employeId, $annee, $mois]);
        return $stmt->fetchColumn() !== false;
    }

    /** @return int[] identifiants des comptes RH actifs */
    public function idsUtilisateursRh(): array
    {
        return array_map('intval', $this->pdo->query("SELECT id FROM utilisateur WHERE role = 'rh' AND statut_compte = 'actif'")->fetchAll(PDO::FETCH_COLUMN));
    }

    // ---------- Côté RH ----------

    /** File d'attente RH : demandes en attente, les plus anciennes d'abord. */
    public function listerEnAttente(): array
    {
        $stmt = $this->pdo->query(
            "SELECT a.id, a.montant, a.motif, a.annee_retenue, a.mois_retenue, a.date_demande,
                    e.id AS employe_id, e.matricule, e.nom, e.prenom, d.nom AS departement, p.intitule AS poste
             FROM avance_salaire a
             JOIN employe e ON e.id = a.employe_id
             JOIN departement d ON d.id = e.departement_id
             JOIN poste p ON p.id = e.poste_id
             WHERE a.statut = 'en_attente'
             ORDER BY a.date_demande ASC, a.id ASC"
        );
        return $stmt->fetchAll();
    }

    /** Une demande avec son employé (tous statuts). */
    public function trouverDetail(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT a.*, e.utilisateur_id, e.matricule, e.nom, e.prenom, d.nom AS departement, p.intitule AS poste,
                    (SELECT c.salaire_base FROM contrat c WHERE c.employe_id = e.id AND c.statut = 'en_cours'
                     ORDER BY c.date_debut DESC, c.id DESC LIMIT 1) AS salaire_base
             FROM avance_salaire a
             JOIN employe e ON e.id = a.employe_id
             JOIN departement d ON d.id = e.departement_id
             JOIN poste p ON p.id = e.poste_id
             WHERE a.id = ?"
        );
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    public function derniereAccordee(int $employeId, int $exclureId): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT montant, annee_retenue, mois_retenue, date_decision FROM avance_salaire
             WHERE employe_id = ? AND statut = 'accordee' AND id <> ? ORDER BY date_decision DESC, id DESC LIMIT 1"
        );
        $stmt->execute([$employeId, $exclureId]);
        return $stmt->fetch() ?: null;
    }

    public function listerJustificatifs(int $avanceId): array
    {
        $stmt = $this->pdo->prepare('SELECT id, nom_original, mime, taille FROM avance_justificatif WHERE avance_id = ? ORDER BY id');
        $stmt->execute([$avanceId]);
        return $stmt->fetchAll();
    }

    /** Justificatif avec l'utilisateur propriétaire de l'avance (contrôle d'accès au téléchargement). */
    public function trouverJustificatif(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT j.id, j.nom_original, j.chemin, j.mime, e.utilisateur_id
             FROM avance_justificatif j
             JOIN avance_salaire a ON a.id = j.avance_id
             JOIN employe e ON e.id = a.employe_id
             WHERE j.id = ?'
        );
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    /**
     * Compteurs des cartes : en attente (toutes), accordées et refusées de l'année (date de décision).
     * @return array{en_attente:array{n:int,total:int},accordee:array{n:int,total:int},refusee:array{n:int,total:int}}
     */
    public function compteurs(int $annee): array
    {
        $res = ['en_attente' => ['n' => 0, 'total' => 0], 'accordee' => ['n' => 0, 'total' => 0], 'refusee' => ['n' => 0, 'total' => 0]];
        $stmt = $this->pdo->prepare(
            "SELECT statut, COUNT(*) AS n, COALESCE(SUM(montant), 0) AS total FROM avance_salaire
             WHERE statut = 'en_attente' OR (statut IN ('accordee','refusee') AND YEAR(date_decision) = ?)
             GROUP BY statut"
        );
        $stmt->execute([$annee]);
        foreach ($stmt->fetchAll() as $l) {
            $res[$l['statut']] = ['n' => (int) $l['n'], 'total' => (int) $l['total']];
        }
        return $res;
    }

    /** Demandes déposées par mois et par statut, pour l'année donnée. @return array<int,array<string,int>> index = mois */
    public function demandesParMois(int $annee): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT MONTH(date_demande) AS m, statut, COUNT(*) AS n FROM avance_salaire
             WHERE YEAR(date_demande) = ? GROUP BY m, statut"
        );
        $stmt->execute([$annee]);
        $mois = [];
        foreach ($stmt->fetchAll() as $l) {
            $mois[(int) $l['m']][$l['statut']] = (int) $l['n'];
        }
        return $mois;
    }

    /** Avances accordées par mois de décision : nombre et montant. @return array<int,array{n:int,total:int}> */
    public function accordeesParMois(int $annee): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT MONTH(date_decision) AS m, COUNT(*) AS n, COALESCE(SUM(montant), 0) AS total FROM avance_salaire
             WHERE statut = 'accordee' AND YEAR(date_decision) = ? GROUP BY m"
        );
        $stmt->execute([$annee]);
        $mois = [];
        foreach ($stmt->fetchAll() as $l) {
            $mois[(int) $l['m']] = ['n' => (int) $l['n'], 'total' => (int) $l['total']];
        }
        return $mois;
    }

    /** Décision RH : ne s'applique que si la demande attend encore. */
    public function decider(int $id, string $statut, int $traiteParId, int $annee, int $mois, ?string $commentaire): bool
    {
        $stmt = $this->pdo->prepare(
            "UPDATE avance_salaire
             SET statut = ?, traite_par_id = ?, date_decision = NOW(), annee_retenue = ?, mois_retenue = ?, commentaire_decision = ?
             WHERE id = ? AND statut = 'en_attente'"
        );
        $stmt->execute([$statut, $traiteParId, $annee, $mois, $commentaire, $id]);
        return $stmt->rowCount() === 1;
    }
}
