<?php

/** Bulletins de paie : SQL uniquement. */
class Paie
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function commencer(): void { $this->pdo->beginTransaction(); }
    public function valider(): void { $this->pdo->commit(); }
    public function annuler(): void { if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); } }

    private function lignes(string $sql, array $p): array
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($p);
        return $stmt->fetchAll();
    }

    private function une(string $sql, array $p): ?array
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($p);
        return $stmt->fetch() ?: null;
    }

    /** Employés actifs déjà embauchés à la fin de la période (un seul si $employeId). */
    public function employesAPayer(string $fin, ?int $employeId = null): array
    {
        $sql = "SELECT e.id, e.utilisateur_id, e.matricule, e.nom, e.prenom, e.date_embauche, e.poste_id,
                       e.departement_id, d.nom AS departement, p.intitule AS poste
                FROM employe e
                JOIN departement d ON d.id = e.departement_id
                JOIN poste p ON p.id = e.poste_id
                WHERE e.statut = 'actif' AND e.date_embauche <= :fin"
            . ($employeId !== null ? ' AND e.id = :id' : '') . ' ORDER BY e.nom, e.prenom';
        $p = [':fin' => $fin];
        if ($employeId !== null) {
            $p[':id'] = $employeId;
        }
        return $this->lignes($sql, $p);
    }

    public function contratPeriode(int $employeId, string $debut, string $fin): ?array
    {
        return $this->une(
            "SELECT id, type, date_debut, date_fin, salaire_base, heures_mensuelles FROM contrat
             WHERE employe_id = :e AND statut IN ('en_cours','termine') AND date_debut <= :fin
               AND (date_fin IS NULL OR date_fin >= :debut)
             ORDER BY date_debut DESC, id DESC LIMIT 1",
            [':e' => $employeId, ':fin' => $fin, ':debut' => $debut]
        );
    }

    public function absences(int $employeId, string $debut, string $fin): array
    {
        return $this->lignes(
            'SELECT date_absence, justifiee FROM absence WHERE employe_id = ? AND date_absence BETWEEN ? AND ?',
            [$employeId, $debut, $fin]
        );
    }

    public function conges(int $employeId, string $debut, string $fin): array
    {
        return $this->lignes(
            "SELECT date_debut, date_fin FROM demande_conge
             WHERE employe_id = ? AND statut = 'approuvee' AND date_debut <= ? AND date_fin >= ?",
            [$employeId, $fin, $debut]
        );
    }

    /** Rubriques de prime/retenue du poste, puis surcharges de l'employé valides sur la période. */
    public function rubriquesPoste(int $posteId): array
    {
        return $this->lignes(
            'SELECT r.id, r.code, r.libelle, r.nature, r.mode_calcul, pr.montant
             FROM poste_rubrique pr JOIN rubrique_paie r ON r.id = pr.rubrique_id
             WHERE pr.poste_id = ? AND r.actif = 1',
            [$posteId]
        );
    }

    public function rubriquesEmploye(int $employeId, string $debut, string $fin): array
    {
        return $this->lignes(
            'SELECT r.id, r.code, r.libelle, r.nature, r.mode_calcul, er.montant
             FROM employe_rubrique er JOIN rubrique_paie r ON r.id = er.rubrique_id
             WHERE er.employe_id = ? AND r.actif = 1 AND er.date_debut <= ? AND (er.date_fin IS NULL OR er.date_fin >= ?)',
            [$employeId, $fin, $debut]
        );
    }

    public function rubriqueParCode(string $code): ?array
    {
        return $this->une('SELECT id, code, libelle FROM rubrique_paie WHERE code = ?', [$code]);
    }

    public function heuresSupValidees(int $employeId, string $debut, string $fin): array
    {
        return $this->lignes(
            "SELECT id, date_realisation, nb_heures, taux_majoration, montant FROM heure_supplementaire
             WHERE employe_id = ? AND statut = 'validee_chef' AND date_realisation BETWEEN ? AND ? ORDER BY date_realisation",
            [$employeId, $debut, $fin]
        );
    }

    public function avancesARetenir(int $employeId, int $annee, int $mois): array
    {
        return $this->lignes(
            "SELECT id, montant, motif FROM avance_salaire
             WHERE employe_id = ? AND statut = 'accordee' AND annee_retenue = ? AND mois_retenue = ? AND fiche_paie_id IS NULL ORDER BY id",
            [$employeId, $annee, $mois]
        );
    }

    public function ficheExistante(int $employeId, int $annee, int $mois): ?array
    {
        return $this->une('SELECT id, statut FROM fiche_paie WHERE employe_id = ? AND annee = ? AND mois = ?', [$employeId, $annee, $mois]);
    }

    public function creerFiche(array $f): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO fiche_paie (employe_id, contrat_id, annee, mois, salaire_base, total_heures_sup, salaire_brut, total_primes,
                total_retenues, salaire_net, statut, jours_ouvrables, jours_travailles, jours_absence, jours_absence_justifiee,
                jours_conge, jours_json, cotisations_employeur)
             VALUES (:employe, :contrat, :annee, :mois, :base, :hs, :brut, :primes, :retenues, :net, \'brouillon\', :jo, :jt, :ja, :jaj, :jc, :json, :emp)'
        );
        $stmt->execute([
            ':employe' => $f['employe_id'], ':contrat' => $f['contrat_id'], ':annee' => $f['annee'], ':mois' => $f['mois'],
            ':base' => $f['salaire_base'], ':hs' => $f['total_heures_sup'], ':brut' => $f['salaire_brut'], ':primes' => $f['total_primes'],
            ':retenues' => $f['total_retenues'], ':net' => $f['salaire_net'], ':jo' => $f['jours_ouvrables'], ':jt' => $f['jours_travailles'],
            ':ja' => $f['jours_absence'], ':jaj' => $f['jours_absence_justifiee'], ':jc' => $f['jours_conge'],
            ':json' => $f['jours_json'], ':emp' => $f['cotisations_employeur'],
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function creerLigne(int $ficheId, array $l): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO ligne_paie (fiche_paie_id, rubrique_id, libelle, nature, base_calcul, taux, montant, montant_employeur, origine, justification)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([$ficheId, $l['rubrique_id'], $l['libelle'], $l['nature'], $l['base_calcul'], $l['taux'], $l['montant'],
            $l['montant_employeur'], $l['origine'], $l['justification']]);
    }

    public function lierHeuresSup(array $ids, int $ficheId): void
    {
        foreach ($ids as $id) {
            $this->pdo->prepare("UPDATE heure_supplementaire SET statut = 'integree', fiche_paie_id = ? WHERE id = ? AND statut = 'validee_chef'")
                ->execute([$ficheId, $id]);
        }
    }

    public function lierAvances(array $ids, int $ficheId): void
    {
        foreach ($ids as $id) {
            $this->pdo->prepare('UPDATE avance_salaire SET fiche_paie_id = ? WHERE id = ?')->execute([$ficheId, $id]);
        }
    }

    /** Supprime un brouillon et libère ses heures sup (les avances se détachent par la clé étrangère). */
    public function supprimerBrouillon(int $ficheId): void
    {
        $this->pdo->prepare("UPDATE heure_supplementaire SET statut = 'validee_chef', fiche_paie_id = NULL WHERE fiche_paie_id = ? AND statut = 'integree'")
            ->execute([$ficheId]);
        $this->pdo->prepare("DELETE FROM fiche_paie WHERE id = ? AND statut = 'brouillon'")->execute([$ficheId]);
    }

    public function listerFiches(int $annee, int $mois, ?int $departementId = null): array
    {
        $sql = "SELECT f.id, f.employe_id, f.salaire_base, f.total_heures_sup, f.salaire_brut, f.total_primes, f.total_retenues,
                       f.salaire_net, f.statut, f.date_validation, f.envoyee_le, e.matricule, e.nom, e.prenom, d.nom AS departement, p.intitule AS poste
                FROM fiche_paie f JOIN employe e ON e.id = f.employe_id
                JOIN departement d ON d.id = e.departement_id JOIN poste p ON p.id = e.poste_id
                WHERE f.annee = :a AND f.mois = :m" . ($departementId !== null ? ' AND e.departement_id = :d' : '') . ' ORDER BY e.nom, e.prenom';
        $p = [':a' => $annee, ':m' => $mois];
        if ($departementId !== null) {
            $p[':d'] = $departementId;
        }
        return $this->lignes($sql, $p);
    }

    public function compteurs(int $annee, int $mois): array
    {
        $r = $this->lignes(
            'SELECT statut, COUNT(*) AS nb, COALESCE(SUM(salaire_net),0) AS net, COALESCE(SUM(salaire_brut),0) AS brut
             FROM fiche_paie WHERE annee = ? AND mois = ? GROUP BY statut',
            [$annee, $mois]
        );
        $out = [];
        foreach ($r as $l) {
            $out[$l['statut']] = ['nb' => (int) $l['nb'], 'net' => (int) $l['net'], 'brut' => (int) $l['brut']];
        }
        return $out;
    }

    public function nbEmployesActifs(): int
    {
        return (int) $this->pdo->query("SELECT COUNT(*) FROM employe WHERE statut = 'actif'")->fetchColumn();
    }

    /** Fiche complète : employé, contrat, département, validateur. */
    public function trouverFiche(int $id): ?array
    {
        return $this->une(
            "SELECT f.*, e.utilisateur_id, u.email, e.matricule, e.nom, e.prenom, e.date_embauche, d.nom AS departement, p.intitule AS poste,
                    c.type AS contrat_type, c.date_debut AS contrat_debut, c.heures_mensuelles,
                    ev.nom AS valideur_nom, ev.prenom AS valideur_prenom
             FROM fiche_paie f JOIN employe e ON e.id = f.employe_id
             JOIN utilisateur u ON u.id = e.utilisateur_id
             JOIN departement d ON d.id = e.departement_id JOIN poste p ON p.id = e.poste_id
             JOIN contrat c ON c.id = f.contrat_id
             LEFT JOIN employe ev ON ev.utilisateur_id = f.valide_par_id
             WHERE f.id = ?",
            [$id]
        );
    }

    public function lignesFiche(int $ficheId): array
    {
        return $this->lignes('SELECT * FROM ligne_paie WHERE fiche_paie_id = ? ORDER BY nature DESC, id', [$ficheId]);
    }

    /** Cumuls de l'année jusqu'au mois inclus (hors brouillons d'autres mois non encore validés : toutes fiches générées). */
    public function cumulsAnnee(int $employeId, int $annee, int $mois): array
    {
        return $this->une(
            'SELECT COALESCE(SUM(salaire_brut),0) AS brut, COALESCE(SUM(total_retenues),0) AS retenues, COALESCE(SUM(salaire_net),0) AS net,
                    COALESCE(SUM(total_heures_sup),0) AS hs, COALESCE(SUM(cotisations_employeur),0) AS employeur,
                    COALESCE(SUM(jours_conge),0) AS conges, COALESCE(SUM(jours_absence + jours_absence_justifiee),0) AS absences
             FROM fiche_paie WHERE employe_id = ? AND annee = ? AND mois <= ?',
            [$employeId, $annee, $mois]
        ) ?? [];
    }

    public function soldeConges(int $employeId, int $annee): array
    {
        return $this->une(
            "SELECT COALESCE(SUM(jours_acquis),0) AS acquis, COALESCE(SUM(jours_pris),0) AS pris
             FROM solde_conge s JOIN type_conge t ON t.id = s.type_conge_id
             WHERE s.employe_id = ? AND s.annee = ? AND t.decompte_solde = 1",
            [$employeId, $annee]
        ) ?? ['acquis' => 0, 'pris' => 0];
    }

    public function netPrecedent(int $employeId, int $annee, int $mois): ?int
    {
        $r = $this->une(
            'SELECT salaire_net FROM fiche_paie WHERE employe_id = ? AND (annee * 12 + mois) < ? ORDER BY annee DESC, mois DESC LIMIT 1',
            [$employeId, $annee * 12 + $mois]
        );
        return $r === null ? null : (int) $r['salaire_net'];
    }

    public function changerStatut(int $id, string $depuis, string $vers, ?int $valideParId): bool
    {
        $stmt = $this->pdo->prepare(
            'UPDATE fiche_paie SET statut = :vers, valide_par_id = :v, date_validation = ' . ($vers === 'validee' ? 'NOW()' : 'NULL') . '
             WHERE id = :id AND statut = :depuis'
        );
        $stmt->execute([':vers' => $vers, ':v' => $vers === 'validee' ? $valideParId : null, ':id' => $id, ':depuis' => $depuis]);
        return $stmt->rowCount() === 1;
    }

    public function idsParStatut(int $annee, int $mois, string $statut): array
    {
        return array_map('intval', array_column(
            $this->lignes('SELECT id FROM fiche_paie WHERE annee = ? AND mois = ? AND statut = ? ORDER BY id', [$annee, $mois, $statut]), 'id'
        ));
    }

    public function listerValideesEmploye(int $employeId): array
    {
        return $this->lignes(
            "SELECT id, annee, mois, salaire_net, date_validation FROM fiche_paie
             WHERE employe_id = ? AND statut IN ('validee','archivee') ORDER BY annee DESC, mois DESC",
            [$employeId]
        );
    }

    public function employeParUtilisateur(int $utilisateurId): ?array
    {
        return $this->une('SELECT id FROM employe WHERE utilisateur_id = ?', [$utilisateurId]);
    }

    public function definirPdf(int $id, string $chemin): void
    {
        $this->pdo->prepare('UPDATE fiche_paie SET pdf_chemin = ? WHERE id = ?')->execute([$chemin, $id]);
    }

    public function marquerEnvoyee(int $id): void
    {
        $this->pdo->prepare('UPDATE fiche_paie SET envoyee_le = NOW() WHERE id = ?')->execute([$id]);
    }

    /** Fiches publiées (validées ou archivées) dont le bulletin n'a pas encore été envoyé par e-mail. */
    public function idsNonEnvoyees(int $annee, int $mois): array
    {
        return array_map('intval', array_column($this->lignes(
            "SELECT id FROM fiche_paie WHERE annee = ? AND mois = ? AND statut IN ('validee','archivee') AND envoyee_le IS NULL ORDER BY id",
            [$annee, $mois]
        ), 'id'));
    }

    public function cloture(int $annee, int $mois): ?array
    {
        return $this->une(
            'SELECT c.*, e.nom, e.prenom FROM cloture_paie c LEFT JOIN employe e ON e.utilisateur_id = c.cloture_par_id WHERE c.annee = ? AND c.mois = ?',
            [$annee, $mois]
        );
    }

    public function creerCloture(int $annee, int $mois, int $parId, int $nb, int $brut, int $net): void
    {
        $this->pdo->prepare('INSERT INTO cloture_paie (annee, mois, cloture_par_id, nb_fiches, total_brut, total_net) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$annee, $mois, $parId, $nb, $brut, $net]);
    }

    public function archiverMois(int $annee, int $mois): int
    {
        $stmt = $this->pdo->prepare("UPDATE fiche_paie SET statut = 'archivee' WHERE annee = ? AND mois = ? AND statut = 'validee'");
        $stmt->execute([$annee, $mois]);
        return $stmt->rowCount();
    }

    /** Masse salariale mois par mois pour l'année. */
    public function totauxParMois(int $annee): array
    {
        return $this->lignes(
            'SELECT mois, COUNT(*) AS nb, SUM(salaire_brut) AS brut, SUM(salaire_net) AS net, SUM(total_retenues) AS retenues,
                    SUM(cotisations_employeur) AS employeur, SUM(total_heures_sup) AS hs
             FROM fiche_paie WHERE annee = ? GROUP BY mois ORDER BY mois',
            [$annee]
        );
    }

    public function totauxParDepartement(int $annee, int $mois): array
    {
        return $this->lignes(
            'SELECT d.nom, COUNT(*) AS nb, SUM(f.salaire_brut) AS brut, SUM(f.salaire_net) AS net
             FROM fiche_paie f JOIN employe e ON e.id = f.employe_id JOIN departement d ON d.id = e.departement_id
             WHERE f.annee = ? AND f.mois = ? GROUP BY d.id, d.nom ORDER BY net DESC',
            [$annee, $mois]
        );
    }
}
