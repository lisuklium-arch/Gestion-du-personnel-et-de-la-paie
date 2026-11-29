<?php

require_once __DIR__ . '/PaieService.php';
require_once __DIR__ . '/BulletinService.php';
require_once __DIR__ . '/JoursOuvrablesService.php';
require_once __DIR__ . '/MailService.php';
require_once __DIR__ . '/../models/Utilisateur.php';
require_once __DIR__ . '/../models/Notification.php';
require_once __DIR__ . '/../models/JournalAction.php';

/** Assemble le service de paie (évite de répéter la construction dans chaque page et API). */
class FabriquePaie
{
    public static function service(PDO $pdo, array $cfg): PaieService
    {
        $jours = new JoursOuvrablesService($pdo);
        return new PaieService(
            new Paie($pdo),
            new ParametreSysteme($pdo),
            new JournalService(new JournalAction($pdo)),
            new NotificationService(new Notification($pdo), new Utilisateur($pdo), new MailService($cfg['mail'])),
            static fn (string $date): bool => $jours->compter($date, $date) > 0
        );
    }

    public static function bulletins(PDO $pdo, array $cfg): BulletinService
    {
        return new BulletinService(
            self::service($pdo, $cfg),
            new Paie($pdo),
            new BulletinPdfService(),
            new Entreprise($pdo),
            new MailService($cfg['mail']),
            new JournalService(new JournalAction($pdo))
        );
    }
}
