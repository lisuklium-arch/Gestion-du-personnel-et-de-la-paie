<?php

require __DIR__ . '/../config/init.php';
require_once __DIR__ . '/../config/api.php';
require_once __DIR__ . '/../models/Employe.php';
require_once __DIR__ . '/../services/JournalService.php';

exigerRole(['rh'], true);
exigerPost();
$employeId = filter_var($_POST['employe_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$dateSortie = is_string($_POST['date_sortie'] ?? null) ? $_POST['date_sortie'] : '';
$date = DateTime::createFromFormat('!Y-m-d', $dateSortie);
if ($employeId === false || $date === false || $date->format('Y-m-d') !== $dateSortie) {
    reponseJson(422, ['ok' => false, 'message' => 'Dossier ou date de sortie invalide.']);
}
$employes = new Employe($pdo);
$dossier = $employes->trouver((int) $employeId);
if ($dossier === null || $dateSortie < $dossier['date_embauche'] || $dateSortie > date('Y-m-d')) {
    reponseJson(422, ['ok' => false, 'message' => 'La date de sortie doit être comprise entre la date d’embauche et aujourd’hui.']);
}
if (!$employes->declarerSortie((int) $employeId, $dateSortie)) {
    reponseJson(422, ['ok' => false, 'message' => 'Ce dossier est déjà sorti ou ne peut pas être mis à jour.']);
}
(new JournalService(new JournalAction($pdo)))->enregistrer((int) $_SESSION['utilisateur_id'], 'declaration_sortie_employe', 'employe', (int) $employeId, ['statut' => $dossier['statut']], ['statut' => 'sorti', 'date_sortie' => $dateSortie]);
reponseJson(200, ['ok' => true, 'message' => 'Sortie du dossier enregistrée.', 'date_sortie' => $dateSortie]);
