-- Domaine D (Paie) : avances de salaire côté employé.
-- Migration additive : à exécuter une seule fois sur projet8_rh_paie.
USE projet8_rh_paie;
SET NAMES utf8mb4;

-- Les avances déjà présentes (s'il y en a) sont rattachées au mois de leur demande.
ALTER TABLE avance_salaire
  ADD COLUMN annee_retenue SMALLINT UNSIGNED NOT NULL DEFAULT 2000 AFTER motif,
  ADD COLUMN mois_retenue TINYINT UNSIGNED NOT NULL DEFAULT 1 AFTER annee_retenue,
  ADD COLUMN commentaire_decision VARCHAR(255) NULL AFTER date_decision;

UPDATE avance_salaire
   SET annee_retenue = YEAR(date_demande), mois_retenue = MONTH(date_demande);

ALTER TABLE avance_salaire
  ALTER COLUMN annee_retenue DROP DEFAULT,
  ALTER COLUMN mois_retenue DROP DEFAULT,
  MODIFY COLUMN statut ENUM('en_attente','accordee','refusee','annulee') NOT NULL DEFAULT 'en_attente',
  ADD CONSTRAINT ck_avance_mois CHECK (mois_retenue BETWEEN 1 AND 12),
  ADD KEY idx_avance_retenue (statut, annee_retenue, mois_retenue);

CREATE TABLE IF NOT EXISTS avance_justificatif (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  avance_id     INT UNSIGNED NOT NULL,
  nom_original  VARCHAR(255) NOT NULL,
  chemin        VARCHAR(255) NOT NULL,
  mime          VARCHAR(100) NOT NULL,
  taille        INT UNSIGNED NOT NULL,
  date_depot    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_avjust_avance (avance_id),
  CONSTRAINT fk_avjust_avance FOREIGN KEY (avance_id)
    REFERENCES avance_salaire (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO parametre_systeme (cle, valeur, description) VALUES
  ('avance_max_pct_salaire', '50', 'Plafond d''une avance (% du salaire de base)'),
  ('avance_max_demandes_ouvertes', '1', 'Demandes d''avance en attente autorisées par employé'),
  ('avance_mois_max_retenue', '3', 'Nombre de mois de retenue proposés'),
  ('avance_jour_limite_demande', '0', 'Jour limite du mois pour une retenue sur le mois en cours (0 = retenue toujours le mois suivant)')
ON DUPLICATE KEY UPDATE description = VALUES(description);
