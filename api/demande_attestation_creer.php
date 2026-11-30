<?php

require __DIR__ . '/../config/init.php';
require_once __DIR__ . '/../config/api.php';
require_once __DIR__ . '/../services/DocumentAdministratifService.php';

exigerRole(['employe', 'chef', 'rh'], true);
exigerPost();

$journal = new JournalService(new JournalAction($pdo));
$service = new DocumentAdministratifService(
    $pdo,
    new Employe($pdo),
    new Contrat($pdo),
    new DemandeDocument($pdo),
    new Utilisateur($pdo),
    $journal,
    new NotificationService(new Notification($pdo), new Utilisateur($pdo), new MailService($cfg['mail']))
);
$resultat = $service->creerPourUtilisateur((int) $_SESSION['utilisateur_id'], $_POST);
reponseJson($resultat['ok'] ? 201 : 422, $resultat);
