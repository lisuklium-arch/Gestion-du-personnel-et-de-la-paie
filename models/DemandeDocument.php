<?php

class DemandeDocument
{
    public function __construct(private PDO $pdo)
    {
    }

    public function creer(int $employeId, string $type, ?string $motif, ?array $donneesDemande = null): int
    {
        $stmt = $this->pdo->prepare('INSERT INTO demande_document (employe_id, type, motif, donnees_demande) VALUES (:employe_id, :type, :motif, :donnees_demande)');
        $stmt->execute([':employe_id' => $employeId, ':type' => $type, ':motif' => $motif, ':donnees_demande' => $donneesDemande === null ? null : json_encode($donneesDemande, JSON_UNESCAPED_UNICODE)]);
        return (int) $this->pdo->lastInsertId();
    }

    public function listerPourEmploye(int $employeId): array
    {
        $stmt = $this->pdo->prepare('SELECT id, type, motif, statut, date_demande, date_traitement, document_id, donnees_demande FROM demande_document WHERE employe_id = :id ORDER BY date_demande DESC, id DESC');
        $stmt->execute([':id' => $employeId]);
        return $stmt->fetchAll();
    }

    public function existeEnAttente(int $employeId, string $type): bool
    {
        $stmt = $this->pdo->prepare("SELECT 1 FROM demande_document WHERE employe_id = :employe_id AND type = :type AND statut = 'en_attente' LIMIT 1");
        $stmt->execute([':employe_id' => $employeId, ':type' => $type]);
        return $stmt->fetchColumn() !== false;
    }

    public function compterEnAttente(int $employeId): int
    {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM demande_document WHERE employe_id = :employe_id AND statut = 'en_attente'");
        $stmt->execute([':employe_id' => $employeId]);
        return (int) $stmt->fetchColumn();
    }

    public function typesEnAttente(int $employeId): array
    {
        $stmt = $this->pdo->prepare("SELECT type FROM demande_document WHERE employe_id = :employe_id AND statut = 'en_attente'");
        $stmt->execute([':employe_id' => $employeId]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    public function listerEnAttente(): array
    {
        return $this->pdo->query(
            "SELECT dd.id, dd.type, dd.motif, dd.donnees_demande, dd.date_demande, e.id AS employe_id,
                    e.utilisateur_id, e.matricule, e.nom, e.prenom, e.photo_chemin, e.departement_id,
                    d.nom AS departement, p.intitule AS poste
             FROM demande_document dd
             JOIN employe e ON e.id = dd.employe_id
             JOIN departement d ON d.id = e.departement_id
             JOIN poste p ON p.id = e.poste_id
             WHERE dd.statut = 'en_attente'
             ORDER BY dd.date_demande ASC, dd.id ASC"
        )->fetchAll();
    }

    public function trouverEnAttente(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT dd.id, dd.employe_id, dd.type, dd.motif, dd.donnees_demande, e.utilisateur_id,
                    e.matricule, e.nom, e.prenom, e.date_embauche, e.date_sortie, e.statut AS statut_employe,
                    d.nom AS departement, p.intitule AS poste
             FROM demande_document dd
             JOIN employe e ON e.id = dd.employe_id
             JOIN departement d ON d.id = e.departement_id
             JOIN poste p ON p.id = e.poste_id
             WHERE dd.id = :id AND dd.statut = 'en_attente'"
        );
        $stmt->execute([':id' => $id]);
        return $stmt->fetch() ?: null;
    }

    public function traiter(int $id, int $traiteParId, string $statut, ?int $documentId = null): bool
    {
        $stmt = $this->pdo->prepare(
            "UPDATE demande_document SET statut = :statut, document_id = :document_id, traite_par_id = :traite_par_id, date_traitement = NOW()
             WHERE id = :id AND statut = 'en_attente'"
        );
        $stmt->execute([':statut' => $statut, ':document_id' => $documentId, ':traite_par_id' => $traiteParId, ':id' => $id]);
        return $stmt->rowCount() === 1;
    }
}
