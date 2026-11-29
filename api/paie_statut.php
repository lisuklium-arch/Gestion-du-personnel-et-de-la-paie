<?php

require __DIR__ . '/../config/init.php';
require_once __DIR__ . '/../config/api.php';
require_once __DIR__ . '/../services/FabriquePaie.php';

exigerRole(['rh'], true);
exigerPost();

$action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
$service = FabriquePaie::service($pdo, $cfg);
$auteur = auteurCourant()['id'];

if (($_POST['tous'] ?? '') === '1') {
    $resultat = $service->changerTout($auteur, $action, is_string($_POST['mois'] ?? null) ? $_POST['mois'] : '');
} else {
    $resultat = $service->changer($auteur, $action, is_string($_POST['id'] ?? null) ? (int) $_POST['id'] : 0);
}
$code = $resultat['ok'] ? 200 : ($resultat['http'] ?? 422);
unset($resultat['http']);
reponseJson($code, $resultat);
