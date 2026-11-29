<?php
require_once __DIR__ . '/../../config/init.php';
require_once __DIR__ .'/../../models/Employe.php';
require_once __DIR__ . '/../../models/Utilisateur.php';
require_once __DIR__ . '/../../models/Notification.php';
require_once __DIR__ . '/../../models/JournalAction.php';
require_once __DIR__ . '/../../services/AvanceService.php';
require_once __DIR__ . '/../../services/MailService.php';
exigerRole(['employe', 'chef', 'rh']);

$moi = (new Employe($pdo))->trouverParUtilisateurId((int) $_SESSION['utilisateur_id']);
if ($moi === null) {
    http_response_code(404);
    exit('Aucun dossier employé n\'est associé à ce compte.');
}

$service = new AvanceService(
    new AvanceSalaire($pdo),
    new ParametreSysteme($pdo),
    new JournalService(new JournalAction($pdo)),
    new NotificationService(new Notification($pdo), new Utilisateur($pdo), new MailService($cfg['mail'])),
    new AvanceJustificatifStorage()
);
$etat = $service->etat((int) $moi['id']);
$tot = $etat['totaux'];
$fmt = static fn (int $n): string => AvanceService::formaterMontant($n);
$etats = [
    'en_attente' => ['warning', 'En attente RH'],
    'accordee'   => ['success', 'Accordée'],
    'refusee'    => ['danger',  'Refusée'],
    'annulee'    => ['neutral', 'Annulée'],
];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Avances — PerPay</title>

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

    <?php $active = 'avances'; include __DIR__ . '/../layout/navbar.php'; ?>

    <div class="app-main">

      <header class="app-header">
        <div class="app-header__heading">
          <h1 class="app-header__title">Avances</h1>
        </div>
        <?php include __DIR__ . '/../layout/cloche.php'; ?>
      </header>

      <main class="app-content">
        <p class="app-meta"><?= h($moi['prenom'] . ' ' . $moi['nom']) ?> • <?= h($moi['matricule']) ?> • <strong>Avances sur salaire</strong></p>

        <section class="card-panel">
          <div class="card-panel__head"><span class="icon-tile icon-tile--sm"><i class="fa-regular fa-clock" aria-hidden="true"></i></span><h2 class="card-panel__title">Historique</h2></div>

          <div id="annulation-confirmation" class="alert alert-success d-none" role="status" aria-live="polite"><i class="fa-solid fa-circle-check me-1" aria-hidden="true"></i><span data-confirmation-label></span></div>
          <div id="annulation-erreur" class="alert alert-danger d-none" role="alert"></div>

          <?php if ($etat['historique'] === []): ?>
            <p class="mb-0">Vous n’avez encore fait aucune demande d’avance.</p>
          <?php else: ?>
          <div class="table-scroll" tabindex="0" role="region" aria-label="Historique des avances">
            <table class="data-table">
              <caption class="visually-hidden">Historique des avances</caption>
              <thead><tr><th scope="col">Référence / date</th><th scope="col">Montant</th><th scope="col">État</th><th scope="col">Retenue prévue</th><th scope="col"><span class="visually-hidden">Action</span></th></tr></thead>
              <tbody>
              <?php foreach ($etat['historique'] as $av):
                  $statut = isset($etats[$av['statut']]) ? $av['statut'] : 'en_attente';
                  $retenue = $service->libelleMois((int) $av['annee_retenue'], (int) $av['mois_retenue']); ?>
              <tr>
                <td data-label="Référence / date"><span class="data-table__ref data-table__stack">AV-<?= h(str_pad((string) $av['id'], 4, '0', STR_PAD_LEFT)) ?><small><?= h(date('d/m/Y', strtotime($av['date_demande']))) ?></small></span></td>
                <td data-label="Montant"><span class="data-table__ref"><?= h($fmt((int) $av['montant'])) ?></span></td>
                <td data-label="État">
                  <span class="badge-status badge-status--<?= h($etats[$statut][0]) ?>"><?= h($etats[$statut][1]) ?></span>
                  <?php if ($statut === 'refusee' && !empty($av['commentaire_decision'])): ?><small class="d-block data-table__muted"><?= h($av['commentaire_decision']) ?></small><?php endif; ?>
                </td>
                <td data-label="Retenue prévue">
                  <?php if ($statut === 'refusee' || $statut === 'annulee'): ?>
                    <span class="data-table__muted">Aucune retenue</span>
                  <?php elseif ($statut === 'accordee' && $av['fiche_paie_id'] !== null): ?>
                    <?= h($retenue) ?> • déjà retenue
                  <?php else: ?>
                    <?= h($retenue) ?>
                  <?php endif; ?>
                </td>
                <td data-label="Action">
                  <?php if ($statut === 'en_attente'): ?>
                    <button type="button" class="btn btn-danger-outline btn-sm" data-annuler-avance="/api/avance_annuler.php" data-valeur="<?= h($av['id']) ?>" data-erreur="annulation-erreur" data-confirmation="annulation-confirmation"><span data-libelle>Annuler</span></button>
                  <?php endif; ?>
                </td>
              </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <?php endif; ?>
        </section>

        <div class="app-split">

          <section class="card-panel">
            <div class="card-panel__head"><span class="icon-tile icon-tile--sm"><i class="fa-solid fa-circle-plus" aria-hidden="true"></i></span><h2 class="card-panel__title">Demander une avance</h2></div>

            <div id="avance-confirmation" class="alert alert-success d-none" role="status" aria-live="polite">
              <i class="fa-solid fa-circle-check me-1" aria-hidden="true"></i><span data-confirmation-label>Demande d’avance envoyée. La RH la traitera prochainement.</span>
            </div>
            <div id="avance-erreur" class="alert alert-danger d-none" role="alert"></div>

            <?php if (!$etat['peut_demander']): ?>
              <div class="note-info mb-3" role="note">
                <i class="fa-solid fa-circle-info" aria-hidden="true"></i>
                <span><?= h($etat['blocage']) ?></span>
              </div>
            <?php else: ?>
            <form id="form-avance" class="needs-validation" novalidate enctype="multipart/form-data"
                  data-api="/api/avance_demander.php" data-confirmation="avance-confirmation" data-erreur="avance-erreur" data-recharger>
              <div class="mb-3">
                <label for="montant-avance" class="form-label">Montant demandé (FCFA)</label>
                <input type="number" id="montant-avance" name="montant" class="form-control" min="<?= AvanceService::MONTANT_MIN ?>" max="<?= h($etat['plafond']) ?>" step="<?= AvanceService::PAS_MONTANT ?>" inputmode="numeric" placeholder="Ex. 30000" required>
                <div class="form-text">Multiple de <?= h($fmt(AvanceService::PAS_MONTANT)) ?>, plafond <?= h($fmt($etat['plafond'])) ?>.</div>
                <div class="invalid-feedback">Saisissez un montant valide (multiple de <?= AvanceService::PAS_MONTANT ?>, plafond <?= h($fmt($etat['plafond'])) ?>).</div>
              </div>

              <div class="mb-3">
                <label for="mois-retenue" class="form-label">Mois de retenue souhaité</label>
                <select id="mois-retenue" name="mois_retenue" class="form-select" required>
                  <option value="" selected disabled>Choisir un mois</option>
                  <?php foreach ($etat['mois'] as $m): ?>
                    <option value="<?= h($m['valeur']) ?>"><?= h($m['libelle']) ?></option>
                  <?php endforeach; ?>
                </select>
                <div class="invalid-feedback">Choisissez un mois de retenue.</div>
              </div>

              <div class="mb-3">
                <label for="motif-avance" class="form-label">Motif</label>
                <textarea id="motif-avance" name="motif" class="form-control" rows="3" minlength="5" maxlength="255" placeholder="Expliquez brièvement votre besoin" required></textarea>
                <div class="invalid-feedback">Indiquez le motif de votre demande (5 caractères minimum).</div>
              </div>

              <div class="note-info mb-3" role="note">
                <i class="fa-solid fa-circle-info" aria-hidden="true"></i>
                <span>Une avance accordée est déduite sur la fiche de paie du mois retenu. La RH peut ajuster ce mois à l’acceptation.</span>
              </div>

              <fieldset class="upload-group">
                <legend class="upload-group__legend">Justificatifs <span class="field-tag">Facultatifs</span></legend>
                <p class="upload-group__intro">Vous pouvez joindre jusqu’à 2 pièces (PDF, JPG ou PNG, 5 Mo maximum chacune). Aucune n’est obligatoire.</p>
                <div class="mb-3">
                  <label for="avance-justificatif-1" class="form-label">Justificatif 1 <span class="field-tag">Optionnel</span></label>
                  <input type="file" id="avance-justificatif-1" name="justificatif_1" class="form-control" accept=".pdf,.jpg,.jpeg,.png" data-max-mb="5">
                  <div class="invalid-feedback">Fichier trop volumineux (5 Mo maximum).</div>
                </div>
                <div class="mb-0">
                  <label for="avance-justificatif-2" class="form-label">Justificatif 2 <span class="field-tag">Optionnel</span></label>
                  <input type="file" id="avance-justificatif-2" name="justificatif_2" class="form-control" accept=".pdf,.jpg,.jpeg,.png" data-max-mb="5">
                  <div class="invalid-feedback">Fichier trop volumineux (5 Mo maximum).</div>
                </div>
              </fieldset>

              <button type="submit" class="btn btn-primary w-100 mt-3"><i class="fa-regular fa-paper-plane me-2" aria-hidden="true"></i>Envoyer la demande</button>
            </form>
            <?php endif; ?>
          </section>

          <div class="app-stack">
            <section class="card-panel">
              <div class="card-panel__head"><span class="icon-tile icon-tile--sm"><i class="fa-solid fa-circle-info" aria-hidden="true"></i></span><h2 class="card-panel__title">À savoir</h2></div>
              <ul class="bullet-list">
                <?php if ($etat['ouvertes'] > 0): ?>
                  <li>Vous avez <?= h($etat['ouvertes']) ?> demande<?= $etat['ouvertes'] > 1 ? 's' : '' ?> en attente de décision RH.</li>
                <?php endif; ?>
                <?php if ($etat['plafond'] !== null): ?>
                  <li>Plafond d’une avance : <?= h($fmt($etat['plafond'])) ?> (<?= h($etat['politique']['pct_max']) ?> % de votre salaire de base).</li>
                <?php endif; ?>
                <li>Une avance accordée est déduite de la fiche de paie du mois retenu.</li>
                <li>Une demande en attente peut être annulée depuis l’historique.</li>
              </ul>
            </section>

            <section class="card-panel">
              <h2 class="card-panel__title">Récapitulatif</h2>
              <ul class="kv-list">
                <li><span>Total accordé</span><span class="kv-list__value is-success"><?= h($fmt($tot['accordee'])) ?></span></li>
                <li><span>En attente</span><span class="kv-list__value is-warning"><?= h($fmt($tot['en_attente'])) ?></span></li>
                <li><span>Refusé</span><span class="kv-list__value is-danger"><?= h($fmt($tot['refusee'])) ?></span></li>
              </ul>
            </section>
          </div>
        </div>
      </main>
    </div>
  </div>

  <?php include __DIR__ . '/../layout/navbar_mobile.php'; ?>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script src="/public/js/forms.js"></script>
  <script src="/public/js/gestion.js"></script>
</body>
</html>
