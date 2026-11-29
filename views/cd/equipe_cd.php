<?php
require_once __DIR__ . '/../../config/init.php';
exigerRole(['chef']);
require_once __DIR__ . '/aides_cd.php';
require_once __DIR__ . '/../../services/FabriqueChef.php';

$service = FabriqueChef::equipe($pdo, $cfg);
$chef = $service->chef((int) $_SESSION['utilisateur_id']);
if ($chef === null) {
    http_response_code(403);
    exit('Aucun département ne vous est attribué comme chef.');
}

$aujourdhui = new DateTimeImmutable('today');
$donnees = $service->tableau($chef, $aujourdhui);
$kpi = $donnees['kpi'];
$feries = $service->calendrierNavigateur($aujourdhui)['feries'];
$dateParDefaut = $service->dernierJourOuvrable($aujourdhui);

$pageTitle = 'Mon équipe';
$active = 'equipe';
$sousTitre = h($chef['prenom'] . ' ' . $chef['nom']) . ' • ' . h($chef['departement']) . ' • ' . h(dateLongueFr(new DateTime($aujourdhui->format('Y-m-d'))));
$scripts = ['forms.js', 'cd.js'];

include __DIR__ . '/../layout/debut_cd.php';
?>

        <section class="app-kpis app-kpis--3" aria-label="Indicateurs de l’équipe">
          <article class="card-panel kpi-card">
            <div class="kpi-card__head">
              <span class="icon-tile icon-tile--sm"><i class="fa-solid fa-users" aria-hidden="true"></i></span>
              <p class="kpi-card__label">Effectif actif</p>
            </div>
            <p class="kpi-card__value kpi-card__value--neutral"><?= (int) $kpi['actifs'] ?></p>
            <p class="kpi-card__meta">Chef inclus</p>
          </article>
          <article class="card-panel kpi-card">
            <div class="kpi-card__head">
              <span class="icon-tile icon-tile--sm"><i class="fa-regular fa-circle-check" aria-hidden="true"></i></span>
              <p class="kpi-card__label">Présents aujourd’hui</p>
            </div>
            <p class="kpi-card__value kpi-card__value--neutral" id="kpi-presents"><?= (int) $kpi['presents'] ?></p>
            <p class="kpi-card__meta"><?= h($kpi['presents_note']) ?></p>
          </article>
          <article class="card-panel kpi-card">
            <div class="kpi-card__head">
              <span class="icon-tile icon-tile--sm icon-tile--warning"><i class="fa-regular fa-sun" aria-hidden="true"></i></span>
              <p class="kpi-card__label">En congé aujourd’hui</p>
            </div>
            <p class="kpi-card__value kpi-card__value--neutral"><?= (int) $kpi['en_conge'] ?></p>
            <p class="kpi-card__meta"><?= h($kpi['en_conge_detail']) ?></p>
          </article>
        </section>

        <section class="card-panel">
          <div class="card-panel__head">
            <span class="icon-tile icon-tile--sm"><i class="fa-solid fa-user-group" aria-hidden="true"></i></span>
            <h2 class="card-panel__title">Membres de <?= h($chef['departement']) ?></h2>
          </div>

          <div id="equipe-feedback" class="alert alert-success d-none" role="status" aria-live="polite"></div>

          <div class="table-toolbar">
            <label for="equipe-recherche" class="form-label">Rechercher un membre</label>
            <div class="input-icon">
              <i class="fa-solid fa-magnifying-glass input-icon__left" aria-hidden="true"></i>
              <input type="search" id="equipe-recherche" class="form-control" placeholder="Nom ou matricule"
                     autocomplete="off" data-table-filter="#table-equipe" data-empty-message="#equipe-vide">
            </div>
          </div>

          <div class="table-scroll" tabindex="0" role="region" aria-label="Membres du département">
            <table class="data-table" id="table-equipe">
              <caption class="visually-hidden">Membres du département <?= h($chef['departement']) ?></caption>
              <thead>
                <tr>
                  <th scope="col">Personne</th>
                  <th scope="col">Poste</th>
                  <th scope="col">Statut dossier</th>
                  <th scope="col">Statut du jour</th>
                  <th scope="col" class="col-actions">Actions</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($donnees['membres'] as $m):
                  $nom = $m['prenom'] . ' ' . $m['nom'];
                  $peutAgir = !$m['est_chef'] && $m['statut'] === 'actif'; ?>
                <tr<?= $m['est_chef'] ? ' class="is-chef"' : '' ?> data-emp="<?= (int) $m['id'] ?>" data-search="<?= h(mb_strtolower($nom . ' ' . $m['matricule'])) ?>">
                  <td data-label="Personne"><?php personne($nom, $m['matricule'], $m['est_chef']); ?></td>
                  <td data-label="Poste"><?= h($m['poste']) ?></td>
                  <td data-label="Statut dossier"><span class="badge-status badge-status--<?= $m['statut'] === 'actif' ? 'success' : 'warning' ?> badge-status--dot"><?= $m['statut'] === 'actif' ? 'Actif' : 'Suspendu' ?></span></td>
                  <td data-label="Statut du jour"><span class="badge-status badge-status--<?= h($m['jour_ton']) ?> js-statut"><?= h($m['jour_libelle']) ?></span></td>
                  <td data-label="Actions" class="col-actions">
                    <?php if (!$peutAgir): ?>
                      <span class="data-table__muted" aria-hidden="true">—</span><span class="visually-hidden">Aucune action sur cette ligne</span>
                    <?php else: ?>
                    <div class="dropdown">
                      <button type="button" class="icon-btn" data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}'
                              aria-expanded="false" aria-label="Actions pour <?= h($nom) ?>">
                        <i class="fa-solid fa-ellipsis-vertical" aria-hidden="true"></i>
                      </button>
                      <ul class="dropdown-menu dropdown-menu-end row-menu">
                        <li>
                          <button type="button" class="dropdown-item js-absence"
                                  data-bs-toggle="modal" data-bs-target="#modal-absence"
                                  data-id="<?= (int) $m['id'] ?>" data-nom="<?= h($nom) ?>">
                            <i class="fa-solid fa-user-slash" aria-hidden="true"></i>Marquer une absence
                          </button>
                        </li>
                        <li>
                          <a class="dropdown-item" href="heures_sup_ajout_cd.php?emp=<?= (int) $m['id'] ?>">
                            <i class="fa-regular fa-clock" aria-hidden="true"></i>Ajouter des heures sup.
                          </a>
                        </li>
                      </ul>
                    </div>
                    <?php endif; ?>
                  </td>
                </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <p id="equipe-vide" class="card-panel__note" hidden>Aucun membre ne correspond à cette recherche.</p>
          <p class="card-panel__note"><?= count($donnees['membres']) ?> membre<?= count($donnees['membres']) > 1 ? 's' : '' ?> affiché<?= count($donnees['membres']) > 1 ? 's' : '' ?>. Chaque membre est présent par défaut ; le statut passe à « Absent(e) » ou « En congé » selon les absences marquées et les congés approuvés.
            <?php if (!$donnees['ouvrable']): ?>Aujourd’hui n’est pas un jour ouvré : le statut affiché est celui du <?= h(date('d/m/Y', strtotime($donnees['jour_reference']))) ?>, dernier jour ouvré.<?php endif; ?></p>
        </section>

        <section class="card-panel">
          <div class="card-panel__head">
            <span class="icon-tile icon-tile--sm icon-tile--warning"><i class="fa-regular fa-calendar" aria-hidden="true"></i></span>
            <h2 class="card-panel__title">Absences et demandes</h2>
          </div>
          <?php if ($donnees['lignes'] === []): ?>
            <p class="mb-0">Aucune absence ni demande de congé depuis le mois dernier.</p>
          <?php else: ?>
          <div class="table-scroll" tabindex="0" role="region" aria-label="Absences et demandes de congé">
            <table class="data-table">
              <caption class="visually-hidden">Absences et demandes de congé de l’équipe</caption>
              <thead>
                <tr>
                  <th scope="col">Personne</th>
                  <th scope="col">Période</th>
                  <th scope="col">Type</th>
                  <th scope="col">État</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($donnees['lignes'] as $l): ?>
                <tr>
                  <td data-label="Personne"><?php personne($l['nom']); ?></td>
                  <td data-label="Période"><?= h($l['periode']) ?></td>
                  <td data-label="Type"><?= h($l['type']) ?></td>
                  <td data-label="État"><span class="badge-status badge-status--<?= h($l['ton']) ?> badge-status--dot"><?= h($l['etat']) ?></span></td>
                </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <?php endif; ?>
          <div class="note-info note-info--warning mt-3" role="note">
            <i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i>
            <span>Le chef émet un avis ; la décision finale appartient aux RH.</span>
          </div>
        </section>

        <div class="app-actions">
          <a href="calendrier_equipe_cd.php" class="btn btn-primary text-decoration-none">
            <i class="fa-regular fa-calendar-days me-2" aria-hidden="true"></i>Consulter le calendrier
          </a>
        </div>

        <div class="note-info" role="note">
          <i class="fa-solid fa-circle-info" aria-hidden="true"></i>
          <span>Votre espace personnel reste accessible dans la navigation. Vous pouvez valider les heures supplémentaires de votre équipe uniquement.</span>
        </div>

        <div class="modal fade" id="modal-absence" tabindex="-1" aria-labelledby="modal-absence-titre" aria-hidden="true"
             data-feries="<?= h(json_encode($feries)) ?>">
          <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
              <div class="modal-header">
                <h2 class="modal-title h5" id="modal-absence-titre">Marquer une absence</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
              </div>
              <form id="form-absence" class="needs-validation" novalidate data-api="/api/absence_marquer.php"
                    data-confirmation="absence-confirmation" data-erreur="absence-erreur" data-message-serveur>
                <div class="modal-body">
                  <p class="mb-3">Employé : <strong id="absence-employe-nom"></strong></p>
                  <input type="hidden" name="employe_id" id="absence-employe-id" value="">

                  <div id="absence-confirmation" class="alert alert-success d-none" role="status" aria-live="polite">
                    <i class="fa-solid fa-circle-check me-1" aria-hidden="true"></i><span data-confirmation-label>Absence enregistrée.</span>
                  </div>
                  <div id="absence-erreur" class="alert alert-danger d-none" role="alert"></div>

                  <div class="mb-3">
                    <label for="absence-date" class="form-label">Date de l’absence</label>
                    <input type="date" id="absence-date" name="date_absence" class="form-control"
                           value="<?= h($dateParDefaut) ?>" max="<?= h($aujourdhui->format('Y-m-d')) ?>" required
                           data-message-defaut="Indiquez une date (aujourd’hui ou passée).">
                    <div class="invalid-feedback">Indiquez une date (aujourd’hui ou passée).</div>
                    <div class="form-text">Jour ouvrable uniquement, aujourd’hui ou dans le passé.</div>
                  </div>
                  <div class="mb-3">
                    <label for="absence-motif" class="form-label">Motif</label>
                    <select id="absence-motif" name="motif" class="form-select" required>
                      <option value="" selected disabled>Choisir un motif</option>
                      <?php foreach (EquipeChefService::MOTIFS_ABSENCE as $code => $libelle): ?>
                        <option value="<?= h($code) ?>"><?= h($libelle) ?></option>
                      <?php endforeach; ?>
                    </select>
                    <div class="invalid-feedback">Choisissez un motif.</div>
                  </div>
                  <div class="mb-0">
                    <label for="absence-commentaire" class="form-label">Commentaire <span class="field-tag">Optionnel</span></label>
                    <textarea id="absence-commentaire" name="commentaire" class="form-control" rows="2" maxlength="200"></textarea>
                  </div>
                </div>
                <div class="modal-footer">
                  <button type="submit" class="btn btn-primary"><i class="fa-solid fa-check me-2" aria-hidden="true"></i>Enregistrer l’absence</button>
                  <button type="button" class="btn btn-neutral" data-bs-dismiss="modal">Annuler</button>
                </div>
              </form>
            </div>
          </div>
        </div>

<?php include __DIR__ . '/../layout/fin_cd.php'; ?>
