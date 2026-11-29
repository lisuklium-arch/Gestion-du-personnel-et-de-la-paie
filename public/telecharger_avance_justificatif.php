<?php
/**
 * Téléchargement contrôlé d'un justificatif d'avance.
 * Employé : les siens ; RH et DG : tous ; chef : aucun.
 */
require_once __DIR__ . '/../config/init.php';
require_once __DIR__ . '/../models/AvanceSalaire.php';
require_once __DIR__ . '/../services/AvanceJustificatifStorage.php';

exigerRole(['employe', 'chef', 'rh', 'dg']);

$id = (int) ($_GET['id'] ?? 0);
if ($id <= 0) {
    http_response_code(400);
    exit('Requête invalide.');
}

$justificatif = (new AvanceSalaire($pdo))->trouverJustificatif($id);
$role = (string) ($_SESSION['role'] ?? '');
$proprietaire = $justificatif !== null && (int) $justificatif['utilisateur_id'] === (int) $_SESSION['utilisateur_id'];
$autorise = $justificatif !== null && (in_array($role, ['rh', 'dg'], true) || $proprietaire);

if (!$autorise) {
    http_response_code(403);
    exit('Accès refusé.');
}

$abs = (new AvanceJustificatifStorage())->cheminAbsolu((string) $justificatif['chemin']);
if ($abs === null) {
    http_response_code(404);
    exit('Fichier introuvable sur le serveur.');
}

$mimes = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'png' => 'image/png'];
$mime = $mimes[strtolower(pathinfo($abs, PATHINFO_EXTENSION))] ?? 'application/octet-stream';
$nom = preg_replace('/[^A-Za-z0-9._-]+/', '_', (string) $justificatif['nom_original']) ?: 'justificatif';

header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($abs));
header('Content-Disposition: inline; filename="' . $nom . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
readfile($abs);
exit;
