<?php

require __DIR__ . '/../config/init.php';
require_once __DIR__ . '/../config/api.php';
require_once __DIR__ . '/../services/FabriquePaie.php';

exigerRole(['rh'], true);

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    reponseJson(405, ['ok' => false, 'message' => 'Méthode non autorisée.']);
}

$service = FabriquePaie::service($pdo, $cfg);
$periode = $service->lirePeriode($_GET['mois'] ?? '');
if ($periode === null) {
    reponseJson(422, ['ok' => false, 'message' => 'Mois invalide.']);
}

reponseJson(200, ['ok' => true] + $service->statistiques($periode[0], $periode[1]));
