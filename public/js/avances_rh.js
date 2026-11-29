(function () {
  'use strict';

  // ---- Formulaire de décision ----
  var form = document.querySelector('[data-avance-decision]');
  if (form) {
    var decision = form.querySelector('[name="decision"]');
    var mois = form.querySelector('[name="mois_retenue"]');
    var motif = form.querySelector('[name="motif_refus"]');

    form.querySelectorAll('[data-decision]').forEach(function (bouton) {
      bouton.addEventListener('click', function () {
        decision.value = bouton.getAttribute('data-decision');
        var refus = decision.value === 'refuser';
        motif.required = refus;
        mois.required = !refus;
      });
    });

    form.addEventListener('form:valid', function () {
      setTimeout(function () { window.location.href = window.location.pathname + '?type=avances'; }, 1500);
    });
  }

  // ---- Graphiques ----
  var cDemandes = document.getElementById('graph-demandes');
  var cAcceptees = document.getElementById('graph-acceptees');
  if (!cDemandes || !cAcceptees) { return; }

  var erreur = document.getElementById('graphiques-erreur');
  function echec(texte) {
    if (erreur) { erreur.textContent = texte; erreur.classList.remove('d-none'); }
  }

  function couleur(nom, defaut) {
    var v = getComputedStyle(document.documentElement).getPropertyValue(nom).trim();
    return v || defaut;
  }

  function nombre(n) { return Number(n).toLocaleString('fr-FR'); }

  function somme(tab) { return tab.reduce(function (a, b) { return a + b; }, 0); }

  function dessiner(stats) {
    var texte = couleur('--color-text-muted', '#606B7A');
    var grille = couleur('--color-border', '#DCE1E7');
    var succes = couleur('--color-success', '#237447');
    var danger = couleur('--color-danger', '#B52E32');
    var alerte = couleur('--color-warning', '#A85C08');
    var neutre = couleur('--color-border-strong', '#C3CBD4');

    Chart.defaults.font.family = couleur('--font-family-base', 'system-ui, sans-serif');
    Chart.defaults.color = texte;

    new Chart(cDemandes, {
      type: 'bar',
      data: {
        labels: stats.mois,
        datasets: [
          { label: 'Accordées', data: stats.demandes.accordee, backgroundColor: succes, stack: 'e' },
          { label: 'Refusées', data: stats.demandes.refusee, backgroundColor: danger, stack: 'e' },
          { label: 'En attente', data: stats.demandes.en_attente, backgroundColor: alerte, stack: 'e' },
          { label: 'Annulées', data: stats.demandes.annulee, backgroundColor: neutre, stack: 'e' }
        ]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        interaction: { mode: 'index', intersect: false },
        scales: {
          x: { stacked: true, grid: { display: false } },
          y: { stacked: true, beginAtZero: true, ticks: { precision: 0 }, grid: { color: grille }, title: { display: true, text: 'Demandes déposées' } }
        },
        plugins: { legend: { position: 'bottom' } }
      }
    });

    new Chart(cAcceptees, {
      type: 'bar',
      data: {
        labels: stats.mois,
        datasets: [
          { type: 'bar', label: 'Montant accordé (FCFA)', data: stats.acceptees.montant, backgroundColor: succes, yAxisID: 'y', order: 2 },
          { type: 'line', label: 'Nombre d’avances', data: stats.acceptees.nombre, borderColor: alerte, backgroundColor: alerte, pointRadius: 4, tension: 0.25, yAxisID: 'y1', order: 1 }
        ]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        interaction: { mode: 'index', intersect: false },
        scales: {
          x: { grid: { display: false } },
          y: { beginAtZero: true, position: 'left', grid: { color: grille }, ticks: { callback: function (v) { return nombre(v); } }, title: { display: true, text: 'FCFA' } },
          y1: { beginAtZero: true, position: 'right', grid: { drawOnChartArea: false }, ticks: { precision: 0 }, title: { display: true, text: 'Avances' } }
        },
        plugins: {
          legend: { position: 'bottom' },
          tooltip: { callbacks: { label: function (c) { return c.dataset.label + ' : ' + nombre(c.parsed.y); } } }
        }
      }
    });

    var resume1 = document.getElementById('resume-demandes');
    var resume2 = document.getElementById('resume-acceptees');
    if (resume1) {
      resume1.textContent = nombre(somme(stats.demandes.total)) + ' demande(s) déposée(s) en ' + stats.annee + ' : ' +
        nombre(somme(stats.demandes.accordee)) + ' accordée(s), ' + nombre(somme(stats.demandes.refusee)) + ' refusée(s), ' +
        nombre(somme(stats.demandes.en_attente)) + ' en attente.';
    }
    if (resume2) {
      resume2.textContent = nombre(somme(stats.acceptees.nombre)) + ' avance(s) accordée(s) en ' + stats.annee +
        ' pour un total de ' + nombre(somme(stats.acceptees.montant)) + ' FCFA (mois de la décision).';
    }
  }

  function charger() {
    fetch('/api/avance_statistiques.php?annee=' + new Date().getFullYear(), { headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.json().then(function (j) { return { ok: r.ok && j.ok !== false, json: j }; }); })
      .then(function (res) {
        if (!res.ok) { echec(res.json.message || 'Statistiques indisponibles.'); return; }
        dessiner(res.json);
      })
      .catch(function () { echec('Impossible de charger les statistiques.'); });
  }

  // Chart.js est servi en local (public/js/vendor/chart.umd.min.js) ; repli sur le CDN s'il est absent.
  if (window.Chart) {
    charger();
  } else {
    var s = document.createElement('script');
    s.src = 'https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js';
    s.onload = charger;
    s.onerror = function () { echec('Chart.js est introuvable : placez chart.umd.min.js dans public/js/vendor/.'); };
    document.head.appendChild(s);
  }
})();
