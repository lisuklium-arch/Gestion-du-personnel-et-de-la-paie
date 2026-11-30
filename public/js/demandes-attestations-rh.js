(function () {
  'use strict';
  document.querySelectorAll('[data-traiter-demande-attestation]').forEach(function (form) {
    form.addEventListener('submit', function (event) {
      event.preventDefault();
      var bouton = event.submitter;
      if (!bouton) { return; }
      var donnees = new FormData(form);
      donnees.set('decision', bouton.value);
      form.querySelectorAll('button').forEach(function (b) { b.disabled = true; });
      fetch('/api/demande_attestation_traiter.php', { method: 'POST', headers: { Accept: 'application/json' }, body: donnees })
        .then(function (r) { return r.json().then(function (j) { return { ok: r.ok && j.ok, json: j }; }); })
        .then(function (r) {
          var retour = document.getElementById('demande-attestation-retour');
          retour.textContent = r.json.message || 'Traitement impossible.';
          retour.className = 'alert ' + (r.ok ? 'alert-success' : 'alert-danger');
          if (!r.ok) {
            form.querySelectorAll('button').forEach(function (b) { b.disabled = false; });
            return;
          }
          form.closest('[data-demande-attestation]').remove();
          var compteur = document.querySelector('[data-demandes-attestations-compteur]');
          if (compteur) { compteur.textContent = String(Math.max(0, parseInt(compteur.textContent, 10) - 1)); }
          var liste = document.getElementById('demandes-attestations-liste');
          if (liste && !liste.querySelector('[data-demande-attestation]')) {
            var message = document.createElement('p');
            message.id = 'demandes-attestations-vide';
            message.className = 'mb-0';
            message.textContent = 'Aucune demande de document en attente.';
            liste.closest('.table-scroll').replaceWith(message);
          }
        }).catch(function () {
          form.querySelectorAll('button').forEach(function (b) { b.disabled = false; });
        });
    });
  });
})();
