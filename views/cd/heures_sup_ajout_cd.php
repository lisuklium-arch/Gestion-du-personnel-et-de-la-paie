<?php
require_once __DIR__ . '/../../config/init.php';
exigerRole(['chef']);
require_once __DIR__ . '/aides_cd.php';
require_once __DIR__ . '/../../services/FabriqueChef.php';

$equipeSvc = FabriqueChef::equipe($pdo, $cfg);
$hsSvc = FabriqueChef::heuresSup($pdo, $cfg);
$chef = $equipeSvc->chef((int) $_SESSION['utilisateur_id']);
if ($chef === null) {
    http_response_code(403);
    exit('Aucun département ne vous est attribué comme chef.');
}

$aujourdhui = new DateTimeImmutable('today');
$cfgHs = $hsSvc->config();
$membres = $hsSvc->membresDeclarables($chef);
$feries = $equipeSvc->calendrierNavigateur($aujourdhui)['feries'];
$dateParDefaut = $equipeSvc->dernierJourOuvrable($aujourdhui);

// Heure de fin proposée : 2 h après le début, sans dépasser la limite.
$finDefaut = HeuresSupService::formaterMinutes(min($cfgHs['debut_min'] + 120, $cfgHs['fin_max_min']));
$finMin = HeuresSupService::formaterMinutes($cfgHs['debut_min'] + HeuresSupService::PAS_MINUTES);

$choisi = isset($_GET['emp']) && is_string($_GET['emp']) ? (int) $_GET['emp'] : 0;
if (!in_array($choisi, array_map(fn ($m) => (int) $m['id'], $membres), true)) {
    $choisi = 0;
}

$pageTitle = 'Ajouter des heures supplémentaires';
$active = 'heures';
$sousTitre = '<a class="breadcrumb-link" href="heures_sup_cd.php">Heures supplémentaires</a> / Nouvelle déclaration';
$scripts = ['forms.js', 'cd.js'];

include __DIR__ . '/../layout/debut_cd.php';
?>

        <section class="card-panel card-panel--cd-form">
          <div class="card-panel__head">
            <span class="icon-tile icon-tile--sm"><i class="fa-regular fa-clock" aria-hidden="true"></i></span>
            <h2 class="card-panel__title">Déclarer des heures pour un membre de l’équipe</h2>
          </div>

          <div id="hs-confirmation" class="alert alert-success d-none" role="status" aria-live="polite">
            <i class="fa-solid fa-circle-check me-1" aria-hidden="true"></i><span data-confirmation-label>Heures supplémentaires enregistrées.</span>
          </div>
          <div id="hs-erreur" class="alert alert-danger d-none" role="alert"></div>

          <?php if ($membres === []): ?>
            <p class="mb-0">Aucun membre actif dans votre équipe : il n’y a personne pour qui déclarer des heures.</p>
          <?php else: ?>
          <form id="form-hs" class="needs-validation" novalidate data-api="/api/heure_sup_declarer.php"
                data-confirmation="hs-confirmation" data-erreur="hs-erreur" data-message-serveur
                data-feries="<?= h(json_encode($feries)) ?>">
            <div class="mb-3">
              <label for="hs-employe" class="form-label">Employé</label>
              <select id="hs-employe" name="employe_id" class="form-select" required>
                <option value="" disabled<?= $choisi === 0 ? ' selected' : '' ?>>Choisir un employé</option>
                <?php foreach ($membres as $m): ?>
                  <option value="<?= (int) $m['id'] ?>"<?= (int) $m['id'] === $choisi ? ' selected' : '' ?>><?= h($m['prenom'] . ' ' . $m['nom']) ?> — <?= h($m['poste']) ?> (<?= h($m['matricule']) ?>)</option>
                <?php endforeach; ?>
              </select>
              <div class="invalid-feedback">Choisissez l’employé concerné.</div>
            </div>

            <div class="mb-3">
              <label for="hs-date" class="form-label">Date</label>
              <input type="date" id="hs-date" name="date" class="form-control" max="<?= h($aujourdhui->format('Y-m-d')) ?>"
                     value="<?= h($dateParDefaut) ?>" required data-message-defaut="Indiquez une date (aujourd’hui ou passée).">
              <div class="invalid-feedback">Indiquez une date (aujourd’hui ou passée).</div>
              <div class="form-text">Jour ouvrable uniquement (ni week-end, ni jour férié).</div>
            </div>

            <div class="mb-3">
              <label for="hs-fin" class="form-label">Heure de fin</label>
              <input type="time" id="hs-fin" name="heure_fin" class="form-control" value="<?= h($finDefaut) ?>"
                     min="<?= h($finMin) ?>" max="<?= h($cfgHs['fin_max']) ?>" step="<?= HeuresSupService::PAS_MINUTES * 60 ?>" required
                     data-debut="<?= h($cfgHs['debut']) ?>" data-max="<?= h($cfgHs['fin_max']) ?>">
              <div class="invalid-feedback">Indiquez l’heure de fin.</div>
              <div class="form-text">Les heures supplémentaires commencent à <?= h($cfgHs['debut']) ?> et ne peuvent pas dépasser <?= h($cfgHs['fin_max']) ?>.</div>
            </div>

            <div class="mb-3">
              <p class="form-label mb-2" id="hs-duree-label">Durée calculée</p>
              <div class="duration-box" aria-live="polite" aria-labelledby="hs-duree-label">
                <span><i class="fa-regular fa-hourglass-half me-2" aria-hidden="true"></i>Total</span>
                <span class="duration-box__value" id="hs-duree">—</span>
              </div>
            </div>

            <div class="mb-4">
              <label for="hs-motif" class="form-label">Motif</label>
              <textarea id="hs-motif" name="motif" class="form-control" rows="3" minlength="5" maxlength="255" required
                        placeholder="Ex. : clôture comptable, rapprochement bancaire…"></textarea>
              <div class="invalid-feedback">Indiquez le motif des heures supplémentaires (5 caractères minimum).</div>
            </div>

            <div class="app-form-actions">
              <button type="submit" class="btn btn-primary"><i class="fa-solid fa-check me-2" aria-hidden="true"></i>Enregistrer les heures</button>
              <a href="heures_sup_cd.php" class="btn btn-neutral text-decoration-none">Annuler</a>
            </div>
          </form>
          <?php endif; ?>
        </section>

<?php include __DIR__ . '/../layout/fin_cd.php'; ?>
