-- Domaine D (Paie) : paramètres des heures supplémentaires (heures décimales : 18 = 18:00).
USE projet8_rh_paie;
SET NAMES utf8mb4;

INSERT INTO parametre_systeme (cle, valeur, description) VALUES
  ('heures_sup_heure_debut', '18', 'Heure à laquelle commencent les heures supplémentaires (18 = 18:00)'),
  ('heures_sup_heure_fin_max', '21', 'Heure limite des heures supplémentaires (21 = 21:00)')
ON DUPLICATE KEY UPDATE description = VALUES(description);
