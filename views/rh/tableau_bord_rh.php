<?php
require_once __DIR__ . '/../../config/init.php';
exigerRole(['rh']);
require_once __DIR__ . '/../cd/aides_cd.php';
require_once __DIR__ . '/../gestion/aides_gestion.php';
require_once __DIR__ . '/../../models/Employe.php';
require_once __DIR__ . '/../../services/TableauBordRhService.php';

$aujourdhui = new DateTimeImmutable('today');
$d = (new TableauBordRhService(new TableauBordRh($pdo), new Paie($pdo)))->donnees($aujourdhui);
$moi = (new Employe($pdo))->trouverParUtilisateurId((int) $_SESSION['utilisateur_id']);

$espace = 'rh';
$active = 'rh_tableau';
$pageTitle = 'Tableau de bord';
$titrePage = 'Bonjour, ' . ($moi['prenom'] ?? ($_SESSION['nom_affiche'] ?? '')) . ' !';
$sousTitre = ($moi ? h($moi['prenom'] . ' ' . $moi['nom']) . ' • ' : '') . 'Situation au ' . h(dateFr($aujourdhui->format('Y-m-d')));
$actionEntete = '<a href="compte_creation_rh.php" class="btn btn-outline-primary text-decoration-none"><i class="fa-solid fa-user-plus me-2" aria-hidden="true"></i>Nouvel employé</a>';

$parType = $d['par_type'];
$totalDemandes = $d['total_demandes'];
$maxDemandes = max(1, ...array_column($parType, 'nombre'));
$detailDemandes = implode(' • ', array_map(fn ($t) => $t['nombre'] . ' ' . $t['pluriel'], $parType));
$paie = $d['paie'];
$pluriel = fn (int $n, string $mot): string => $n . ' ' . $mot . ($n > 1 ? 's' : '');

include __DIR__ . '/../layout/debut_page.php';
?>

        <section class="app-kpis app-kpis--wide" aria-label="Chiffres clés">
          <article class="card-panel kpi-card">
            <div class="kpi-card__head">
              <span class="icon-tile icon-tile--sm"><i class="fa-solid fa-users" aria-hidden="true"></i></span>
              <p class="kpi-card__label">Employés actifs</p>
            </div>
            <p class="kpi-card__value kpi-card__value--neutral"><?= (int) $d['employes_actifs'] ?></p>
            <p class="kpi-card__meta"><?= h($pluriel((int) $d['departements'], 'département')) ?></p>
          </article>
          <article class="card-panel kpi-card">
            <div class="kpi-card__head">
              <span class="icon-tile icon-tile--sm icon-tile--danger"><i class="fa-solid fa-inbox" aria-hidden="true"></i></span>
              <p class="kpi-card__label">Demandes à traiter</p>
            </div>
            <p class="kpi-card__value kpi-card__value--danger"><?= $totalDemandes ?></p>
            <p class="kpi-card__meta"><?= h($detailDemandes) ?></p>
          </article>
          <article class="card-panel kpi-card">
            <div class="kpi-card__head">
              <span class="icon-tile icon-tile--sm icon-tile--warning"><i class="fa-regular fa-calendar" aria-hidden="true"></i></span>
              <p class="kpi-card__label">Contrats à échéance</p>
            </div>
            <p class="kpi-card__value kpi-card__value--warning"><?= count($d['contrats']) ?></p>
            <p class="kpi-card__meta">Dans les <?= TableauBordRhService::JOURS_ECHEANCE ?> prochains jours</p>
          </article>
          <article class="card-panel kpi-card">
            <div class="kpi-card__head">
              <span class="icon-tile icon-tile--sm"><i class="fa-solid fa-wallet" aria-hidden="true"></i></span>
              <p class="kpi-card__label"><?= $paie ? 'Net de ' . h(mb_strtolower($paie['libelle'])) : 'Paie' ?></p>
            </div>
            <?php if ($paie): ?>
            <p class="kpi-card__value kpi-card__value--neutral kpi-card__value--money"><?= h(montant((int) $paie['net'])) ?></p>
            <p class="kpi-card__meta"><?= (int) $paie['total'] ?> fiches calculées • <?= (int) $paie['publiees'] ?> validées</p>
            <?php else: ?>
            <p class="kpi-card__value kpi-card__value--neutral">—</p>
            <p class="kpi-card__meta">Aucune paie générée</p>
            <?php endif; ?>
          </article>
        </section>

        <div class="duo">
          <section class="card-panel">
            <div class="card-panel__head">
              <span class="icon-tile icon-tile--sm icon-tile--danger"><i class="fa-solid fa-inbox" aria-hidden="true"></i></span>
              <div>
                <h2 class="card-panel__title">Demandes à traiter</h2>
                <p class="card-panel__sub"><?= $totalDemandes ?> demande<?= $totalDemandes > 1 ? 's' : '' ?> en attente RH</p>
              </div>
            </div>
            <ul class="bar-list">
              <?php foreach ($parType as $type => $t): ?>
              <li class="bar-row">
                <a class="breadcrumb-link" href="demandes_rh.php?type=<?= h($type) ?>"><?= h($t['libelle']) ?></a>
                <span class="bar-track" aria-hidden="true"><span class="bar-fill" style="width: <?= (int) round($t['nombre'] / $maxDemandes * 100) ?>%"></span></span>
                <span class="bar-row__value"><?= (int) $t['nombre'] ?></span>
              </li>
              <?php endforeach; ?>
            </ul>
          </section>

          <section class="card-panel">
            <div class="card-panel__head">
              <span class="icon-tile icon-tile--sm"><i class="fa-solid fa-wallet" aria-hidden="true"></i></span>
              <h2 class="card-panel__title">Paie<?= $paie ? ' de ' . h(mb_strtolower($paie['libelle'])) : '' ?></h2>
            </div>
            <?php if ($paie): ?>
            <p class="stat-big"><?= (int) $paie['publiees'] ?> / <?= (int) $paie['total'] ?></p>
            <p class="stat-line mt-2"><?= (int) $paie['publiees'] ?> fiche<?= $paie['publiees'] > 1 ? 's' : '' ?> validée<?= $paie['publiees'] > 1 ? 's' : '' ?> • <?= h($pluriel((int) $paie['brouillons'], 'brouillon')) ?> ou à valider<?= $paie['cloture'] ? ' • mois clôturé' : '' ?></p>
            <div class="bar-track bar-track--lg my-3" role="progressbar" aria-label="Fiches validées" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= (int) $paie['pourcent'] ?>">
              <span class="bar-fill" style="width: <?= (int) $paie['pourcent'] ?>%"></span>
            </div>
            <p class="stat-line stat-line--strong mb-0"><?= h(montant((int) $paie['net'])) ?> nets calculés</p>
            <?php else: ?>
            <p class="mb-0">Aucune fiche de paie n’a encore été générée. Lancez la paie du mois depuis l’onglet Paie.</p>
            <?php endif; ?>
          </section>
        </div>

        <section class="card-panel">
          <div class="card-panel__head">
            <span class="icon-tile icon-tile--sm icon-tile--warning"><i class="fa-regular fa-clock" aria-hidden="true"></i></span>
            <h2 class="card-panel__title">Demandes prioritaires</h2>
          </div>
          <?php if (!$d['prioritaires']): ?>
          <p class="mb-0">Aucune demande en attente. Tout est à jour.</p>
          <?php else: ?>
          <div class="table-scroll" tabindex="0" role="region" aria-label="Demandes prioritaires">
            <table class="data-table">
              <caption class="visually-hidden">Demandes en attente de traitement par les RH, les plus anciennes d’abord</caption>
              <thead>
                <tr>
                  <th scope="col">Demande</th>
                  <th scope="col">Demandeur</th>
                  <th scope="col">Reçue le</th>
                  <th scope="col">Étape</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($d['prioritaires'] as $p):
                  $ref = ['conges' => 'CG', 'avances' => 'AV', 'modifications' => 'MO', 'attestations' => 'AT'][$p['type']] . '-' . str_pad((string) $p['id'], 4, '0', STR_PAD_LEFT);
                  $lien = 'demandes_rh.php?type=' . $p['type'] . ($p['type'] === 'avances' ? '&ref=' . (int) $p['id'] : ''); ?>
                <tr>
                  <td data-label="Demande"><a class="data-table__ref" href="<?= h($lien) ?>"><?= h($ref) ?></a> • <?= h($p['objet']) ?></td>
                  <td data-label="Demandeur"><?= h($p['prenom'] . ' ' . $p['nom']) ?></td>
                  <td data-label="Reçue le"><?= h(dateCourte($p['date'])) ?></td>
                  <td data-label="Étape"><span class="badge-status badge-status--warning badge-status--dot">En attente RH</span></td>
                </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <?php endif; ?>
        </section>

        <div class="app-actions">
          <a href="demandes_rh.php" class="btn btn-primary text-decoration-none">Traiter les demandes</a>
          <a href="paie_rh.php" class="btn btn-neutral text-decoration-none">Ouvrir la paie</a>
        </div>

        <section class="card-panel">
          <div class="card-panel__head">
            <span class="icon-tile icon-tile--sm icon-tile--warning"><i class="fa-regular fa-calendar" aria-hidden="true"></i></span>
            <h2 class="card-panel__title">Contrats à surveiller</h2>
          </div>
          <?php if (!$d['contrats']): ?>
          <p class="mb-0">Aucun contrat n’arrive à échéance dans les <?= TableauBordRhService::JOURS_ECHEANCE ?> prochains jours.</p>
          <?php else: ?>
          <div class="table-scroll" tabindex="0" role="region" aria-label="Contrats à surveiller">
            <table class="data-table">
              <caption class="visually-hidden">Contrats arrivant à échéance</caption>
              <thead>
                <tr>
                  <th scope="col">Employé</th>
                  <th scope="col">Département</th>
                  <th scope="col">Contrat</th>
                  <th scope="col">Échéance</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($d['contrats'] as $c): ?>
                <tr>
                  <td data-label="Employé"><?php personne($c['prenom'] . ' ' . $c['nom']); ?></td>
                  <td data-label="Département"><?= h($c['departement']) ?></td>
                  <td data-label="Contrat"><span class="chip chip--success"><?= h($c['type']) ?></span></td>
                  <td data-label="Échéance"><span class="due due--<?= $c['jours_restants'] <= 14 ? 'danger' : 'warning' ?>"><?= h(dateCourte($c['date_fin'])) ?></span> <small class="text-muted">(dans <?= (int) $c['jours_restants'] ?> j)</small></td>
                </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <?php endif; ?>
        </section>

        <div class="note-info" role="note">
          <i class="fa-solid fa-circle-info" aria-hidden="true"></i>
          <span>Les demandes de congé de la RH sont adressées au Directeur général. Retrouvez votre dossier personnel dans la navigation.</span>
        </div>

<?php include __DIR__ . '/../layout/fin_page.php'; ?>
