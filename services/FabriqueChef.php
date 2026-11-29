<?php

require_once __DIR__ . '/EquipeChefService.php';
require_once __DIR__ . '/HeuresSupService.php';
require_once __DIR__ . '/JoursOuvrablesService.php';
require_once __DIR__ . '/MailService.php';
require_once __DIR__ . '/../models/Utilisateur.php';
require_once __DIR__ . '/../models/Notification.php';
require_once __DIR__ . '/../models/JournalAction.php';

/** Assemble les services de l'espace chef (évite de répéter la construction dans chaque page et API). */
class FabriqueChef
{
    private static function estOuvrable(PDO $pdo): callable
    {
        $jours = new JoursOuvrablesService($pdo);
        return static fn (string $date): bool => $jours->compter($date, $date) > 0;
    }

    private static function notifications(PDO $pdo, array $cfg): NotificationService
    {
        return new NotificationService(new Notification($pdo), new Utilisateur($pdo), new MailService($cfg['mail']));
    }

    public static function equipe(PDO $pdo, array $cfg): EquipeChefService
    {
        return new EquipeChefService(new EquipeChef($pdo), new JournalService(new JournalAction($pdo)), self::notifications($pdo, $cfg), self::estOuvrable($pdo));
    }

    public static function heuresSup(PDO $pdo, array $cfg): HeuresSupService
    {
        return new HeuresSupService(new HeureSup($pdo), new EquipeChef($pdo), new ParametreSysteme($pdo),
            new JournalService(new JournalAction($pdo)), self::notifications($pdo, $cfg), self::estOuvrable($pdo));
    }
}
