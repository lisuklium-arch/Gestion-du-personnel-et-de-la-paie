<?php

/** Équipe d'un chef de département, absences et congés de l'équipe : SQL uniquement. */
class EquipeChef
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /** Le chef est l'employé désigné par departement.chef_id. */
    public function trouverChef(int $utilisateurId): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT e.id, e.utilisateur_id, e.matricule, e.nom, e.prenom, d.id AS departement_id, d.nom AS departement
             FROM employe e JOIN departement d ON d.chef_id = e.id
             WHERE e.utilisateur_id = ? AND e.statut = 'actif' LIMIT 1"
        );
        $stmt->execute([$utilisateurId]);
        return $stmt->fetch() ?: null;
    }

    public function membres(int $departementId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT e.id, e.matricule, e.nom, e.prenom, e.statut, e.date_embauche, p.intitule AS poste
             FROM employe e JOIN poste p ON p.id = e.poste_id
             WHERE e.departement_id = ? AND e.statut IN ('actif','suspendu')
             ORDER BY e.nom, e.prenom"
        );
        $stmt->execute([$departementId]);
        return $stmt->fetchAll();
    }

    public function trouverMembre(int $employeId, int $departementId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, utilisateur_id, matricule, nom, prenom, statut, date_embauche
             FROM employe WHERE id = ? AND departement_id = ?'
        );
        $stmt->execute([$employeId, $departementId]);
        return $stmt->fetch() ?: null;
    }

    /** @return int[] employés du département absents ce jour-là */
    public function absentsDuJour(int $departementId, string $date): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT a.employe_id FROM absence a JOIN employe e ON e.id = a.employe_id
             WHERE e.departement_id = ? AND a.date_absence = ?'
        );
        $stmt->execute([$departementId, $date]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /** Congés approuvés ou en cours couvrant la date. @return array<int,array{date_fin:string,libelle:string}> index = employe_id */
    public function congesDuJour(int $departementId, string $date): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT d.employe_id, d.date_fin, t.libelle
             FROM demande_conge d
             JOIN employe e ON e.id = d.employe_id
             JOIN type_conge t ON t.id = d.type_conge_id
             WHERE e.departement_id = ? AND d.statut IN ('approuvee','en_cours') AND ? BETWEEN d.date_debut AND d.date_fin"
        );
        $stmt->execute([$departementId, $date]);
        $res = [];
        foreach ($stmt->fetchAll() as $l) {
            $res[(int) $l['employe_id']] = ['date_fin' => $l['date_fin'], 'libelle' => $l['libelle']];
        }
        return $res;
    }

    public function absencesDepuis(int $departementId, string $depuis): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT a.id, a.date_absence, a.motif, a.justifiee, e.nom, e.prenom
             FROM absence a JOIN employe e ON e.id = a.employe_id
             WHERE e.departement_id = ? AND a.date_absence >= ? ORDER BY a.date_absence DESC LIMIT 100'
        );
        $stmt->execute([$departementId, $depuis]);
        return $stmt->fetchAll();
    }

    public function congesDepuis(int $departementId, string $depuis): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT d.id, d.date_debut, d.date_fin, d.statut, t.libelle, e.nom, e.prenom
             FROM demande_conge d
             JOIN employe e ON e.id = d.employe_id
             JOIN type_conge t ON t.id = d.type_conge_id
             WHERE e.departement_id = ? AND d.date_fin >= ? AND d.statut NOT IN ('brouillon','annulee')
             ORDER BY d.date_debut DESC LIMIT 100"
        );
        $stmt->execute([$departementId, $depuis]);
        return $stmt->fetchAll();
    }

    public function absenceExiste(int $employeId, string $date): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM absence WHERE employe_id = ? AND date_absence = ? LIMIT 1');
        $stmt->execute([$employeId, $date]);
        return $stmt->fetchColumn() !== false;
    }

    public function enConge(int $employeId, string $date): bool
    {
        $stmt = $this->pdo->prepare(
            "SELECT 1 FROM demande_conge WHERE employe_id = ? AND statut IN ('approuvee','en_cours','terminee')
             AND ? BETWEEN date_debut AND date_fin LIMIT 1"
        );
        $stmt->execute([$employeId, $date]);
        return $stmt->fetchColumn() !== false;
    }

    /** Fiche validée ou archivée pour le mois de $date : la période est figée. */
    public function ficheFigee(int $employeId, string $date): bool
    {
        $stmt = $this->pdo->prepare(
            "SELECT 1 FROM fiche_paie WHERE employe_id = ? AND annee = YEAR(?) AND mois = MONTH(?)
             AND statut IN ('validee','archivee') LIMIT 1"
        );
        $stmt->execute([$employeId, $date, $date]);
        return $stmt->fetchColumn() !== false;
    }

    public function creerAbsence(int $employeId, string $date, string $motif, int $marqueurUtilisateurId): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO absence (employe_id, date_absence, motif, justifiee, marquee_par_id) VALUES (?, ?, ?, 0, ?)'
        );
        $stmt->execute([$employeId, $date, $motif, $marqueurUtilisateurId]);
        return (int) $this->pdo->lastInsertId();
    }

    /** @return string[] dates (Y-m-d) fériées entre deux années, récurrences développées */
    public function joursFeries(int $anneeDebut, int $anneeFin): array
    {
        $dates = [];
        foreach ($this->pdo->query('SELECT date_ferie, recurrent FROM jour_ferie')->fetchAll() as $l) {
            $d = (string) $l['date_ferie'];
            if ((int) $l['recurrent'] === 1) {
                for ($a = $anneeDebut; $a <= $anneeFin; $a++) {
                    $dates[] = sprintf('%04d-%s', $a, substr($d, 5));
                }
            } else {
                $dates[] = $d;
            }
        }
        return array_values(array_unique($dates));
    }
}
