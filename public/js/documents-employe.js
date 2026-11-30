(function () {
  'use strict';
  var form = document.getElementById('form-attestation');
  if (!form) { return; }
  var type = document.getElementById('type-attestation');
  var banqueGroupe = document.getElementById('banque-attestation-groupe');
  var banque = document.getElementById('banque-attestation');
  var confirmation = document.getElementById('attestation-confirmation');
  var erreur = document.getElementById('attestation-erreur');
  var compteur = document.getElementById('demandes-documents-compteur');
  var liste = document.getElementById('demandes-documents-liste');

  function typeSelectionne() { return type && type.value; }
  function mettreAJourBanque() {
    var requis = typeSelectionne() === 'domiciliation_salaire';
    banqueGroupe.classList.toggle('d-none', !requis);
    banque.required = requis;
    if (!requis) { banque.value = ''; banque.setCustomValidity(''); }
  }
  function ajouterDemande(resultat) {
    var vide = document.getElementById('demandes-documents-vide');
    if (vide) { vide.remove(); }
    var option = type.options[type.selectedIndex];
    var ligne = document.createElement('tr');
    var reference = document.createElement('span');
    reference.className = 'data-table__ref';
    reference.textContent = 'AT-' + String(resultat.id).padStart(4, '0');
    var tdReference = document.createElement('td'); tdReference.setAttribute('data-label', 'Référence'); tdReference.appendChild(reference);
    var tdType = document.createElement('td'); tdType.setAttribute('data-label', 'Type');
    var libelle = document.createElement('span'); libelle.className = 'data-table__muted'; libelle.textContent = option ? option.textContent : resultat.libelle; tdType.appendChild(libelle);
    var tdDate = document.createElement('td'); tdDate.setAttribute('data-label', 'Date'); tdDate.textContent = new Date().toLocaleDateString('fr-FR');
    var tdEtat = document.createElement('td'); tdEtat.setAttribute('data-label', 'État');
    var etat = document.createElement('span'); etat.className = 'badge-status badge-status--warning'; etat.textContent = 'En attente RH'; tdEtat.appendChild(etat);
    ligne.append(tdReference, tdType, tdDate, tdEtat);
    liste.prepend(ligne);
  }

  if (type) { type.addEventListener('change', mettreAJourBanque); mettreAJourBanque(); }
  form.addEventListener('submit', function (event) {
    event.preventDefault();
    form.classList.add('was-validated');
    if (!form.checkValidity()) { return; }
    var bouton = form.querySelector('button[type="submit"]');
    bouton.disabled = true;
    confirmation.classList.add('d-none'); erreur.classList.add('d-none');
    fetch('/api/demande_attestation_creer.php', { method: 'POST', headers: { Accept: 'application/json' }, body: new FormData(form) })
      .then(function (reponse) { return reponse.json().then(function (json) { return { ok: reponse.ok && json.ok, json: json }; }); })
      .then(function (resultat) {
        if (!resultat.ok) {
          bouton.disabled = false;
          erreur.textContent = resultat.json.message || 'La demande n’a pas pu être envoyée.';
          erreur.classList.remove('d-none');
          return;
        }
        ajouterDemande(resultat.json);
        compteur.textContent = String(parseInt(compteur.textContent, 10) + 1);
        confirmation.textContent = resultat.json.message || 'Demande envoyée à la RH.';
        confirmation.classList.remove('d-none');
        var optionDemandee = type.querySelector('option[value="' + resultat.json.type + '"]');
        if (optionDemandee) { optionDemandee.remove(); }
        form.reset(); form.classList.remove('was-validated');
        if (type.options.length) { type.selectedIndex = 0; }
        mettreAJourBanque();
        if (parseInt(compteur.textContent, 10) >= parseInt(compteur.getAttribute('data-max'), 10)) { bouton.disabled = true; }
      }).catch(function () {
        bouton.disabled = false;
        erreur.textContent = 'Connexion impossible. Réessayez.';
        erreur.classList.remove('d-none');
      });
  });
})();
