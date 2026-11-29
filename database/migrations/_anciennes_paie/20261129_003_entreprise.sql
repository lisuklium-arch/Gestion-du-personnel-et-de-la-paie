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
