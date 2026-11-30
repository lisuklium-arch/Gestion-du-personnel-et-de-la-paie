(function () {
  'use strict';
  var form = document.getElementById('form-photo-profil'); if (!form) return;
  form.addEventListener('submit', function (event) {
    event.preventDefault(); form.classList.add('was-validated'); if (!form.checkValidity()) return;
    var bouton = form.querySelector('button[type="submit"]'); bouton.disabled = true;
    fetch('/api/photo_profil_remplacer.php', {method:'POST', headers:{Accept:'application/json','X-CSRF-Token':document.querySelector('meta[name="csrf"]').content}, body:new FormData(form)})
      .then(function (r) { return r.json().then(function (j) { return {ok:r.ok && j.ok, json:j}; }); })
      .then(function (r) { bouton.disabled=false; var zone=document.getElementById(r.ok ? 'photo-confirmation' : 'photo-erreur'); zone.textContent=r.json.message || 'Opération impossible.'; zone.classList.remove('d-none'); if (r.ok) { document.querySelectorAll('.avatar__image').forEach(function (image) { image.src = image.src.split('?')[0] + '?v=' + encodeURIComponent(r.json.version || Date.now()); }); form.reset(); var apercu = document.getElementById('photo-profil-apercu'); if (apercu) { apercu.removeAttribute('src'); apercu.classList.add('d-none'); } } })
      .catch(function () { bouton.disabled=false; var zone=document.getElementById('photo-erreur'); zone.textContent='Connexion impossible. Réessayez.'; zone.classList.remove('d-none'); });
  });
})();
