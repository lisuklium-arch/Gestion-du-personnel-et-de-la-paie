(function () {
  'use strict';

  // ---------- Utilitaires ----------

  function csrf() {
    var meta = document.querySelector('meta[name="csrf"]');
    return meta ? meta.content : '';
  }

  function poster(url, donnees) {
    return fetch(url, {
      method: 'POST',
      headers: { 'X-CSRF-Token': csrf(), 'Accept': 'application/json' },
      body: new URLSearchParams(donnees)
    }).then(function (reponse) {
      return reponse.json().catch(function () { return {}; }).then(function (json) {
        if (!reponse.ok && !json.message) {
          json.message = reponse.status === 403 ? 'Session expirée ou accès refusé. Rechargez la page.' : 'Une erreur est survenue.';
        }
        json.ok = reponse.ok && json.ok !== false;
        return json;
      });
    }).catch(function () {
      return { ok: false, message: 'Connexion impossible. Réessayez.' };
    });
  }

  function lireFeries(element) {
    try { return JSON.parse(element.getAttribute('data-feries') || '[]'); } catch (e) { return []; }
  }

  // Jour ouvrable : ni samedi, ni dimanche, ni jour férié (le serveur revérifie toujours).
  function estOuvrable(texte, feries) {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(texte)) { return false; }
    var d = new Date(texte + 'T00:00:00');
    if (isNaN(d.getTime())) { return false; }
    var jour = d.getDay();
    return jour !== 0 && jour !== 6 && feries.indexOf(texte) === -1;
  }

  function controlerDate(input, feries) {
    var retour = input.parentNode.querySelector('.invalid-feedback');
    var message = '';
    if (input.value && !estOuvrable(input.value, feries)) {
      message = 'Choisissez un jour ouvrable (ni week-end, ni jour férié).';
    }
    input.setCustomValidity(message);
    if (retour) { retour.textContent = message || input.getAttribute('data-message-defaut') || 'Indiquez une date valide.'; }
  }

  function minutes(v) {
    var p = v.split(':');
    return Number(p[0]) * 60 + Number(p[1]);
  }

  function reactiver(form) {
    form.querySelectorAll('input, select, textarea, button').forEach(function (el) { el.disabled = false; });
  }

  // ---------- Filtre de tableau ----------

  document.querySelectorAll('[data-table-filter]').forEach(function (input) {
    var table = document.querySelector(input.getAttribute('data-table-filter'));
    var vide = document.querySelector(input.getAttribute('data-empty-message') || '');
    if (!table) { return; }

    input.addEventListener('input', function () {
      var terme = input.value.trim().toLowerCase();
      var visibles = 0;
      table.querySelectorAll('tbody tr').forEach(function (tr) {
        var ok = !terme || (tr.getAttribute('data-search') || '').indexOf(terme) !== -1;
        tr.hidden = !ok;
        if (ok) { visibles++; }
      });
      if (vide) { vide.hidden = visibles !== 0; }
    });
  });

  // ---------- Marquer une absence (boîte modale) ----------

  var modal = document.getElementById('modal-absence');
  if (modal) {
    var form = modal.querySelector('form');
    var conf = modal.querySelector('#absence-confirmation');
    var erreur = modal.querySelector('#absence-erreur');
    var champNom = modal.querySelector('#absence-employe-nom');
    var champId = modal.querySelector('#absence-employe-id');
    var champDate = modal.querySelector('#absence-date');
    var feriesAbsence = lireFeries(modal);

    modal.addEventListener('show.bs.modal', function (event) {
      var btn = event.relatedTarget;
      form.reset();
      reactiver(form);
      form.classList.remove('was-validated');
      if (btn) {
        champId.value = btn.getAttribute('data-id') || '';
        champNom.textContent = btn.getAttribute('data-nom') || '';
        form.setAttribute('data-confirmation-text', 'Absence de ' + (btn.getAttribute('data-nom') || '') + ' enregistrée.');
      }
      if (conf) { conf.classList.add('d-none'); }
      if (erreur) { erreur.classList.add('d-none'); }
      controlerDate(champDate, feriesAbsence);
    });

    champDate.addEventListener('input', function () { controlerDate(champDate, feriesAbsence); });

    form.addEventListener('form:valid', function () {
      window.setTimeout(function () {
        var instance = window.bootstrap && window.bootstrap.Modal.getInstance(modal);
        if (instance) { instance.hide(); }
        window.location.reload();
      }, 1100);
    });
  }

  // ---------- Valider des heures supplémentaires ----------

  document.querySelectorAll('.js-valider-hs').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var retour = document.getElementById('hs-feedback');
      var erreur = document.getElementById('hs-erreur');
      btn.disabled = true;
      if (erreur) { erreur.classList.add('d-none'); }

      poster('/api/heure_sup_valider.php', { id: btn.getAttribute('data-id') }).then(function (res) {
        if (!res.ok) {
          btn.disabled = false;
          if (erreur) {
            erreur.textContent = res.message;
            erreur.classList.remove('d-none');
            erreur.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
          }
          return;
        }
        if (retour) {
          retour.textContent = res.message;
          retour.classList.remove('d-none');
        }
        window.setTimeout(function () { window.location.reload(); }, 1000);
      });
    });
  });

  // ---------- Déclarer des heures supplémentaires ----------
  // Les heures commencent à l'heure de fin de journée (data-debut) : seule l'heure de fin est saisie.

  var formHs = document.getElementById('form-hs');
  if (formHs) {
    var date = document.getElementById('hs-date');
    var fin = document.getElementById('hs-fin');
    var duree = document.getElementById('hs-duree');
    var boite = duree ? duree.closest('.duration-box') : null;
    var feriesHs = lireFeries(formHs);
    var debutHs = fin.getAttribute('data-debut');
    var finMax = fin.getAttribute('data-max');

    var majDuree = function () {
      var retour = fin.parentNode.querySelector('.invalid-feedback');
      var message = '';
      var valide = false;
      if (!fin.value) {
        duree.textContent = '—';
        fin.setCustomValidity('');
        return;
      }
      var d = minutes(fin.value) - minutes(debutHs);
      if (minutes(fin.value) > minutes(finMax)) {
        message = 'Les heures supplémentaires ne peuvent pas dépasser ' + finMax + '.';
      } else if (d <= 0) {
        message = 'L’heure de fin doit être après ' + debutHs + '.';
      } else {
        valide = true;
      }
      fin.setCustomValidity(message);
      fin.classList.toggle('is-invalid', !valide);
      if (boite) { boite.classList.toggle('is-invalid', !valide); }
      if (retour) { retour.textContent = message || 'Indiquez l’heure de fin.'; }
      if (!valide) { duree.textContent = '—'; return; }
      var h = Math.floor(d / 60);
      var m = d % 60;
      duree.textContent = h + ' h' + (m ? ' ' + (m < 10 ? '0' : '') + m : '');
    };

    date.addEventListener('input', function () { controlerDate(date, feriesHs); });
    fin.addEventListener('input', majDuree);
    controlerDate(date, feriesHs);
    majDuree();

    formHs.addEventListener('form:valid', function () {
      window.setTimeout(function () { window.location.href = 'heures_sup_cd.php'; }, 1500);
    });
  }

  // ---------- Graphique : évolution des heures supplémentaires ----------

  var canvasHs = document.getElementById('graph-hs');
  if (canvasHs) {
    var erreurGraph = document.getElementById('graph-hs-erreur');
    var echecGraph = function (texte) {
      if (erreurGraph) { erreurGraph.textContent = texte; erreurGraph.classList.remove('d-none'); }
    };
    var couleur = function (nom, defaut) {
      var v = getComputedStyle(document.documentElement).getPropertyValue(nom).trim();
      return v || defaut;
    };
    var formatHeures = function (n) {
      var min = Math.round(Number(n) * 60);
      return Math.floor(min / 60) + ' h' + (min % 60 ? ' ' + (min % 60 < 10 ? '0' : '') + (min % 60) : '');
    };

    var dessinerHs = function (stats) {
      Chart.defaults.font.family = couleur('--font-family-base', 'system-ui, sans-serif');
      Chart.defaults.color = couleur('--color-text-muted', '#606B7A');
      new Chart(canvasHs, {
        type: 'bar',
        data: {
          labels: stats.mois,
          datasets: [
            { label: 'Intégrées à la paie', data: stats.heures.integree, backgroundColor: couleur('--color-success', '#237447'), stack: 'h' },
            { label: 'Validées', data: stats.heures.validee_chef, backgroundColor: couleur('--color-primary', '#157347'), stack: 'h' },
            { label: 'À valider', data: stats.heures.saisie, backgroundColor: couleur('--color-warning', '#A85C08'), stack: 'h' }
          ]
        },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          interaction: { mode: 'index', intersect: false },
          scales: {
            x: { stacked: true, grid: { display: false } },
            y: { stacked: true, beginAtZero: true, grid: { color: couleur('--color-border', '#DCE1E7') }, title: { display: true, text: 'Heures' } }
          },
          plugins: {
            legend: { position: 'bottom' },
            tooltip: { callbacks: { label: function (c) { return c.dataset.label + ' : ' + formatHeures(c.parsed.y); } } }
          }
        }
      });
      var resume = document.getElementById('resume-hs');
      if (resume) {
        var somme = function (t) { return t.reduce(function (a, b) { return a + b; }, 0); };
        resume.textContent = formatHeures(somme(stats.total)) + ' d’heures supplémentaires en ' + stats.annee + ' : ' +
          formatHeures(somme(stats.heures.integree)) + ' intégrées, ' + formatHeures(somme(stats.heures.validee_chef)) +
          ' validées, ' + formatHeures(somme(stats.heures.saisie)) + ' à valider.';
      }
    };

    var chargerHs = function () {
      fetch('/api/heure_sup_statistiques.php?annee=' + new Date().getFullYear(), { headers: { 'Accept': 'application/json' } })
        .then(function (r) { return r.json().then(function (j) { return { ok: r.ok && j.ok !== false, json: j }; }); })
        .then(function (res) {
          if (!res.ok) { echecGraph(res.json.message || 'Statistiques indisponibles.'); return; }
          dessinerHs(res.json);
        })
        .catch(function () { echecGraph('Impossible de charger les statistiques.'); });
    };

    // Chart.js est servi en local (public/js/vendor/chart.umd.min.js) ; repli sur le CDN s'il est absent.
    if (window.Chart) {
      chargerHs();
    } else {
      var balise = document.createElement('script');
      balise.src = 'https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js';
      balise.onload = chargerHs;
      balise.onerror = function () { echecGraph('Chart.js est introuvable : placez chart.umd.min.js dans public/js/vendor/.'); };
      document.head.appendChild(balise);
    }
  }

  document.querySelectorAll('[data-autosubmit]').forEach(function (sel) {
    sel.addEventListener('change', function () { sel.form.submit(); });
  });
})();
