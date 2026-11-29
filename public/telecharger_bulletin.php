<?php
/**
 * Téléchargement du PDF d'un bulletin.
 * RH : toute fiche (les brouillons portent la mention « provisoire ») ; employé ou chef : son bulletin validé uniquement.
 */
require_once __DIR__ . '/../config/init.php';
require_once __DIR__ . '/../models/Employe.php';
require_once __DIR__ . '/../services/FabriquePaie.php';

exigerRole(['employe', 'chef', 'rh']);

$id = (int) ($_GET['id'] ?? 0);
if ($id <= 0) {
    http_response_code(400);
    exit('Requête invalide.');
}

$role = (string) ($_SESSION['role'] ?? '');
$moi = (new Employe($pdo))->trouverParUtilisateurId((int) $_SESSION['utilisateur_id']);
$employeId = $moi !== null ? (int) $moi['id'] : 0;
if ($role !== 'rh' && $employeId === 0) {
    http_response_code(403);
    exit('Accès refusé.');
}

$fichier = FabriquePaie::bulletins($pdo, $cfg)->pdfPour($id, $role, $employeId);
if ($fichier === null) {
    http_response_code(404);
    exit('Bulletin introuvable.');
}

header('Content-Type: application/pdf');
header('Content-Length: ' . strlen($fichier['contenu']));
header('Content-Disposition: ' . (isset($_GET['voir']) ? 'inline' : 'attachment') . '; filename="' . $fichier['nom'] . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
echo $fichier['contenu'];
exit;
