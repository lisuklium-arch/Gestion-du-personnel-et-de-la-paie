<?php
require_once __DIR__ . '/../../config/init.php';
exigerRole(['rh']);
require_once __DIR__ . '/../gestion/aides_gestion.php';
require_once __DIR__ . '/../../models/Referentiel.php';
require_once __DIR__ . '/../../services/FabriquePaie.php';

$espace = 'rh';
$active = 'rh_paie';
$pageTitle = 'Paie';
$scripts = ['forms.js', 'gestion.js', 'vendor/chart.umd.min.js', 'paie_rh.js'];

$service = FabriquePaie::service($pdo, $cfg);
$moisListe = $service->moisProposes();
$moisChoisi = (string) ($_GET['mois'] ?? array_key_first($moisListe));
if (!isset($moisListe[$moisChoisi])) {
    $moisChoisi = array_key_first($moisListe);
}
[$annee, $mois] = array_map('intval', explode('-', $moisChoisi));
$departements = (new Referentiel($pdo))->listerDepartements();
$deptId = (int) ($_GET['dept'] ?? 0);
if (!in_array($deptId, array_map(fn ($d) => (int) $d['id'], $departements), true)) {
    $deptId = 0;
}

$t = $service->tableau($annee, $mois, $deptId ?: null);
$c = $t['compteurs'];
$nb = fn (string $s): int => (int) ($c[$s]['nb'] ?? 0);
$aTraiter = $nb('brouillon') + $nb('verifiee');
$moisTexte = $moisListe[$moisChoisi];
$sousTitre = h($moisTexte) . ' • Tous les montants sont exprimés en FCFA entiers';
$fcfa = fn ($v): string => nombre((int) $v) . "\u{00A0}FCFA";
$cloture = $t['cloture'];
$publiees = $nb('validee') + $nb('archivee');
$peutCloturer = $cloture === null && $t['total'] > 0 && $aTraiter === 0;
$etats = ['brouillon' => ['Brouillon', 'warning'], 'verifiee' => ['Vérifiée', 'neutral'], 'validee' => ['Validée', 'success'], 'archivee' => ['Archivée', 'neutral']];

include __DIR__ . '/../layout/debut_page.php';
?>

        <section class="card-panel">
          <div class="card-panel__head">
            <span class="icon-tile icon-tile--sm"><i class="fa-regular fa-calendar" aria-hidden="true"></i></span>
            <h2 class="card-panel__title">Période de paie</h2>
          </div>
          <form method="get" class="filter-bar" aria-label="Choisir la période et le département">
            <div class="filter-bar__field">
              <label for="paie-mois" class="form-label">Mois</label>
              <select id="paie-mois" name="mois" class="form-select" data-autosubmit><?= optionsSelect($moisListe, $moisChoisi) ?></select>
            </div>
            <div class="filter-bar__field">
              <label for="paie-dept" class="form-label">Département</label>
              <select id="paie-dept" name="dept" class="form-select" data-autosubmit>
                <?= optionsSelect(['' => 'Tous les départements'] + array_column(array_map(fn ($d) => ['k' => (string) $d['id'], 'v' => $d['nom']], $departements), 'v', 'k'), $deptId ? (string) $deptId : '') ?>
              </select>
            </div>
            <noscript><button type="submit" class="btn btn-neutral">Afficher</button></noscript>
          </form>
        </section>

        <section class="app-kpis app-kpis--3" aria-label="Chiffres clés de la paie">
          <article class="card-panel kpi-card">
            <div class="kpi-card__head">
              <span class="icon-tile icon-tile--sm"><i class="fa-regular fa-file-lines" aria-hidden="true"></i></span>
              <p class="kpi-card__label">Fiches générées</p>
            </div>
            <p class="kpi-card__value kpi-card__value--neutral"><?= (int) $t['total'] ?></p>
            <p class="kpi-card__meta"><?= $nb('validee') + $nb('archivee') ?> validée(s) • <?= $nb('verifiee') ?> vérifiée(s) • <?= $nb('brouillon') ?> brouillon(s)</p>
          </article>
          <article class="card-panel kpi-card">
            <div class="kpi-card__head">
              <span class="icon-tile icon-tile--sm"><i class="fa-solid fa-wallet" aria-hidden="true"></i></span>
              <p class="kpi-card__label">Net total calculé</p>
            </div>
            <p class="kpi-card__value kpi-card__value--neutral kpi-card__value--money"><?= h($fcfa($t['net_total'])) ?></p>
            <p class="kpi-card__meta">Dont <?= h($fcfa(($c['validee']['net'] ?? 0) + ($c['archivee']['net'] ?? 0))) ?> validés</p>
          </article>
          <article class="card-panel kpi-card">
            <div class="kpi-card__head">
              <span class="icon-tile icon-tile--sm icon-tile--warning"><i class="fa-regular fa-clock" aria-hidden="true"></i></span>
              <p class="kpi-card__label">À traiter</p>
            </div>
            <p class="kpi-card__value kpi-card__value--warning"><?= $aTraiter + $t['a_generer'] ?></p>
            <p class="kpi-card__meta"><?= (int) $t['a_generer'] ?> à générer • <?= $aTraiter ?> à vérifier ou valider</p>
          </article>
        </section>

        <section class="card-panel">
          <div class="card-panel__head">
            <span class="icon-tile icon-tile--sm"><i class="fa-solid fa-gears" aria-hidden="true"></i></span>
            <h2 class="card-panel__title">Actions du mois</h2>
          </div>
          <div id="paie-confirmation" class="alert alert-success d-none" role="status" aria-live="polite">
            <i class="fa-solid fa-circle-check me-1" aria-hidden="true"></i><span data-confirmation-label></span>
          </div>
          <div id="paie-erreur" class="alert alert-danger d-none" role="alert"></div>
          <?php if ($cloture !== null): ?>
          <div class="note-info mb-3" role="note">
            <i class="fa-solid fa-lock" aria-hidden="true"></i>
            <span>Mois clôturé le <?= h(dateHeure($cloture['date_cloture'])) ?><?= $cloture['nom'] ? ' par ' . h($cloture['prenom'] . ' ' . $cloture['nom']) : '' ?> : <?= (int) $cloture['nb_fiches'] ?> fiche(s) archivée(s), net total <?= h($fcfa($cloture['total_net'])) ?>. Plus aucune modification n’est possible.</span>
          </div>
          <?php endif; ?>
          <div class="app-actions">
            <?php if ($cloture === null): ?>
            <form class="needs-validation" novalidate data-api="/api/paie_generer.php" data-confirmation="paie-confirmation" data-erreur="paie-erreur" data-message-serveur data-recharger>
              <input type="hidden" name="mois" value="<?= h($moisChoisi) ?>">
              <button type="submit" class="btn btn-primary"><i class="fa-solid fa-file-circle-plus me-2" aria-hidden="true"></i><?= $t['total'] > 0 ? 'Régénérer les brouillons' : 'Générer la paie du mois' ?></button>
            </form>
            <form class="needs-validation" novalidate data-api="/api/paie_statut.php" data-confirmation="paie-confirmation" data-erreur="paie-erreur" data-message-serveur data-recharger>
              <input type="hidden" name="mois" value="<?= h($moisChoisi) ?>"><input type="hidden" name="action" value="verifier"><input type="hidden" name="tous" value="1">
              <button type="submit" class="btn btn-neutral"<?= $nb('brouillon') ? '' : ' disabled' ?>><i class="fa-solid fa-list-check me-2" aria-hidden="true"></i>Vérifier tous les brouillons</button>
            </form>
            <form class="needs-validation" novalidate data-api="/api/paie_statut.php" data-confirmation="paie-confirmation" data-erreur="paie-erreur" data-message-serveur data-recharger>
              <input type="hidden" name="mois" value="<?= h($moisChoisi) ?>"><input type="hidden" name="action" value="valider"><input type="hidden" name="tous" value="1">
              <button type="submit" class="btn btn-neutral"<?= $nb('verifiee') ? '' : ' disabled' ?>><i class="fa-solid fa-check-double me-2" aria-hidden="true"></i>Valider toutes les fiches vérifiées</button>
            </form>
            <?php endif; ?>
            <form class="needs-validation" novalidate data-api="/api/paie_envoyer.php" data-confirmation="paie-confirmation" data-erreur="paie-erreur" data-message-serveur data-recharger>
              <input type="hidden" name="mois" value="<?= h($moisChoisi) ?>"><input type="hidden" name="tous" value="1">
              <button type="submit" class="btn btn-neutral"<?= $publiees ? '' : ' disabled' ?>><i class="fa-solid fa-paper-plane me-2" aria-hidden="true"></i>Envoyer les bulletins par e-mail</button>
            </form>
          </div>

          <?php if ($cloture === null): ?>
          <form class="needs-validation mt-3" novalidate data-api="/api/paie_cloturer.php" data-confirmation="paie-confirmation" data-erreur="paie-erreur" data-message-serveur data-recharger>
            <input type="hidden" name="mois" value="<?= h($moisChoisi) ?>">
            <div class="form-check mb-2">
              <input class="form-check-input" type="checkbox" id="cloture-ok" required<?= $peutCloturer ? '' : ' disabled' ?>>
              <label class="form-check-label" for="cloture-ok">Je confirme la clôture de <?= h(mb_strtolower($moisTexte)) ?> : les fiches seront archivées et ne pourront plus être modifiées (irréversible).</label>
              <div class="invalid-feedback">Cochez pour confirmer.</div>
            </div>
            <?php if ($peutCloturer && $t['a_generer'] > 0): ?>
            <div class="form-check mb-2">
              <input class="form-check-input" type="checkbox" id="cloture-forcer" name="forcer" value="1">
              <label class="form-check-label" for="cloture-forcer"><?= (int) $t['a_generer'] ?> employé(s) n’ont pas de fiche : clôturer quand même.</label>
            </div>
            <?php endif; ?>
            <button type="submit" class="btn btn-danger-outline"<?= $peutCloturer ? '' : ' disabled' ?>><i class="fa-solid fa-lock me-2" aria-hidden="true"></i>Clôturer le mois</button>
            <?php if (!$peutCloturer): ?><span class="ms-2 text-muted small"><?= $t['total'] === 0 ? 'Générez d’abord la paie du mois.' : 'Toutes les fiches doivent être validées.' ?></span><?php endif; ?>
          </form>
          <?php endif; ?>

          <div class="note-info mt-3" role="note">
            <i class="fa-solid fa-circle-info" aria-hidden="true"></i>
            <span>La génération calcule le salaire de base (prorata si entrée ou sortie en cours de mois), les primes du poste et de l’employé, les heures supplémentaires validées par les chefs, la cotisation CNPS, les absences non justifiées et les avances à retenir. Seuls les brouillons sont recalculés ; une fiche vérifiée ou validée n’est jamais modifiée. La validation publie le bulletin à l’employé.</span>
          </div>
        </section>

        <section class="card-panel">
          <div class="card-panel__head">
            <span class="icon-tile icon-tile--sm"><i class="fa-solid fa-file-invoice-dollar" aria-hidden="true"></i></span>
            <h2 class="card-panel__title">Fiches de <?= h(mb_strtolower($moisTexte)) ?></h2>
          </div>
          <?php if (!$t['fiches']): ?>
            <p class="mb-0">Aucune fiche pour cette sélection<?= $t['a_generer'] > 0 ? ' : ' . (int) $t['a_generer'] . ' employé(s) à payer, utilisez « Générer la paie du mois »' : '' ?>.</p>
          <?php else: ?>
            <div class="table-scroll" tabindex="0" role="region" aria-label="Fiches de paie du mois">
              <table class="data-table">
                <caption class="visually-hidden">Fiches de paie de <?= h($moisTexte) ?></caption>
                <thead>
                  <tr>
                    <th scope="col">Employé</th>
                    <th scope="col">Département</th>
                    <th scope="col" class="col-amount">Brut FCFA</th>
                    <th scope="col" class="col-amount">Retenues FCFA</th>
                    <th scope="col" class="col-amount">Net FCFA</th>
                    <th scope="col">État</th>
                    <th scope="col">PDF</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($t['fiches'] as $f): [$libEtat, $ton] = $etats[$f['statut']] ?? [$f['statut'], 'neutral']; ?>
                  <tr>
                    <td data-label="Employé"><a class="data-table__ref" href="bulletin_rh.php?id=<?= (int) $f['id'] ?>"><?= h($f['prenom'] . ' ' . $f['nom']) ?></a><br><small class="text-muted"><?= h($f['matricule']) ?> • <?= h($f['poste']) ?></small></td>
                    <td data-label="Département"><?= h($f['departement']) ?></td>
                    <td data-label="Brut FCFA" class="col-amount"><?= h(nombre((int) $f['salaire_brut'])) ?></td>
                    <td data-label="Retenues FCFA" class="col-amount"><?= h(nombre((int) $f['total_retenues'])) ?></td>
                    <td data-label="Net FCFA" class="col-amount"><?= h(nombre((int) $f['salaire_net'])) ?></td>
                    <td data-label="État"><?= badge($libEtat, $ton, false) ?><?php if ($f['anomalie']): ?> <span class="badge-status badge-status--danger" title="<?= h($f['anomalie']) ?>"><i class="fa-solid fa-triangle-exclamation me-1" aria-hidden="true"></i><?= h($f['anomalie']) ?></span><?php endif; ?><?php if ($f['envoyee_le']): ?> <span class="badge-status badge-status--success" title="Envoyé le <?= h(dateHeure($f['envoyee_le'])) ?>"><i class="fa-solid fa-envelope-circle-check me-1" aria-hidden="true"></i>Envoyé</span><?php endif; ?></td>
                    <td data-label="PDF"><a class="data-table__ref" href="/public/telecharger_bulletin.php?id=<?= (int) $f['id'] ?>" aria-label="Télécharger le PDF de <?= h($f['prenom'] . ' ' . $f['nom']) ?>"><i class="fa-solid fa-file-pdf" aria-hidden="true"></i></a></td>
                  </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
          <p class="card-panel__note"><?= count($t['fiches']) ?> fiche<?= count($t['fiches']) > 1 ? 's' : '' ?> affichée<?= count($t['fiches']) > 1 ? 's' : '' ?>. Cliquez sur un nom pour ouvrir le bulletin.</p>
        </section>

        <section class="card-panel" aria-labelledby="titre-graph-masse">
          <div class="card-panel__head">
            <span class="icon-tile icon-tile--sm"><i class="fa-solid fa-chart-column" aria-hidden="true"></i></span>
            <h2 class="card-panel__title" id="titre-graph-masse">Du salaire brut au net à payer — <?= (int) $annee ?></h2>
          </div>
          <div id="graphiques-paie-erreur" class="alert alert-warning d-none" role="alert"></div>
          <div style="position:relative;height:320px">
            <canvas id="graph-masse" data-mois="<?= h($moisChoisi) ?>" role="img" aria-label="Salaire brut décomposé en net à payer et retenues salariales, mois par mois en <?= (int) $annee ?>"></canvas>
          </div>
          <p class="card-panel__note" id="resume-masse"></p>
        </section>

        <section class="card-panel" aria-labelledby="titre-graph-employeur">
          <div class="card-panel__head">
            <span class="icon-tile icon-tile--sm"><i class="fa-solid fa-building-columns" aria-hidden="true"></i></span>
            <h2 class="card-panel__title" id="titre-graph-employeur">Charges patronales — <?= (int) $annee ?></h2>
          </div>
          <div style="position:relative;height:240px">
            <canvas id="graph-employeur" role="img" aria-label="Charges patronales mois par mois en <?= (int) $annee ?>"></canvas>
          </div>
          <p class="card-panel__note" id="resume-employeur"></p>
        </section>

        <section class="card-panel" aria-labelledby="titre-graph-dept">
          <div class="card-panel__head">
            <span class="icon-tile icon-tile--sm"><i class="fa-solid fa-chart-bar" aria-hidden="true"></i></span>
            <h2 class="card-panel__title" id="titre-graph-dept">Net et retenues par département — <?= h(mb_strtolower($moisTexte)) ?></h2>
          </div>
          <div style="position:relative;height:<?= max(180, 60 + 44 * max(1, count($departements))) ?>px">
            <canvas id="graph-dept" role="img" aria-label="Net à payer et retenues par département pour <?= h(mb_strtolower($moisTexte)) ?>"></canvas>
          </div>
          <p class="card-panel__note" id="resume-dept"></p>
        </section>

<?php include __DIR__ . '/../layout/fin_page.php'; ?>
