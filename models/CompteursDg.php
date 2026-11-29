<?php

/** Compteurs des pastilles du menu DG : éléments qui attendent une décision du DG. */
class CompteursDg
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /** Comptes de rôle RH en attente d'activation. */
    public function comptesRhEnAttente(): int
    {
        return (int) $this->pdo->query("SELECT COUNT(*) FROM utilisateur WHERE role = 'rh' AND statut_compte = 'en_attente'")->fetchColumn();
    }

    /** Demandes de congé de RH en attente de la décision du DG. */
    public function congesRhEnAttente(): int
    {
        return (int) $this->pdo->query(
            "SELECT COUNT(*) FROM demande_conge d JOIN employe e ON e.id = d.employe_id JOIN utilisateur u ON u.id = e.utilisateur_id
             WHERE u.role = 'rh' AND d.statut = 'en_attente_dg'"
        )->fetchColumn();
    }
}
