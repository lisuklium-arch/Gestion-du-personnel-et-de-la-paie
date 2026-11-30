<?php

class DocumentEmploye
{
    public function __construct(private PDO $pdo)
    {
    }

    public function creer(int $employeId, string $type, string $nomFichier, string $cheminPrive, int $ajouteParId, ?string $reference = null, ?string $dateEmission = null): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO document_employe (employe_id, type, nom_fichier, chemin_prive, ajoute_par_id, reference_document, date_emission)
             VALUES (:employe_id, :type, :nom_fichier, :chemin_prive, :ajoute_par_id, :reference_document, :date_emission)'
        );
        $stmt->execute([
            ':employe_id' => $employeId,
            ':type' => $type,
            ':nom_fichier' => $nomFichier,
            ':chemin_prive' => $cheminPrive,
            ':ajoute_par_id' => $ajouteParId,
            ':reference_document' => $reference,
            ':date_emission' => $dateEmission,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function listerPourEmploye(int $employeId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT de.id, de.type, de.nom_fichier, de.chemin_prive, de.reference_document, de.date_emission, de.date_ajout,
                    dd.type AS type_demande
             FROM document_employe de
             LEFT JOIN demande_document dd ON dd.document_id = de.id
             WHERE de.employe_id = :employe_id ORDER BY de.date_ajout DESC, de.id DESC'
        );
        $stmt->execute([':employe_id' => $employeId]);
        return $stmt->fetchAll();
    }

    public function trouver(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT de.id, de.employe_id, de.nom_fichier, de.chemin_prive, e.utilisateur_id
             FROM document_employe de JOIN employe e ON e.id = de.employe_id WHERE de.id = :id'
        );
        $stmt->execute([':id' => $id]);
        return $stmt->fetch() ?: null;
    }
}
