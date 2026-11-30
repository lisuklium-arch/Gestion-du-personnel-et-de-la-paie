(function () {
  'use strict';
  var form = document.getElementById('form-employe-sortie');
  if (!form) { return; }
  form.addEventListener('submit', function (event) {
    event.preventDefault();
    if (!form.checkValidity()) { form.classList.add('was-validated'); return; }
    var bouton = form.querySelector('button[type="submit"]');
    var retour = document.getElementById('employe-sortie-retour');
    bouton.disabled = true;
    fetch('/api/employe_sortie.php', { method: 'POST', headers: { Accept: 'application/json' }, body: new FormData(form) })
      .then(function (r) { return r.json().then(function (j) { return { ok: r.ok && j.ok, json: j }; }); })
      .then(function (r) {
        retour.textContent = r.json.message || 'Traitement impossible.';
        retour.className = 'alert ' + (r.ok ? 'alert-success' : 'alert-danger');
        if (!r.ok) { bouton.disabled = false; return; }
        var cible = document.getElementById('employe-date-sortie');
        if (cible) { cible.textContent = new Date(r.json.date_sortie + 'T00:00:00').toLocaleDateString('fr-FR'); }
        form.remove();
      }).catch(function () { bouton.disabled = false; retour.textContent = 'Connexion impossible. Réessayez.'; retour.className = 'alert alert-danger'; });
  });
})();
