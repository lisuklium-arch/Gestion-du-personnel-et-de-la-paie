-- Domaine D (Paie) : migration regroupée (avances, heures sup., entreprise, bulletins, CNPS, clôture).
-- À exécuter UNE SEULE FOIS sur projet8_rh_paie (remplace les 5 fichiers 20261129_*).
USE projet8_rh_paie;
SET NAMES utf8mb4;

-- ============ 20261129_domaine_d_avances.sql ============
-- Domaine D (Paie) : avances de salaire côté employé.
-- Migration additive : à exécuter une seule fois sur projet8_rh_paie.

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

-- ============ 20261129_002_domaine_d_heures_sup.sql ============
-- Domaine D (Paie) : paramètres des heures supplémentaires (heures décimales : 18 = 18:00).

INSERT INTO parametre_systeme (cle, valeur, description) VALUES
  ('heures_sup_heure_debut', '18', 'Heure à laquelle commencent les heures supplémentaires (18 = 18:00)'),
  ('heures_sup_heure_fin_max', '21', 'Heure limite des heures supplémentaires (21 = 21:00)')
ON DUPLICATE KEY UPDATE description = VALUES(description);

-- ============ 20261129_003_entreprise.sql ============
-- Informations de l'entreprise (affichées en en-tête des bulletins de paie). Une seule ligne (id = 1).
CREATE TABLE IF NOT EXISTS entreprise (
    id              TINYINT UNSIGNED NOT NULL DEFAULT 1,
    nom             VARCHAR(150) NOT NULL,
    raison_sociale  VARCHAR(150) NOT NULL,
    adresse         VARCHAR(255) NOT NULL,
    code_postal     VARCHAR(10)  NOT NULL,
    ville           VARCHAR(100) NULL,
    siret           VARCHAR(20)  NULL,
    date_modification DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    CONSTRAINT chk_entreprise_unique CHECK (id = 1)
) ENGINE=InnoDB;

-- ============ 20261129_004_paie.sql ============
-- Domaine D : génération des bulletins de paie.

-- Instantané des jours du mois (colonne de gauche du bulletin) : figé à la génération.
ALTER TABLE fiche_paie
    ADD COLUMN jours_ouvrables          DECIMAL(4,1) NOT NULL DEFAULT 0 AFTER salaire_net,
    ADD COLUMN jours_travailles         DECIMAL(4,1) NOT NULL DEFAULT 0 AFTER jours_ouvrables,
    ADD COLUMN jours_absence            DECIMAL(4,1) NOT NULL DEFAULT 0 AFTER jours_travailles,
    ADD COLUMN jours_absence_justifiee  DECIMAL(4,1) NOT NULL DEFAULT 0 AFTER jours_absence,
    ADD COLUMN jours_conge              DECIMAL(4,1) NOT NULL DEFAULT 0 AFTER jours_absence_justifiee,
    ADD COLUMN jours_json               TEXT NULL AFTER jours_conge,
    ADD COLUMN cotisations_employeur    DECIMAL(12,0) NOT NULL DEFAULT 0 AFTER jours_json,
    ADD COLUMN date_generation          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP AFTER cotisations_employeur;

-- Part patronale affichée dans la colonne « Employeur ».
ALTER TABLE ligne_paie
    ADD COLUMN montant_employeur DECIMAL(12,0) NULL AFTER montant;

INSERT INTO parametre_systeme (cle, valeur, description) VALUES
 ('cotisation_cnps_patronale_pct', '11.2', 'Taux de cotisation patronale CNPS (%)')
ON DUPLICATE KEY UPDATE cle = cle;

-- ============ 20261129_005_cnps_cloture.sql ============
-- CNPS : part salariale 4,2 % sur un salaire plafonné à 750 000 FCFA / mois.
UPDATE parametre_systeme SET valeur = '4.2', description = 'Taux de cotisation salariale CNPS (%)'
 WHERE cle = 'cotisation_cnps_pct' AND valeur = '2.8';
INSERT INTO parametre_systeme (cle, valeur, description) VALUES
 ('cotisation_cnps_plafond', '750000', 'Plafond mensuel de l''assiette CNPS (FCFA)')
ON DUPLICATE KEY UPDATE cle = cle;
UPDATE rubrique_paie SET valeur_defaut = 4.2 WHERE code = 'CNPS' AND valeur_defaut = 2.8;

-- Clôture mensuelle de la paie : une ligne par mois clôturé (irréversible).
CREATE TABLE IF NOT EXISTS cloture_paie (
    annee           SMALLINT UNSIGNED NOT NULL,
    mois            TINYINT UNSIGNED NOT NULL,
    cloture_par_id  INT UNSIGNED NOT NULL,
    date_cloture    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    nb_fiches       INT UNSIGNED NOT NULL,
    total_brut      DECIMAL(14,0) NOT NULL,
    total_net       DECIMAL(14,0) NOT NULL,
    PRIMARY KEY (annee, mois),
    CONSTRAINT ck_cloture_mois CHECK (mois BETWEEN 1 AND 12),
    CONSTRAINT fk_cloture_par FOREIGN KEY (cloture_par_id)
        REFERENCES utilisateur (id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB;

