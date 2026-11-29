<?php

require __DIR__ . '/../config/init.php';
require_once __DIR__ . '/../config/api.php';
require_once __DIR__ . '/../models/Employe.php';
require_once __DIR__ . '/../models/Utilisateur.php';
require_once __DIR__ . '/../models/Notification.php';
require_once __DIR__ . '/../models/JournalAction.php';
require_once __DIR__ . '/../services/AvanceService.php';
require_once __DIR__ . '/../services/MailService.php';

exigerRole(['employe', 'chef', 'rh'], true);
exigerPost();

$auteur = auteurCourant();
$employe = (new Employe($pdo))->trouverParUtilisateurId($auteur['id']);
if ($employe === null || $employe['statut'] !== 'actif') {
    reponseJson(403, ['ok' => false, 'message' => 'Aucun dossier employé actif n’est associé à ce compte.']);
}

$service = new AvanceService(
    new AvanceSalaire($pdo),
    new ParametreSysteme($pdo),
    new JournalService(new JournalAction($pdo)),
    new NotificationService(new Notification($pdo), new Utilisateur($pdo), new MailService($cfg['mail'])),
    new AvanceJustificatifStorage()
);

$resultat = $service->demander((int) $employe['id'], $auteur['id'], $_POST, $_FILES);
$code = $resultat['ok'] ? 200 : ($resultat['http'] ?? 422);
unset($resultat['http']);
reponseJson($code, $resultat);
