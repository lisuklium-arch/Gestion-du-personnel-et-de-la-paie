<?php

    class Avance {
        private PDO $pdo;

        public function __construct(PDO $pdo) {
            $this->pdo = $pdo;
        }


        public function creer(int $employe_id ,int $montant , string $motif , string $mois , string $justificatif1 , string $justificatif2  ) {
            $stmt = $this->pdo->prepare(
                "INSERT INTO avance_salaire (employe_id , montant , motif , statut , mois , justificatif1 , justificatif2 , date_demande) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())"
            );
            $stmt->execute([$employe_id, $montant, $motif, $mois, $justificatif1, $justificatif2]);
            return $this->pdo->lastInsertId();  
        }

        public function listerDemandesAvancesSalaire() {
            $stmt = $this->pdo->query("SELECT * FROM avance_salaire");
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        }

        public function modifierStatut(int $avanceId, string $nouveauStatut , int $traitePar) {
            $stmt = $this->pdo->prepare("UPDATE avance_salaire SET statut = ? AND traite_par = ? AND date_decision = NOW()  WHERE id = ?");
            return $stmt->execute([$nouveauStatut, $traitePar, $avanceId]);
        }

    }
