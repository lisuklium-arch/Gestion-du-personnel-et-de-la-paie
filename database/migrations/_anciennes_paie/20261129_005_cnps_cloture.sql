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
