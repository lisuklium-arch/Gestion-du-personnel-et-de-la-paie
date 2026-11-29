<?php

/** Chiffres du tableau de bord RH : SQL uniquement. */
class TableauBordRh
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

    private function nombre(string $sql, array $p = []): int
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($p);
        return (int) $stmt->fetchColumn();
    }

    public function employesActifs(): int
    {
        return $this->nombre("SELECT COUNT(*) FROM employe WHERE statut = 'actif'");
    }

    public function departements(): int
    {
        return $this->nombre('SELECT COUNT(*) FROM departement');
    }

    /** Demandes en attente de traitement par le RH, par type. */
    public function demandesEnAttente(): array
    {
        return [
            'conges' => $this->nombre("SELECT COUNT(*) FROM demande_conge d JOIN employe e ON e.id = d.employe_id
                                       JOIN utilisateur u ON u.id = e.utilisateur_id WHERE d.statut = 'en_attente_rh' AND u.role <> 'rh'"),
            'avances' => $this->nombre("SELECT COUNT(*) FROM avance_salaire WHERE statut = 'en_attente'"),
            'modifications' => $this->nombre("SELECT COUNT(*) FROM demande_modification WHERE statut = 'en_attente'"),
            'attestations' => $this->nombre("SELECT COUNT(*) FROM demande_document WHERE statut = 'en_attente'"),
        ];
    }

    /** Les demandes en attente les plus anciennes, tous types confondus (non triées entre elles). */
    public function plusAnciennes(int $limite): array
    {
        $limite = max(1, $limite);
        $out = [];
        foreach ($this->lignes(
            "SELECT d.id, d.date_soumission AS date, d.date_debut, d.date_fin, t.libelle, e.nom, e.prenom
             FROM demande_conge d JOIN type_conge t ON t.id = d.type_conge_id JOIN employe e ON e.id = d.employe_id
             JOIN utilisateur u ON u.id = e.utilisateur_id
             WHERE d.statut = 'en_attente_rh' AND u.role <> 'rh' ORDER BY d.date_soumission, d.id LIMIT $limite"
        ) as $l) {
            $out[] = ['type' => 'conges', 'id' => (int) $l['id'], 'date' => $l['date'], 'nom' => $l['nom'], 'prenom' => $l['prenom'],
                'objet' => $l['libelle'] . ' du ' . date('d/m', strtotime($l['date_debut'])) . ' au ' . date('d/m', strtotime($l['date_fin']))];
        }
        foreach ($this->lignes(
            "SELECT a.id, a.date_demande AS date, a.montant, e.nom, e.prenom FROM avance_salaire a JOIN employe e ON e.id = a.employe_id
             WHERE a.statut = 'en_attente' ORDER BY a.date_demande, a.id LIMIT $limite"
        ) as $l) {
            $out[] = ['type' => 'avances', 'id' => (int) $l['id'], 'date' => $l['date'], 'nom' => $l['nom'], 'prenom' => $l['prenom'],
                'objet' => 'Avance de ' . str_replace(',', "\u{00A0}", number_format((int) $l['montant'])) . ' FCFA'];
        }
        foreach ($this->lignes(
            "SELECT m.id, m.date_demande AS date, m.champ, e.nom, e.prenom FROM demande_modification m JOIN employe e ON e.id = m.employe_id
             WHERE m.statut = 'en_attente' ORDER BY m.date_demande, m.id LIMIT $limite"
        ) as $l) {
            $out[] = ['type' => 'modifications', 'id' => (int) $l['id'], 'date' => $l['date'], 'nom' => $l['nom'], 'prenom' => $l['prenom'],
                'objet' => 'Modification : ' . $l['champ']];
        }
        foreach ($this->lignes(
            "SELECT d.id, d.date_demande AS date, d.type, e.nom, e.prenom FROM demande_document d JOIN employe e ON e.id = d.employe_id
             WHERE d.statut = 'en_attente' ORDER BY d.date_demande, d.id LIMIT $limite"
        ) as $l) {
            $out[] = ['type' => 'attestations', 'id' => (int) $l['id'], 'date' => $l['date'], 'nom' => $l['nom'], 'prenom' => $l['prenom'],
                'objet' => 'Attestation : ' . $l['type']];
        }
        return $out;
    }

    /** Contrats en cours qui se terminent entre $du et $au (dates AAAA-MM-JJ). */
    public function contratsAEcheance(string $du, string $au): array
    {
        return $this->lignes(
            "SELECT c.id, c.type, c.date_fin, e.nom, e.prenom, d.nom AS departement
             FROM contrat c JOIN employe e ON e.id = c.employe_id JOIN departement d ON d.id = e.departement_id
             WHERE c.statut = 'en_cours' AND e.statut = 'actif' AND c.date_fin IS NOT NULL AND c.date_fin BETWEEN ? AND ?
             ORDER BY c.date_fin, e.nom",
            [$du, $au]
        );
    }

    /** Dernier mois pour lequel des fiches de paie existent. */
    public function dernierMoisPaie(): ?array
    {
        $l = $this->lignes('SELECT annee, mois FROM fiche_paie ORDER BY annee DESC, mois DESC LIMIT 1');
        return $l ? [(int) $l[0]['annee'], (int) $l[0]['mois']] : null;
    }
}
