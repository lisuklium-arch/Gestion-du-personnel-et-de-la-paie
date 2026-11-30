<?php

require __DIR__ . '/../config/init.php';
require_once __DIR__ . '/../config/api.php';
require_once __DIR__ . '/../services/AttestationService.php';

exigerRole(['rh'], true);
exigerPost();
$id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$decision = is_string($_POST['decision'] ?? null) ? $_POST['decision'] : '';
if ($id === false) reponseJson(422, ['ok' => false, 'message' => 'Demande invalide.']);

$journal = new JournalService(new JournalAction($pdo));
$notifications = new NotificationService(new Notification($pdo), new Utilisateur($pdo), new MailService($cfg['mail']));
$regles = new DocumentAdministratifService($pdo, new Employe($pdo), new Contrat($pdo), new DemandeDocument($pdo), new Utilisateur($pdo), $journal, $notifications);
$service = new AttestationService($pdo, new DemandeDocument($pdo), new DocumentEmploye($pdo), $regles, $journal, $notifications, __DIR__ . '/../storage/documents');
$resultat = $service->traiter((int) $_SESSION['utilisateur_id'], $id, $decision);
reponseJson($resultat['ok'] ? 200 : 422, $resultat);
