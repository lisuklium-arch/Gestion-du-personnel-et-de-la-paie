<?php

/** Chiffres du tableau de bord du DG : SQL uniquement. */
class TableauBordDg
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    private function lignes(string $sql, array $p = []): array
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($p);
        return $stmt->fetchAll();
    }

    public function anneesDePaie(): array
    {
        return array_map('intval', array_column($this->lignes('SELECT DISTINCT annee FROM fiche_paie ORDER BY annee DESC'), 'annee'));
    }

    public function moisDePaie(int $annee): array
    {
        return array_map('intval', array_column($this->lignes('SELECT DISTINCT mois FROM fiche_paie WHERE annee = ? ORDER BY mois', [$annee]), 'mois'));
    }

    /** Départements avec leur chef désigné et leur effectif actif actuel. */
    public function departements(): array
    {
        return $this->lignes(
            "SELECT d.id, d.nom, ec.prenom AS chef_prenom, ec.nom AS chef_nom,
                    (SELECT COUNT(*) FROM employe e WHERE e.departement_id = d.id AND e.statut = 'actif') AS effectif
             FROM departement d LEFT JOIN employe ec ON ec.id = d.chef_id ORDER BY d.nom"
        );
    }

    /** Net par département pour un mois ($mois = 0 : toute l'année). */
    public function netParDepartement(int $annee, int $mois): array
    {
        return $this->lignes(
            "SELECT e.departement_id, COUNT(*) AS fiches, SUM(f.salaire_net) AS net,
                    SUM(CASE WHEN f.statut IN ('validee','archivee') THEN f.salaire_net ELSE 0 END) AS valide,
                    SUM(CASE WHEN f.statut IN ('validee','archivee') THEN 1 ELSE 0 END) AS validees
             FROM fiche_paie f JOIN employe e ON e.id = f.employe_id
             WHERE f.annee = :a" . ($mois > 0 ? ' AND f.mois = :m' : '') . ' GROUP BY e.departement_id',
            $mois > 0 ? [':a' => $annee, ':m' => $mois] : [':a' => $annee]
        );
    }

    /** Comptes de rôle RH, avec la date du dernier événement connu. */
    public function comptesRh(): array
    {
        return $this->lignes(
            "SELECT u.id, u.email, u.statut_compte, e.nom, e.prenom,
                    COALESCE((SELECT MAX(j.date_heure) FROM journal_action j WHERE j.entite = 'utilisateur' AND j.entite_id = u.id), u.date_validation) AS date_evt
             FROM utilisateur u LEFT JOIN employe e ON e.utilisateur_id = u.id WHERE u.role = 'rh'"
        );
    }

    /** Demandes de congé des RH soumises à la décision du DG (en attente ou décidées). */
    public function congesRh(): array
    {
        return $this->lignes(
            "SELECT d.id, d.statut, d.nb_jours, d.date_debut, d.date_fin, d.date_soumission, e.nom, e.prenom,
                    (SELECT MAX(v.date_decision) FROM validation_conge v WHERE v.demande_conge_id = d.id AND v.etape = 'dg') AS date_decision
             FROM demande_conge d JOIN employe e ON e.id = d.employe_id JOIN utilisateur u ON u.id = e.utilisateur_id
             WHERE u.role = 'rh' AND d.statut IN ('en_attente_dg','approuvee','refusee')
             ORDER BY d.date_soumission DESC"
        );
    }
}
