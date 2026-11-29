<?php
/**
 * Onglet « Avances » de « Demandes à traiter » : données lues en base.
 * Variables attendues : $avRh (AvanceRhService), $file (demandes en attente), $refAvance (int, 0 = aucune),
 * $anneeCourante.
 */
$fmt = static fn (int $n): string => AvanceService::formaterMontant($n);
$compteurs = $avRh->compteurs($anneeCourante);
$refAv = static fn (int $id): string => 'AV-' . str_pad((string) $id, 4, '0', STR_PAD_LEFT);
$moisFr = static fn (int $a, int $m): string => AvanceService::MOIS_FR[$m] . ' ' . $a;

$dossier = null;
$avis = null;
if ($refAvance > 0) {
    $dossier = $avRh->dossier($refAvance);
    if ($dossier === null) {
        $avis = 'Cette demande est introuvable.';
    } elseif ($dossier['statut'] !== 'en_attente') {
        $avis = $refAv($refAvance) . ' a déjà été traitée ou annulée : elle n’attend plus de décision.';
        $dossier = null;
    }
}
$cartes = [
    ['Demandes en attente', 'en_attente', 'fa-regular fa-clock', 'icon-tile--warning', 'warning', 'À traiter par la RH'],
    ['Demandes validées', 'accordee', 'fa-solid fa-circle-check', '', 'success', 'Accordées en ' . $anneeCourante],
    ['Demandes rejetées', 'refusee', 'fa-solid fa-circle-xmark', 'icon-tile--danger', 'danger', 'Refusées en ' . $anneeCourante],
];
?>
        <section class="app-kpis app-kpis--3" aria-label="Synthèse des demandes d’avance">
          <?php foreach ($cartes as [$libelle, $cle, $icone, $tuile, $ton, $note]): ?>
          <article class="card-panel kpi-card">
            <div class="kpi-card__head">
              <span class="icon-tile icon-tile--sm <?= h($tuile) ?>"><i class="<?= h($icone) ?>" aria-hidden="true"></i></span>
              <p class="kpi-card__label"><?= h($libelle) ?></p>
            </div>
            <p class="kpi-card__value kpi-card__value--<?= h($ton) ?>"><?= (int) $compteurs[$cle]['n'] ?></p>
            <p class="kpi-card__meta"><?= h($note) ?> • <?= h($fmt($compteurs[$cle]['total'])) ?></p>
          </article>
          <?php endforeach; ?>
        </section>

        <section class="card-panel">
          <div class="card-panel__head">
            <span class="icon-tile icon-tile--sm icon-tile--warning"><i class="fa-regular fa-clock" aria-hidden="true"></i></span>
            <h2 class="card-panel__title">File d’attente</h2>
          </div>

          <?php if ($file === []): ?>
            <p class="mb-0">Aucune demande d’avance en attente.</p>
          <?php else: ?>
            <div class="table-scroll" tabindex="0" role="region" aria-label="File d’attente des avances">
              <table class="data-table">
                <caption class="visually-hidden">Demandes d’avance en attente de décision RH</caption>
                <thead>
                  <tr>
                    <th scope="col">Référence</th>
                    <th scope="col">Demandeur</th>
                    <th scope="col">Objet</th>
                    <th scope="col">Déposée le</th>
                    <th scope="col">État</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($file as $l): $id = (int) $l['id']; $choisie = $id === $refAvance; ?>
                  <tr<?= $choisie ? ' class="is-selected"' : '' ?>>
                    <td data-label="Référence"><a class="data-table__ref" href="?type=avances&amp;ref=<?= $id ?>#dossier"<?= $choisie ? ' aria-current="true"' : '' ?>><?= h($refAv($id)) ?></a><?= $choisie ? ' • Sélectionnée' : '' ?></td>
                    <td data-label="Demandeur"><?= h($l['prenom'] . ' ' . $l['nom']) ?></td>
                    <td data-label="Objet"><?= h($fmt((int) $l['montant']) . ' • ' . $moisFr((int) $l['annee_retenue'], (int) $l['mois_retenue'])) ?></td>
                    <td data-label="Déposée le"><?= h(date('d/m/Y', strtotime($l['date_demande']))) ?></td>
                    <td data-label="État"><?= badge('En attente RH', 'warning') ?></td>
                  </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
            <?php if ($dossier === null): ?>
              <p class="card-panel__note">Cliquez sur une référence pour afficher le dossier et prendre une décision.</p>
            <?php endif; ?>
          <?php endif; ?>
        </section>

<?php if ($avis !== null): ?>
        <div class="note-info" role="note" id="dossier"><i class="fa-solid fa-circle-info" aria-hidden="true"></i><span><?= h($avis) ?></span></div>
<?php endif; ?>

<?php if ($dossier !== null):
    $employeTexte = $dossier['prenom'] . ' ' . $dossier['nom'] . ' • ' . $dossier['matricule'] . ' • ' . $dossier['poste'] . ' • ' . $dossier['departement'];
    $base = $dossier['salaire_base'] !== null ? (int) $dossier['salaire_base'] : null;
    $der = $dossier['derniere'];
    $moisDispo = $avRh->moisDisponibles((int) $dossier['employe_id']);
    $moisSouhaite = sprintf('%04d-%02d', $dossier['annee_retenue'], $dossier['mois_retenue']);
?>
        <div class="app-split" id="dossier">
          <section class="card-panel">
            <div class="card-panel__head card-panel__head--between">
              <h2 class="card-panel__title">Demande sélectionnée</h2>
              <?= badge('En attente RH', 'warning') ?>
            </div>

            <dl class="detail-list">
              <div><dt>Demande</dt><dd><?= h($refAv((int) $dossier['id'])) ?> • déposée le <?= h(dateHeure($dossier['date_demande'])) ?></dd></div>
              <div><dt>Employé</dt><dd><?= h($employeTexte) ?></dd></div>
              <div><dt>Montant demandé</dt><dd><?= h($fmt((int) $dossier['montant'])) ?><?= $base ? ' (' . h(round($dossier['montant'] / $base * 100)) . ' % du salaire de base)' : '' ?></dd></div>
              <div><dt>Salaire de base</dt><dd><?= $base !== null ? h($fmt($base)) : 'Aucun contrat en cours' ?></dd></div>
              <div><dt>Retenue souhaitée</dt><dd><?= h($moisFr((int) $dossier['annee_retenue'], (int) $dossier['mois_retenue'])) ?></dd></div>
              <div><dt>Motif</dt><dd><?= h($dossier['motif'] ?? '—') ?></dd></div>
              <div><dt>Dernière avance</dt><dd><?= $der ? h($fmt((int) $der['montant']) . ' • retenue ' . $moisFr((int) $der['annee_retenue'], (int) $der['mois_retenue'])) : 'Aucune avance accordée précédemment' ?></dd></div>
              <div>
                <dt>Justificatifs</dt>
                <dd>
                  <?php if ($dossier['justificatifs'] === []): ?>
                    Aucun justificatif joint.
                  <?php else: foreach ($dossier['justificatifs'] as $j): ?>
                    <a class="d-block" href="/public/telecharger_avance_justificatif.php?id=<?= (int) $j['id'] ?>" target="_blank" rel="noopener"><i class="fa-regular fa-file me-1" aria-hidden="true"></i><?= h($j['nom_original']) ?></a>
                  <?php endforeach; endif; ?>
                </dd>
              </div>
            </dl>

            <div class="note-info mt-3" role="note">
              <i class="fa-solid fa-circle-info" aria-hidden="true"></i>
              <span>Valider accorde l’avance ; elle est retenue lors du calcul de la paie du mois choisi. Aucun paiement en ligne n’est effectué dans cette application.</span>
            </div>
          </section>

          <?php include __DIR__ . '/../gestion/decision_avance.php'; ?>
        </div>
<?php endif; ?>

        <section class="card-panel" aria-labelledby="titre-graph-demandes">
          <div class="card-panel__head">
            <span class="icon-tile icon-tile--sm"><i class="fa-solid fa-chart-column" aria-hidden="true"></i></span>
            <h2 class="card-panel__title" id="titre-graph-demandes">Évolution des demandes d’avance en <?= (int) $anneeCourante ?></h2>
          </div>
          <div id="graphiques-erreur" class="alert alert-warning d-none" role="alert"></div>
          <div style="position:relative;height:300px">
            <canvas id="graph-demandes" role="img" aria-label="Demandes d’avance déposées par mois en <?= (int) $anneeCourante ?>, selon leur état"></canvas>
          </div>
          <p class="card-panel__note" id="resume-demandes"></p>
        </section>

        <section class="card-panel" aria-labelledby="titre-graph-acceptees">
          <div class="card-panel__head">
            <span class="icon-tile icon-tile--sm"><i class="fa-solid fa-chart-line" aria-hidden="true"></i></span>
            <h2 class="card-panel__title" id="titre-graph-acceptees">Avances acceptées en <?= (int) $anneeCourante ?></h2>
          </div>
          <div style="position:relative;height:300px">
            <canvas id="graph-acceptees" role="img" aria-label="Montant et nombre d’avances acceptées par mois en <?= (int) $anneeCourante ?>"></canvas>
          </div>
          <p class="card-panel__note" id="resume-acceptees"></p>
        </section>
