<?php

require __DIR__ . '/../config/init.php';
require_once __DIR__ . '/../config/api.php';
require_once __DIR__ . '/../services/FabriqueChef.php';

exigerRole(['chef'], true);

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    reponseJson(405, ['ok' => false, 'message' => 'Méthode non autorisée.']);
}

$chef = FabriqueChef::equipe($pdo, $cfg)->chef(auteurCourant()['id']);
if ($chef === null) {
    reponseJson(403, ['ok' => false, 'message' => 'Aucun département ne vous est attribué comme chef.']);
}

$annee = (int) ($_GET['annee'] ?? date('Y'));
if ($annee < 2000 || $annee > 2100) {
    reponseJson(422, ['ok' => false, 'message' => 'Année invalide.']);
}

reponseJson(200, ['ok' => true] + FabriqueChef::heuresSup($pdo, $cfg)->statistiques($chef, $annee));
