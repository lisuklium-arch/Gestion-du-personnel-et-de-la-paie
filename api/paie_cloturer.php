<?php

require __DIR__ . '/../config/init.php';
require_once __DIR__ . '/../config/api.php';
require_once __DIR__ . '/../services/FabriquePaie.php';

exigerRole(['rh'], true);
exigerPost();

$periode = is_string($_POST['mois'] ?? null) ? $_POST['mois'] : '';
$resultat = FabriquePaie::service($pdo, $cfg)->cloturer(auteurCourant()['id'], $periode, ($_POST['forcer'] ?? '') === '1');
reponseJson($resultat['ok'] ? 200 : 422, $resultat);
