<?php
require_once __DIR__ . '/../../config/init.php';
require_once __DIR__ . '/../../models/Employe.php';
require_once __DIR__ . '/../../services/FabriquePaie.php';
require_once __DIR__ . '/../gestion/aides_gestion.php';
exigerRole(['employe', 'chef', 'rh']);

$moi = (new Employe($pdo))->trouverParUtilisateurId((int) $_SESSION['utilisateur_id']);
if ($moi === null) {
    http_response_code(404);
    exit('Aucun dossier employé n\'est associé à ce compte.');
}
$service = FabriquePaie::service($pdo, $cfg);
$fiches = $service->bulletinsEmploye((int) $moi['id']);
$annees = array_values(array_unique(array_map(fn ($f) => (int) $f['annee'], $fiches)));
$anneeChoisie = (int) ($_GET['annee'] ?? ($annees[0] ?? (int) date('Y')));
$affichees = array_values(array_filter($fiches, fn ($f) => (int) $f['annee'] === $anneeChoisie));
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Fiches de paie — PerPay</title>

  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">

  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

  <link rel="stylesheet" href="/public/css/tokens.css">
  <link rel="stylesheet" href="/public/css/base.css">
  <link rel="stylesheet" href="/public/css/components.css">
  <link rel="stylesheet" href="/public/css/layout.css">
  <?php include __DIR__ . '/../layout/head_notifications.php'; ?>
</head>
<body>

  <div class="app-shell">

    <?php $active = 'paie'; include __DIR__ . '/../layout/navbar.php'; ?>

    <div class="app-main">

      <header class="app-header">
        <div class="app-header__heading">
          <h1 class="app-header__title">Fiches de paie</h1>
        </div>
        <?php include __DIR__ . '/../layout/cloche.php'; ?>
      </header>

      <main class="app-content">
        <p class="app-meta app-meta--chips">
          <span><?= h($moi['prenom'] . ' ' . $moi['nom']) ?> · <?= h($moi['matricule']) ?> · Fiches validées uniquement</span>
          <span class="ms-auto"><span class="badge-status badge-status--success"><?= count($affichees) ?> fiche<?= count($affichees) > 1 ? 's' : '' ?></span></span>
        </p>

        <section class="card-panel">
          <div class="card-panel__head"><span class="icon-tile icon-tile--sm"><i class="fa-solid fa-file-lines" aria-hidden="true"></i></span><h2 class="card-panel__title">Mes bulletins</h2>
            <?php if (count($annees) > 1): ?>
            <div class="card-panel__aside"><form method="get"><label for="annee" class="visually-hidden">Année</label>
              <select id="annee" name="annee" class="form-select" aria-label="Année" onchange="this.form.submit()">
                <?php foreach ($annees as $a): ?><option value="<?= $a ?>"<?= $a === $anneeChoisie ? ' selected' : '' ?>><?= $a ?></option><?php endforeach; ?>
              </select></form></div>
            <?php endif; ?>
          </div>
          <?php if (!$affichees): ?>
          <p class="mb-0">Aucun bulletin disponible pour le moment. Votre bulletin apparaît ici dès que le service RH l’a validé.</p>
          <?php else: ?>
          <div class="table-scroll" tabindex="0" role="region" aria-label="Mes bulletins de paie">
            <table class="data-table">
              <caption class="visually-hidden">Mes bulletins de paie</caption>
              <thead><tr><th scope="col">Période</th><th scope="col">Net à payer</th><th scope="col">Publication</th><th scope="col">État</th></tr></thead>
              <tbody>
              <?php foreach ($affichees as $f): ?>
              <tr>
                <td data-label="Période"><span class="icon-tile icon-tile--sm me-2"><i class="fa-solid fa-file-lines" aria-hidden="true"></i></span><a class="data-table__ref" href="fiche_paie_detail_employe.php?id=<?= (int) $f['id'] ?>"><?= h(PaieService::libelleMois((int) $f['annee'], (int) $f['mois'])) ?></a></td>
                <td data-label="Net à payer"><span class="data-table__ref"><?= h(nombre((int) $f['salaire_net'])) ?> FCFA</span></td>
                <td data-label="Publication"><span class="data-table__muted"><?= $f['date_validation'] ? h((new DateTime($f['date_validation']))->format('d/m/Y')) : '—' ?></span></td>
                <td data-label="État"><span class="badge-status badge-status--success badge-status--dot">Validée</span></td>
              </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <?php endif; ?>
          <p class="card-panel__note">Les brouillons de paie ne sont pas visibles dans votre espace personnel.</p>
        </section>

        <?php if ($affichees): ?>
        <div class="app-actions">
          <a href="fiche_paie_detail_employe.php?id=<?= (int) $affichees[0]['id'] ?>" class="btn btn-primary text-decoration-none">
            <i class="fa-solid fa-file-invoice-dollar me-2" aria-hidden="true"></i>Ouvrir le dernier bulletin<i class="fa-solid fa-arrow-right ms-2" aria-hidden="true"></i>
          </a>
        </div>
        <?php endif; ?>
      </main>
    </div>
  </div>

  <?php include __DIR__ . '/../layout/navbar_mobile.php'; ?>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
