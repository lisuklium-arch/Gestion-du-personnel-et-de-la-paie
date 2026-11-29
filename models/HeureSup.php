<?php

/** Heures supplémentaires : SQL uniquement. */
class HeureSup
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function creer(int $employeId, string $date, float $nbHeures, string $motif): int
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO heure_supplementaire (employe_id, date_realisation, nb_heures, motif, statut) VALUES (?, ?, ?, ?, 'saisie')"
        );
        $stmt->execute([$employeId, $date, $nbHeures, $motif]);
        return (int) $this->pdo->lastInsertId();
    }

    /** Déclaration avec son employé et son département. */
    public function trouverDetail(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT h.*, e.utilisateur_id, e.departement_id, e.nom, e.prenom
             FROM heure_supplementaire h JOIN employe e ON e.id = h.employe_id WHERE h.id = ?'
        );
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    /** Une déclaration non rejetée existe déjà pour ce jour (les heures sup commencent à heure fixe : une par jour). */
    public function existeJour(int $employeId, string $date): bool
    {
        $stmt = $this->pdo->prepare(
            "SELECT 1 FROM heure_supplementaire WHERE employe_id = ? AND date_realisation = ? AND statut <> 'rejetee' LIMIT 1"
        );
        $stmt->execute([$employeId, $date]);
        return $stmt->fetchColumn() !== false;
    }

    /** Déclarations du département : celles des 6 derniers mois et toutes celles encore à traiter. */
    public function listerDepartement(int $departementId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT h.id, h.date_realisation, h.nb_heures, h.motif, h.statut, h.montant, e.nom, e.prenom, e.matricule
             FROM heure_supplementaire h JOIN employe e ON e.id = h.employe_id
             WHERE e.departement_id = ?
               AND (h.date_realisation >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH) OR h.statut IN ('saisie','validee_chef'))
             ORDER BY h.date_realisation DESC, h.id DESC"
        );
        $stmt->execute([$departementId]);
        return $stmt->fetchAll();
    }

    public function valider(int $id, int $validateurUtilisateurId, float $taux, int $montant): bool
    {
        $stmt = $this->pdo->prepare(
            "UPDATE heure_supplementaire
             SET statut = 'validee_chef', taux_majoration = ?, montant = ?, valide_par_id = ?, date_validation = NOW()
             WHERE id = ? AND statut = 'saisie'"
        );
        $stmt->execute([$taux, $montant, $validateurUtilisateurId, $id]);
        return $stmt->rowCount() === 1;
    }

    public function contratActif(int $employeId): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT salaire_base, heures_mensuelles FROM contrat WHERE employe_id = ? AND statut = 'en_cours'
             ORDER BY date_debut DESC, id DESC LIMIT 1"
        );
        $stmt->execute([$employeId]);
        return $stmt->fetch() ?: null;
    }

    /** Heures du département par mois de réalisation et par statut (hors rejetées). @return array<int,array<string,float>> */
    public function heuresParMois(int $departementId, int $annee): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT MONTH(h.date_realisation) AS m, h.statut, SUM(h.nb_heures) AS total
             FROM heure_supplementaire h JOIN employe e ON e.id = h.employe_id
             WHERE e.departement_id = ? AND YEAR(h.date_realisation) = ? AND h.statut <> 'rejetee'
             GROUP BY m, h.statut"
        );
        $stmt->execute([$departementId, $annee]);
        $mois = [];
        foreach ($stmt->fetchAll() as $l) {
            $mois[(int) $l['m']][$l['statut']] = (float) $l['total'];
        }
        return $mois;
    }
}
