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
