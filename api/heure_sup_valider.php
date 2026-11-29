<?php

require __DIR__ . '/../config/init.php';
require_once __DIR__ . '/../config/api.php';
require_once __DIR__ . '/../services/FabriqueChef.php';

exigerRole(['chef'], true);
exigerPost();

$auteur = auteurCourant();
$chef = FabriqueChef::equipe($pdo, $cfg)->chef($auteur['id']);
if ($chef === null) {
    reponseJson(403, ['ok' => false, 'message' => 'Aucun département ne vous est attribué comme chef.']);
}

$id = is_string($_POST['id'] ?? null) ? (int) $_POST['id'] : 0;

$resultat = FabriqueChef::heuresSup($pdo, $cfg)->valider($auteur['id'], $chef, $id);
$code = $resultat['ok'] ? 200 : ($resultat['http'] ?? 422);
unset($resultat['http']);
reponseJson($code, $resultat);
