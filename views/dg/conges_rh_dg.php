<?php
require_once __DIR__ . '/../../config/init.php';
require_once __DIR__ . '/../../services/DemandeCongeService.php';
require_once __DIR__ . '/../layout/conges_helpers.php';
exigerRole(['dg']);

$svc = new DemandeCongeService($pdo);
$flash = $_SESSION['flash_conge'] ?? null;
unset($_SESSION['flash_conge']);
$detailId = (int) ($_GET['id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfExiger();
    $id = (int) ($_POST['id'] ?? 0);
    $decision = (string) ($_POST['decision'] ?? '');
    $commentaire = trim((string) ($_POST['commentaire'] ?? ''));
    try {
        $svc->decisionDg($id, (int) $_SESSION['utilisateur_id'], $decision, $commentaire !== '' ? $commentaire : null);
        $_SESSION['flash_conge'] = ['ok' => true, 'msg' => 'Décision DG enregistrée.'];
    } catch (Throwable $e) {
        $_SESSION['flash_conge'] = ['ok' => false, 'msg' => $e->getMessage()];
    }
    header('Location: conges_rh_dg.php' . ($id ? ('?id=' . $id) : ''));
    exit;
}

$liste = $svc->fileDg();
$detail = $detailId ? $svc->trouver($detailId) : null;
$vals = $detailId ? $svc->validationsDe($detailId) : [];
$soldes = [];
if ($detail) {
    $soldes = $svc->soldesEmploye((int) $detail['employe_id'], (int) substr((string) $detail['date_debut'], 0, 4));
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Congés RH — Direction</title>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
  <link rel="stylesheet" href="/public/css/tokens.css">
  <link rel="stylesheet" href="/public/css/base.css">
  <link rel="stylesheet" href="/public/css/components.css">
  <link rel="stylesheet" href="/public/css/layout.css">
  <link rel="stylesheet" href="/public/css/domaine-c.css">
  <?php include __DIR__ . '/../layout/head_page.php'; ?>
</head>
<body>
<div class="app-shell">
  <?php $active = 'dg_conges'; include __DIR__ . '/../layout/navbar_dg.php'; ?>
  <div class="app-main">
    <header class="app-header">
      <div class="app-header__heading">
        <h1 class="app-header__title">Congés des responsables RH</h1>
        <p class="app-header__sub">Validation exclusive du directeur général</p>
      </div>
      <?php include __DIR__ . '/../layout/cloche.php'; ?>
    </header>
    <main class="app-content">
      <?php if ($flash): ?><div class="dc-alert <?= !empty($flash['ok'])?'dc-alert--ok':'dc-alert--err' ?>"><?= h($flash['msg']) ?></div><?php endif; ?>

      <div class="dc-split">
        <section class="card-panel dc-elevated">
          <h2 class="card-panel__title">File d’attente</h2>
          <div class="table-responsive">
            <table class="table dc-table mb-0">
              <thead><tr><th>Employé RH</th><th>Type</th><th>Période</th><th>Jours</th><th>Statut</th><th></th></tr></thead>
              <tbody>
              <?php foreach ($liste as $d):
                [$lib,$cls]=conge_statut_badge($d['statut']); ?>
                <tr class="<?= $detailId===(int)$d['id']?'table-active':'' ?>">
                  <td><?= h($d['prenom'].' '.$d['nom']) ?></td>
                  <td><?= h($d['type_libelle']) ?></td>
                  <td><?= h(conge_fmt_date($d['date_debut'])) ?> – <?= h(conge_fmt_date($d['date_fin'])) ?></td>
                  <td><?= h(conge_fmt_nb($d['nb_jours'])) ?></td>
                  <td><span class="dc-badge <?= h($cls) ?>"><?= h($lib) ?></span></td>
                  <td><a href="?id=<?= (int)$d['id'] ?>">Ouvrir</a></td>
                </tr>
              <?php endforeach; if (!$liste): ?>
                <tr><td colspan="6" class="text-muted">Aucune demande.</td></tr>
              <?php endif; ?>
              </tbody>
            </table>
          </div>
        </section>

        <section class="card-panel dc-elevated">
          <?php if (!$detail): ?>
            <p class="text-muted mb-0">Sélectionnez une demande pour voir le motif, le justificatif, le solde et décider.</p>
          <?php else:
            [$lib,$cls]=conge_statut_badge($detail['statut']); ?>
            <h2 class="card-panel__title">Demande #<?= (int)$detail['id'] ?> · <span class="dc-badge <?= h($cls) ?>"><?= h($lib) ?></span></h2>
            <dl class="row small">
              <dt class="col-5">Employé</dt><dd class="col-7"><?= h($detail['prenom'].' '.$detail['nom']) ?> (<?= h($detail['matricule']) ?>)</dd>
              <dt class="col-5">Type</dt><dd class="col-7"><?= h($detail['type_libelle']) ?></dd>
              <dt class="col-5">Période</dt><dd class="col-7"><?= h(conge_fmt_date($detail['date_debut'])) ?> – <?= h(conge_fmt_date($detail['date_fin'])) ?></dd>
              <dt class="col-5">Jours décomptés</dt><dd class="col-7"><strong><?= h(conge_fmt_nb($detail['nb_jours'])) ?></strong></dd>
              <dt class="col-5">Motif</dt><dd class="col-7"><?= h($detail['motif'] ?: '—') ?></dd>
              <dt class="col-5">Justificatif</dt>
              <dd class="col-7">
                <?php if (!empty($detail['justificatif_chemin'])): ?>
                  <a href="/public/telecharger_justificatif.php?type=conge&id=<?= (int)$detail['id'] ?>">Télécharger</a>
                <?php else: ?>—<?php endif; ?>
              </dd>
            </dl>
            <h3 class="h6">Soldes <?= (int)substr((string)$detail['date_debut'],0,4) ?></h3>
            <?php if (!$soldes): ?><p class="small text-muted">Aucun solde.</p>
            <?php else: foreach ($soldes as $s): ?>
              <div class="small mb-1"><?= h($s['libelle']) ?> · dispo <strong><?= h(conge_fmt_nb($s['jours_disponibles'] ?? 0)) ?></strong></div>
            <?php endforeach; endif; ?>

            <?php if ($vals): ?>
              <h3 class="h6 mt-3">Décisions antérieures</h3>
              <ul class="dc-timeline">
                <?php foreach ($vals as $v): ?>
                  <li><strong><?= h($v['etape']) ?></strong> · <?= h($v['decision']) ?>
                    <div class="text-muted"><?= h($v['commentaire'] ?? '') ?></div>
                  </li>
                <?php endforeach; ?>
              </ul>
            <?php endif; ?>

            <?php if ($detail['statut'] === 'en_attente_dg'): ?>
              <form method="post" class="mt-3">
                <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
                <input type="hidden" name="id" value="<?= (int)$detail['id'] ?>">
                <label class="form-label">Commentaire de décision</label>
                <textarea name="commentaire" class="form-control mb-2" rows="2" placeholder="Motif du refus ou précision…"></textarea>
                <div class="dc-actions">
                  <button class="btn btn-primary" name="decision" value="approuve" type="submit">Approuver</button>
                  <button class="btn btn-neutral" name="decision" value="refuse" type="submit">Refuser</button>
                </div>
              </form>
            <?php endif; ?>
          <?php endif; ?>
        </section>
      </div>
    </main>
  </div>
</div>
</body>
</html>
