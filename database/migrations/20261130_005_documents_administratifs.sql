-- Domaine B · Documents administratifs enrichis.
-- Préserve les demandes et documents déjà existants.

START TRANSACTION;

ALTER TABLE employe
    ADD COLUMN date_sortie DATE NULL AFTER date_embauche;

ALTER TABLE demande_document
    ADD COLUMN donnees_demande TEXT NULL AFTER motif,
    ADD COLUMN date_traitement DATETIME NULL AFTER traite_par_id;

ALTER TABLE document_employe
    ADD COLUMN reference_document VARCHAR(50) NULL AFTER nom_fichier,
    ADD COLUMN date_emission DATETIME NULL AFTER date_ajout,
    ADD UNIQUE KEY uq_document_employe_reference (reference_document);

COMMIT;
