<?php

require __DIR__ . '/../config/init.php';
require_once __DIR__ . '/../config/api.php';
require_once __DIR__ . '/../models/Utilisateur.php';
require_once __DIR__ . '/../models/Notification.php';
require_once __DIR__ . '/../models/JournalAction.php';
require_once __DIR__ . '/../services/AvanceRhService.php';
require_once __DIR__ . '/../services/MailService.php';

exigerRole(['rh'], true);

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    reponseJson(405, ['ok' => false, 'message' => 'Méthode non autorisée.']);
}

$annee = (int) ($_GET['annee'] ?? date('Y'));
if ($annee < 2000 || $annee > 2100) {
    reponseJson(422, ['ok' => false, 'message' => 'Année invalide.']);
}

$service = new AvanceRhService(
    new AvanceSalaire($pdo),
    new JournalService(new JournalAction($pdo)),
    new NotificationService(new Notification($pdo), new Utilisateur($pdo), new MailService($cfg['mail']))
);

reponseJson(200, ['ok' => true] + $service->statistiques($annee));
