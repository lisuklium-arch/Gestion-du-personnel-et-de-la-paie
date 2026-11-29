<?php

require __DIR__ . '/../config/init.php';
require_once __DIR__ . '/../config/api.php';
require_once __DIR__ . '/../models/Utilisateur.php';
require_once __DIR__ . '/../models/Notification.php';
require_once __DIR__ . '/../models/JournalAction.php';
require_once __DIR__ . '/../services/AvanceRhService.php';
require_once __DIR__ . '/../services/MailService.php';

exigerRole(['rh'], true);
exigerPost();

$service = new AvanceRhService(
    new AvanceSalaire($pdo),
    new JournalService(new JournalAction($pdo)),
    new NotificationService(new Notification($pdo), new Utilisateur($pdo), new MailService($cfg['mail']))
);

$champ = static fn (string $nom): string => is_string($_POST[$nom] ?? null) ? $_POST[$nom] : '';
$commentaire = $champ('decision') === 'refuser' ? $champ('motif_refus') : $champ('commentaire');

$resultat = $service->decider(auteurCourant()['id'], (int) $champ('id'), $champ('decision'), $champ('mois_retenue'), $commentaire);
$code = $resultat['ok'] ? 200 : ($resultat['http'] ?? 422);
unset($resultat['http']);
reponseJson($code, $resultat);
