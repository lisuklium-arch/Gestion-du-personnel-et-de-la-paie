<?php
require_once __DIR__ . '/../../config/init.php';
require_once __DIR__ . '/../../models/Employe.php';
require_once __DIR__ . '/../../models/Entreprise.php';
require_once __DIR__ . '/../../services/FabriquePaie.php';
require_once __DIR__ . '/../gestion/aides_gestion.php';
exigerRole(['employe', 'chef', 'rh']);

$moi = (new Employe($pdo))->trouverParUtilisateurId((int) $_SESSION['utilisateur_id']);
if ($moi === null) {
    http_response_code(404);
    exit('Aucun dossier employé n\'est associé à ce compte.');
}
$b = FabriquePaie::service($pdo, $cfg)->bulletinPourEmploye((int) ($_GET['id'] ?? 0), (int) $moi['id']);
if ($b === null) {
    http_response_code(404);
    exit('Bulletin introuvable.');
}
$entreprise = (new Entreprise($pdo))->obtenir();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Bulletin de paie — PerPay</title>

  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">

  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

  <link rel="stylesheet" href="/public/css/tokens.css">
  <link rel="stylesheet" href="/public/css/base.css">
  <link rel="stylesheet" href="/public/css/components.css">
  <link rel="stylesheet" href="/public/css/layout.css">
  <link rel="stylesheet" href="/public/css/bulletin.css">
  <?php include __DIR__ . '/../layout/head_notifications.php'; ?>
</head>
<body>

  <div class="app-shell">

    <?php $active = 'paie'; include __DIR__ . '/../layout/navbar.php'; ?>

    <div class="app-main">

      <header class="app-header">
        <div class="app-header__heading">
          <h1 class="app-header__title">Bulletin de paie</h1>
          <p class="app-header__sub"><?= h($b['periode']) ?> • <?= h($b['reference']) ?></p>
        </div>
        <?php include __DIR__ . '/../layout/cloche.php'; ?>
      </header>

      <main class="app-content">
        <div class="app-actions no-print mb-3">
          <a href="fiches_paie_employe.php" class="btn btn-neutral text-decoration-none"><i class="fa-solid fa-arrow-left me-2" aria-hidden="true"></i>Retour aux fiches</a>
          <a class="btn btn-primary text-decoration-none" href="/public/telecharger_bulletin.php?id=<?= (int) $b['fiche']['id'] ?>"><i class="fa-solid fa-download me-2" aria-hidden="true"></i>Télécharger le PDF</a>
          <button type="button" class="btn btn-neutral" data-imprimer><i class="fa-solid fa-print me-2" aria-hidden="true"></i>Imprimer</button>
        </div>

        <?php include __DIR__ . '/../gestion/bulletin_partiel.php'; ?>

        <div class="note-info no-print mt-3" role="note">
          <i class="fa-solid fa-lock" aria-hidden="true"></i>
          <span>Cette fiche est en lecture seule. Le PDF téléchargé est le document officiel de votre bulletin.</span>
        </div>
      </main>
    </div>
  </div>

  <?php include __DIR__ . '/../layout/navbar_mobile.php'; ?>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script src="/public/js/bulletin.js"></script>
</body>
</html>
