<?php

require __DIR__ . '/../config/init.php';
require_once __DIR__ . '/../config/api.php';
require_once __DIR__ . '/../services/FabriqueChef.php';

exigerRole(['chef'], true);
exigerPost();

$auteur = auteurCourant();
$service = FabriqueChef::equipe($pdo, $cfg);
$chef = $service->chef($auteur['id']);
if ($chef === null) {
    reponseJson(403, ['ok' => false, 'message' => 'Aucun département ne vous est attribué comme chef.']);
}

$champ = static fn (string $nom): string => is_string($_POST[$nom] ?? null) ? $_POST[$nom] : '';

$resultat = $service->marquerAbsence(
    $auteur['id'], $chef, (int) $champ('employe_id'), $champ('date_absence'), $champ('motif'), $champ('commentaire')
);
$code = $resultat['ok'] ? 200 : ($resultat['http'] ?? 422);
unset($resultat['http']);
reponseJson($code, $resultat);
