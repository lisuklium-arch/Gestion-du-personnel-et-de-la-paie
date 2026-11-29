<?php
require_once __DIR__ . '/../../config/init.php';
exigerRole(['chef']);
require_once __DIR__ . '/aides_cd.php';
require_once __DIR__ . '/../../services/FabriqueChef.php';

$chef = FabriqueChef::equipe($pdo, $cfg)->chef((int) $_SESSION['utilisateur_id']);
if ($chef === null) {
    http_response_code(403);
    exit('Aucun département ne vous est attribué comme chef.');
}

$donnees = FabriqueChef::heuresSup($pdo, $cfg)->tableau($chef);
$liste = $donnees['lignes'];
$kpi = $donnees['kpi'];

$etats = [
    'saisie'       => ['À valider',    'warning'],
    'validee_chef' => ['Validée',      'success'],
    'integree'     => ['Intégrée',     'success'],
    'rejetee'      => ['Rejetée',      'danger'],
];
$h = static fn (float $v): string => HeuresSupService::formaterDuree($v);
$pluriel = static fn (int $n): string => $n . ' déclaration' . ($n > 1 ? 's' : '');

$pageTitle = 'Heures supplémentaires';
$active = 'heures';
$sousTitre = h($chef['departement']) . ' • ' . h(dateLongueFr(new DateTime('today')));
$scripts = ['vendor/chart.umd.min.js', 'cd.js'];

include __DIR__ . '/../layout/debut_cd.php';
?>

        <section class="app-kpis app-kpis--3" aria-label="Indicateurs des heures supplémentaires">
          <article class="card-panel kpi-card">
            <div class="kpi-card__head">
              <span class="icon-tile icon-tile--sm icon-tile--warning"><i class="fa-regular fa-hourglass-half" aria-hidden="true"></i></span>
              <p class="kpi-card__label">À valider</p>
            </div>
            <p class="kpi-card__value kpi-card__value--neutral"><?= h($h($kpi['saisie']['h'])) ?></p>
            <p class="kpi-card__meta"><?= h($pluriel($kpi['saisie']['n'])) ?> en attente</p>
          </article>
          <article class="card-panel kpi-card">
            <div class="kpi-card__head">
              <span class="icon-tile icon-tile--sm"><i class="fa-regular fa-circle-check" aria-hidden="true"></i></span>
              <p class="kpi-card__label">Validées</p>
            </div>
            <p class="kpi-card__value kpi-card__value--neutral"><?= h($h($kpi['validee_chef']['h'])) ?></p>
            <p class="kpi-card__meta"><?= h($pluriel($kpi['validee_chef']['n'])) ?> en attente de paie</p>
          </article>
          <article class="card-panel kpi-card">
            <div class="kpi-card__head">
              <span class="icon-tile icon-tile--sm"><i class="fa-solid fa-wallet" aria-hidden="true"></i></span>
              <p class="kpi-card__label">Intégrées à la paie</p>
            </div>
            <p class="kpi-card__value kpi-card__value--neutral"><?= h($h($kpi['integree']['h'])) ?></p>
            <p class="kpi-card__meta">Déjà reprises sur une fiche</p>
          </article>
        </section>

        <section class="card-panel">
          <div class="card-panel__head">
            <span class="icon-tile icon-tile--sm"><i class="fa-regular fa-clock" aria-hidden="true"></i></span>
            <h2 class="card-panel__title">Heures supplémentaires de l’équipe</h2>
          </div>

          <div id="hs-feedback" class="alert alert-success d-none" role="status" aria-live="polite"></div>
          <div id="hs-erreur" class="alert alert-danger d-none" role="alert"></div>

          <?php if ($liste === []): ?>
            <p class="mb-0">Aucune heure supplémentaire déclarée pour le moment.</p>
          <?php else: ?>
          <div class="table-scroll" tabindex="0" role="region" aria-label="Heures supplémentaires de l’équipe">
            <table class="data-table" id="table-hs">
              <caption class="visually-hidden">Heures supplémentaires déclarées par l’équipe</caption>
              <thead>
                <tr>
                  <th scope="col">Référence</th>
                  <th scope="col">Employé</th>
                  <th scope="col">Date</th>
                  <th scope="col">Durée</th>
                  <th scope="col">Motif</th>
                  <th scope="col">État</th>
                  <th scope="col" class="col-actions">Action</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($liste as $l):
                  $nom = $l['prenom'] . ' ' . $l['nom'];
                  [$etat, $ton] = $etats[$l['statut']] ?? [$l['statut'], 'neutral']; ?>
                <tr>
                  <td data-label="Référence" class="data-table__ref">HS-<?= h(str_pad((string) $l['id'], 4, '0', STR_PAD_LEFT)) ?></td>
                  <td data-label="Employé"><?php personne($nom, $l['matricule']); ?></td>
                  <td data-label="Date"><?= h(dateCourte($l['date_realisation'])) ?></td>
                  <td data-label="Durée"><?= h($h((float) $l['nb_heures'])) ?></td>
                  <td data-label="Motif"><?= h($l['motif']) ?></td>
                  <td data-label="État"><span class="badge-status badge-status--<?= h($ton) ?> badge-status--dot"><?= h($etat) ?></span></td>
                  <td data-label="Action" class="col-actions">
                    <?php if ($l['statut'] === 'saisie'): ?>
                      <button type="button" class="btn btn-outline-primary js-valider-hs" data-id="<?= (int) $l['id'] ?>">
                        <i class="fa-solid fa-check me-2" aria-hidden="true"></i>Valider
                      </button>
                    <?php else: ?>
                      <span class="data-table__muted" aria-hidden="true">—</span><span class="visually-hidden">Aucune action</span>
                    <?php endif; ?>
                  </td>
                </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <?php endif; ?>
          <div class="note-info mt-3" role="note">
            <i class="fa-solid fa-circle-info" aria-hidden="true"></i>
            <span>Une fois validées, les heures sont transmises à la paie avec leur montant, figé à la validation. Pour déclarer des heures à la place d’un membre de l’équipe, utilisez le bouton ci-dessous ou le menu « Actions » de la page Mon équipe.</span>
          </div>
        </section>

        <section class="card-panel" aria-labelledby="titre-graph-hs">
          <div class="card-panel__head">
            <span class="icon-tile icon-tile--sm"><i class="fa-solid fa-chart-column" aria-hidden="true"></i></span>
            <h2 class="card-panel__title" id="titre-graph-hs">Évolution des heures supplémentaires en <?= (int) date('Y') ?></h2>
          </div>
          <div id="graph-hs-erreur" class="alert alert-warning d-none" role="alert"></div>
          <div style="position:relative;height:300px">
            <canvas id="graph-hs" role="img" aria-label="Heures supplémentaires de l’équipe par mois en <?= (int) date('Y') ?>, selon leur état"></canvas>
          </div>
          <p class="card-panel__note" id="resume-hs"></p>
        </section>

        <div class="app-actions">
          <a href="heures_sup_ajout_cd.php" class="btn btn-primary text-decoration-none">
            <i class="fa-solid fa-plus me-2" aria-hidden="true"></i>Ajouter des heures supplémentaires
          </a>
        </div>

<?php include __DIR__ . '/../layout/fin_cd.php'; ?>
