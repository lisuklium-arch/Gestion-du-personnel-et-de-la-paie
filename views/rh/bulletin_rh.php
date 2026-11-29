<?php
require_once __DIR__ . '/../../config/init.php';
exigerRole(['rh']);
require_once __DIR__ . '/../gestion/aides_gestion.php';
require_once __DIR__ . '/../../models/Entreprise.php';
require_once __DIR__ . '/../../services/FabriquePaie.php';

$b = FabriquePaie::service($pdo, $cfg)->bulletin((int) ($_GET['id'] ?? 0));
if ($b === null) {
    http_response_code(404);
    exit('Bulletin introuvable.');
}
$f = $b['fiche'];
$entreprise = (new Entreprise($pdo))->obtenir();

$espace = 'rh';
$active = 'rh_paie';
$pageTitle = 'Bulletin de paie';
$titrePage = 'Bulletin de ' . $f['prenom'] . ' ' . $f['nom'];
$sousTitre = h($b['periode']) . ' • ' . h($b['reference']);
$scripts = ['forms.js', 'gestion.js', 'bulletin.js'];
$styles = ['bulletin.css'];
$etats = ['brouillon' => ['Brouillon', 'warning'], 'verifiee' => ['Vérifiée', 'neutral'], 'validee' => ['Validée', 'success'], 'archivee' => ['Archivée', 'neutral']];
[$libEtat, $ton] = $etats[$f['statut']] ?? [$f['statut'], 'neutral'];
$retour = 'paie_rh.php?mois=' . sprintf('%04d-%02d', $f['annee'], $f['mois']);

include __DIR__ . '/../layout/debut_page.php';
?>

        <section class="card-panel no-print">
          <div class="card-panel__head card-panel__head--between">
            <h2 class="card-panel__title">État de la fiche</h2>
            <?= badge($libEtat, $ton) ?>
          </div>
          <div id="bul-confirmation" class="alert alert-success d-none" role="status" aria-live="polite">
            <i class="fa-solid fa-circle-check me-1" aria-hidden="true"></i><span data-confirmation-label></span>
          </div>
          <div id="bul-erreur" class="alert alert-danger d-none" role="alert"></div>
          <div class="app-actions">
            <a class="btn btn-neutral text-decoration-none" href="<?= h($retour) ?>"><i class="fa-solid fa-arrow-left me-2" aria-hidden="true"></i>Retour à la paie</a>
            <?php if ($f['statut'] === 'brouillon'): ?>
            <form class="needs-validation" novalidate data-api="/api/paie_statut.php" data-confirmation="bul-confirmation" data-erreur="bul-erreur" data-message-serveur data-recharger>
              <input type="hidden" name="id" value="<?= (int) $f['id'] ?>"><input type="hidden" name="action" value="verifier">
              <button type="submit" class="btn btn-primary"><i class="fa-solid fa-list-check me-2" aria-hidden="true"></i>Marquer comme vérifiée</button>
            </form>
            <?php elseif ($f['statut'] === 'verifiee'): ?>
            <form class="needs-validation" novalidate data-api="/api/paie_statut.php" data-confirmation="bul-confirmation" data-erreur="bul-erreur" data-message-serveur data-recharger>
              <input type="hidden" name="id" value="<?= (int) $f['id'] ?>"><input type="hidden" name="action" value="valider">
              <button type="submit" class="btn btn-primary"><i class="fa-solid fa-check me-2" aria-hidden="true"></i>Valider et publier à l’employé</button>
            </form>
            <form class="needs-validation" novalidate data-api="/api/paie_statut.php" data-confirmation="bul-confirmation" data-erreur="bul-erreur" data-message-serveur data-recharger>
              <input type="hidden" name="id" value="<?= (int) $f['id'] ?>"><input type="hidden" name="action" value="rouvrir">
              <button type="submit" class="btn btn-neutral"><i class="fa-solid fa-rotate-left me-2" aria-hidden="true"></i>Remettre en brouillon</button>
            </form>
            <?php endif; ?>
            <a class="btn btn-neutral text-decoration-none" href="/public/telecharger_bulletin.php?id=<?= (int) $f['id'] ?>"><i class="fa-solid fa-file-pdf me-2" aria-hidden="true"></i>Télécharger le PDF</a>
            <?php if (in_array($f['statut'], ['validee', 'archivee'], true)): ?>
            <form class="needs-validation" novalidate data-api="/api/paie_envoyer.php" data-confirmation="bul-confirmation" data-erreur="bul-erreur" data-message-serveur data-recharger>
              <input type="hidden" name="id" value="<?= (int) $f['id'] ?>">
              <button type="submit" class="btn btn-neutral"><i class="fa-solid fa-paper-plane me-2" aria-hidden="true"></i><?= $f['envoyee_le'] ? 'Renvoyer par e-mail' : 'Envoyer par e-mail' ?></button>
            </form>
            <?php endif; ?>
            <button type="button" class="btn btn-neutral" data-imprimer><i class="fa-solid fa-print me-2" aria-hidden="true"></i>Imprimer</button>
          </div>
          <?php if ($f['statut'] === 'validee' || $f['statut'] === 'archivee'): ?>
          <p class="card-panel__note mb-0">Fiche verrouillée<?= $f['valideur_nom'] ? ' — validée par ' . h($f['valideur_prenom'] . ' ' . $f['valideur_nom']) : '' ?><?= $f['date_validation'] ? ' le ' . h(dateHeure($f['date_validation'])) : '' ?>.<?= $f['envoyee_le'] ? ' Envoyé par e-mail le ' . h(dateHeure($f['envoyee_le'])) . '.' : '' ?></p>
          <?php endif; ?>
        </section>

        <?php include __DIR__ . '/../gestion/bulletin_partiel.php'; ?>

<?php include __DIR__ . '/../layout/fin_page.php'; ?>
