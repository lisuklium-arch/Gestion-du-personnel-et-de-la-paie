<?php
/** Formulaire de décision RH sur une avance. Variables : $dossier, $moisDispo, $moisSouhaite. */
?>
<section class="card-panel">
  <div class="card-panel__head">
    <span class="icon-tile icon-tile--sm"><i class="fa-solid fa-gavel" aria-hidden="true"></i></span>
    <h2 class="card-panel__title">Décision RH</h2>
  </div>

  <div id="decision-confirmation" class="alert alert-success d-none" role="status" aria-live="polite">
    <i class="fa-solid fa-circle-check me-1" aria-hidden="true"></i><span data-confirmation-label></span>
  </div>
  <div id="decision-erreur" class="alert alert-danger d-none" role="alert"></div>

  <form class="needs-validation" novalidate data-avance-decision data-message-serveur
        data-api="/api/avance_decider.php" data-confirmation="decision-confirmation" data-erreur="decision-erreur">
    <input type="hidden" name="id" value="<?= (int) $dossier['id'] ?>">
    <input type="hidden" name="decision" value="">

    <div class="mb-3">
      <label for="decision-retenue" class="form-label">Mois de retenue <span class="field-tag">Si accord</span></label>
      <select id="decision-retenue" name="mois_retenue" class="form-select">
        <?php foreach ($moisDispo as $m): ?>
          <option value="<?= h($m['valeur']) ?>"<?= $m['valeur'] === $moisSouhaite ? ' selected' : '' ?>><?= h($m['libelle']) ?><?= $m['valeur'] === $moisSouhaite ? ' (souhaité)' : '' ?></option>
        <?php endforeach; ?>
      </select>
      <div class="invalid-feedback">Choisissez un mois de retenue.</div>
    </div>
    <div class="mb-3">
      <label for="decision-commentaire" class="form-label">Commentaire de décision <span class="field-tag">Optionnel</span></label>
      <textarea id="decision-commentaire" name="commentaire" class="form-control" rows="3" maxlength="255"></textarea>
    </div>
    <div class="mb-3">
      <label for="decision-motif" class="form-label">Motif de refus <span class="field-tag">Obligatoire en cas de refus</span></label>
      <textarea id="decision-motif" name="motif_refus" class="form-control" rows="3" minlength="5" maxlength="255" placeholder="Renseigner un motif si la demande est refusée."></textarea>
      <div class="invalid-feedback">Indiquez le motif du refus (5 caractères minimum).</div>
    </div>
    <div class="app-form-actions">
      <button type="submit" class="btn btn-primary" data-decision="accorder"><i class="fa-solid fa-check me-2" aria-hidden="true"></i>Valider</button>
      <button type="submit" class="btn btn-danger-outline" data-decision="refuser"><i class="fa-solid fa-xmark me-2" aria-hidden="true"></i>Refuser</button>
    </div>
  </form>

  <div class="note-info mt-3" role="note">
    <i class="fa-solid fa-circle-info" aria-hidden="true"></i>
    <span>L’employé reçoit la décision. Le journal conserve l’auteur, la date, l’action et la demande concernée.</span>
  </div>
</section>
