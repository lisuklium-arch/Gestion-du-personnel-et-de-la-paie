<?php
/**
 * Bulletin de paie (HTML imprimable). Attend : $b (PaieService::bulletin), $entreprise (array|null).
 * La colonne de gauche reprend les jours du mois : travaillés, absences, congés.
 */
$f = $b['fiche'];
$jourSem = ['', 'Lun', 'Mar', 'Mer', 'Jeu', 'Ven', 'Sam', 'Dim'];
$dernierJour = (int) (new DateTime(sprintf('%04d-%02d-01', $f['annee'], $f['mois'])))->format('t');
$du = sprintf('01/%02d/%04d', $f['mois'], $f['annee']);
$au = sprintf('%02d/%02d/%04d', $dernierJour, $f['mois'], $f['annee']);
$e = $entreprise ?? [];
$qte = static function (array $l): string {
    if ($l['base_calcul'] === null) { return ''; }
    $v = (float) $l['base_calcul'];
    if (str_starts_with($l['libelle'], 'Heures')) { return rtrim(rtrim(number_format($v, 2, ',', ' '), '0'), ',') . ' h'; }
    if (str_starts_with($l['libelle'], 'Retenue pour absence')) { return rtrim(rtrim(number_format($v, 2, ',', ' '), '0'), ',') . ' j'; }
    return number_format($v, 0, ',', "\u{00A0}");
};
$taux = static fn (array $l): string => $l['taux'] === null ? '' : rtrim(rtrim(number_format((float) $l['taux'], 2, ',', ''), '0'), ',') . ($l['libelle'] === 'Heures supplémentaires' ? ' %' : ' %');
$cumuls = $b['cumuls'];
$soldeRestant = (float) $b['solde']['acquis'] - (float) $b['solde']['pris'];
$fmtJ = static fn ($v): string => rtrim(rtrim(number_format((float) $v, 1, ',', ''), '0'), ',') ?: '0';
?>
<article class="bulletin" aria-label="Bulletin de paie de <?= h($f['prenom'] . ' ' . $f['nom']) ?> — <?= h($b['periode']) ?>">
  <?php if ($f['statut'] === 'brouillon' || $f['statut'] === 'verifiee'): ?>
  <p class="bulletin__brouillon no-print">Document provisoire — <?= $f['statut'] === 'brouillon' ? 'brouillon non vérifié' : 'vérifié, en attente de validation' ?></p>
  <?php endif; ?>

  <div class="bulletin__tete">
    <div class="bulletin__societe">
      <?php if (!empty($e['nom'])): ?>
      <p class="bulletin__societe-nom"><?= h($e['nom']) ?></p>
      <?php if (!empty($e['raison_sociale']) && $e['raison_sociale'] !== $e['nom']): ?><p><?= h($e['raison_sociale']) ?></p><?php endif; ?>
      <p><?= h($e['adresse'] ?? '') ?></p>
      <p><?= h(trim(($e['code_postal'] ?? '') . ' ' . ($e['ville'] ?? ''))) ?></p>
      <?php if (!empty($e['siret'])): ?><p>Siret : <?= h($e['siret']) ?></p><?php endif; ?>
      <?php else: ?>
      <p class="bulletin__societe-nom">Entreprise non renseignée</p>
      <p class="no-print">Le DG peut la définir dans Paramètres.</p>
      <?php endif; ?>
    </div>
    <div class="bulletin__titre">
      <strong>BULLETIN DE PAIE</strong>
      Du <?= h($du) ?> au <?= h($au) ?>
      <div><?= h($b['reference']) ?></div>
    </div>
  </div>

  <dl class="bulletin__salarie">
    <div><dt>Salarié</dt><dd><?= h(mb_strtoupper($f['nom']) . ' ' . $f['prenom']) ?></dd></div>
    <div><dt>Matricule</dt><dd><?= h($f['matricule']) ?></dd></div>
    <div><dt>Date d’entrée</dt><dd><?= h((new DateTime($f['date_embauche']))->format('d/m/Y')) ?></dd></div>
    <div><dt>Emploi</dt><dd><?= h($f['poste']) ?></dd></div>
    <div><dt>Département</dt><dd><?= h($f['departement']) ?></dd></div>
    <div><dt>Contrat</dt><dd><?= h($f['contrat_type']) ?> • <?= h(rtrim(rtrim(number_format((float) $f['heures_mensuelles'], 2, ',', ''), '0'), ',')) ?> h/mois</dd></div>
  </dl>

  <div class="bulletin__corps">
    <aside class="bulletin__jours" aria-label="Jours travaillés et absences">
      <h3>Jours du mois</h3>
      <table>
        <caption class="visually-hidden">Détail jour par jour</caption>
        <tbody>
        <?php for ($j = 1; $j <= $dernierJour; $j++):
            $code = $b['jours'][$j] ?? ($b['jours'][(string) $j] ?? 'N');
            $sem = $jourSem[(int) (new DateTime(sprintf('%04d-%02d-%02d', $f['annee'], $f['mois'], $j)))->format('N')]; ?>
          <tr class="jour--<?= h($code) ?>"><td><?= sprintf('%02d', $j) ?> <?= h($sem) ?></td><td title="<?= h(PaieService::CODES_JOUR[$code] ?? '') ?>"><?= $code === 'W' || $code === 'N' ? '' : h($code) ?></td></tr>
        <?php endfor; ?>
        </tbody>
      </table>
      <div class="bulletin__jours-resume">
        <div><span>Jours ouvrables</span><strong><?= h($fmtJ($f['jours_ouvrables'])) ?></strong></div>
        <div><span>Travaillés</span><strong><?= h($fmtJ($f['jours_travailles'])) ?></strong></div>
        <div><span>Absences</span><strong><?= h($fmtJ($f['jours_absence'])) ?></strong></div>
        <div><span>Abs. justifiées</span><strong><?= h($fmtJ($f['jours_absence_justifiee'])) ?></strong></div>
        <div><span>Congés</span><strong><?= h($fmtJ($f['jours_conge'])) ?></strong></div>
      </div>
      <div class="bulletin__legende">T travaillé • A absence • J justifiée • C congé • grisé : week-end, férié ou hors contrat</div>
    </aside>

    <div class="bulletin__table-wrap">
      <table class="bulletin__table">
        <caption class="visually-hidden">Éléments du bulletin</caption>
        <thead>
          <tr><th scope="col">Libellé</th><th scope="col">Base</th><th scope="col">Taux</th><th scope="col">À retenir</th><th scope="col">À payer</th><th scope="col">Employeur</th></tr>
        </thead>
        <tbody>
          <tr><td>Salaire de base</td><td><?= h($fmtJ($f['jours_ouvrables'])) ?> j</td><td></td><td></td><td><?= h(nombre((int) $f['salaire_base'])) ?></td><td></td></tr>
          <?php foreach ($b['gains'] as $l): ?>
          <tr><td><?= h($l['libelle']) ?></td><td><?= h($qte($l)) ?></td><td><?= h($taux($l)) ?></td><td></td><td><?= h(nombre((int) $l['montant'])) ?></td><td></td></tr>
          <?php endforeach; ?>
          <tr class="bulletin__total"><td>Salaire brut</td><td></td><td></td><td></td><td><?= h(nombre((int) $f['salaire_brut'])) ?></td><td></td></tr>
          <?php foreach ($b['retenues'] as $l): ?>
          <tr><td><?= h($l['libelle']) ?><?= $l['justification'] ? ' <small>(' . h($l['justification']) . ')</small>' : '' ?></td><td><?= h($qte($l)) ?></td><td><?= h($taux($l)) ?></td><td><?= h(nombre((int) $l['montant'])) ?></td><td></td><td><?= $l['montant_employeur'] !== null ? h(nombre((int) $l['montant_employeur'])) : '' ?></td></tr>
          <?php endforeach; ?>
          <tr class="bulletin__vide"><td colspan="6"></td></tr>
          <tr class="bulletin__total"><td>Total</td><td></td><td></td><td><?= h(nombre((int) $f['total_retenues'])) ?></td><td><?= h(nombre((int) $f['salaire_brut'])) ?></td><td><?= h(nombre((int) $f['cotisations_employeur'])) ?></td></tr>
        </tbody>
      </table>

      <div class="bulletin__bas">
        <div class="bulletin__bloc">
          <h3>Cumuls de l’année <?= (int) $f['annee'] ?></h3>
          <div><span>Salaire brut</span><strong><?= h(nombre((int) ($cumuls['brut'] ?? 0))) ?></strong></div>
          <div><span>Heures supplémentaires</span><strong><?= h(nombre((int) ($cumuls['hs'] ?? 0))) ?></strong></div>
          <div><span>Retenues</span><strong><?= h(nombre((int) ($cumuls['retenues'] ?? 0))) ?></strong></div>
          <div><span>Net payé</span><strong><?= h(nombre((int) ($cumuls['net'] ?? 0))) ?></strong></div>
        </div>
        <div class="bulletin__bloc">
          <h3>Congés payés</h3>
          <div><span>Acquis <?= (int) $f['annee'] ?></span><strong><?= h($fmtJ($b['solde']['acquis'])) ?> j</strong></div>
          <div><span>Pris</span><strong><?= h($fmtJ($b['solde']['pris'])) ?> j</strong></div>
          <div><span>Solde</span><strong><?= h($fmtJ($soldeRestant)) ?> j</strong></div>
          <div><span>Absences cumulées</span><strong><?= h($fmtJ($cumuls['absences'] ?? 0)) ?> j</strong></div>
        </div>
      </div>

      <div class="bulletin__net"><span>NET À PAYER</span><span><?= h(nombre((int) $f['salaire_net'])) ?> FCFA</span></div>
    </div>
  </div>

  <p class="bulletin__pied">Montants en FCFA. <?php if ($f['statut'] === 'validee' || $f['statut'] === 'archivee'): ?>Bulletin validé<?= $f['date_validation'] ? ' le ' . h((new DateTime($f['date_validation']))->format('d/m/Y')) : '' ?>. <?php endif; ?>À conserver sans limitation de durée.</p>
</article>
