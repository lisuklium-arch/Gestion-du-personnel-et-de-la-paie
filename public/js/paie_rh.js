(function () {
  'use strict';

  var cMasse = document.getElementById('graph-masse');
  var cDept = document.getElementById('graph-dept');
  var cEmployeur = document.getElementById('graph-employeur');
  if (!cMasse || !cDept) { return; }

  var erreur = document.getElementById('graphiques-paie-erreur');
  function echec(texte) {
    if (erreur) { erreur.textContent = texte; erreur.classList.remove('d-none'); }
  }
  function couleur(nom, defaut) {
    var v = getComputedStyle(document.documentElement).getPropertyValue(nom).trim();
    return v || defaut;
  }
  function nombre(n) { return Number(n).toLocaleString('fr-FR'); }
  function somme(t) { return t.reduce(function (a, b) { return a + b; }, 0); }

  function dessiner(s) {
    var grille = couleur('--color-border', '#DCE1E7');
    var primaire = couleur('--color-primary', '#1F4E8C');
    var succes = couleur('--color-success', '#237447');
    var danger = couleur('--color-danger', '#B52E32');
    var alerte = couleur('--color-warning', '#A85C08');
    Chart.defaults.font.family = couleur('--font-family-base', 'system-ui, sans-serif');
    Chart.defaults.color = couleur('--color-text-muted', '#606B7A');

    function fcfa(v) { return nombre(v) + ' FCFA'; }
    function optionsEmpilees(horizontal) {
      var axeValeurs = { stacked: true, beginAtZero: true, grid: { color: grille }, ticks: { callback: function (v) { return nombre(v); } }, title: { display: true, text: 'FCFA' } };
      var axeCategories = { stacked: true, grid: { display: false } };
      return {
        indexAxis: horizontal ? 'y' : 'x',
        responsive: true,
        maintainAspectRatio: false,
        interaction: { mode: 'index', intersect: !!horizontal ? true : false },
        scales: horizontal ? { x: axeValeurs, y: axeCategories } : { x: axeCategories, y: axeValeurs },
        plugins: {
          legend: { position: 'bottom' },
          tooltip: {
            callbacks: {
              label: function (c) { return c.dataset.label + ' : ' + fcfa(horizontal ? c.parsed.x : c.parsed.y); },
              footer: function (items) {
                var t = items.reduce(function (a, i) { return a + (horizontal ? i.parsed.x : i.parsed.y); }, 0);
                return 'Salaire brut : ' + fcfa(t);
              }
            }
          }
        }
      };
    }

    // 1. Du brut au net : la hauteur totale d'une barre est le salaire brut.
    new Chart(cMasse, {
      type: 'bar',
      data: {
        labels: s.labels,
        datasets: [
          { label: 'Net à payer', data: s.net, backgroundColor: succes, borderRadius: 2 },
          { label: 'Retenues salariales', data: s.retenues, backgroundColor: alerte, borderRadius: 2 }
        ]
      },
      options: optionsEmpilees(false)
    });

    // 2. Charges patronales, à part : elles ne font pas partie du brut.
    if (cEmployeur) {
      new Chart(cEmployeur, {
        type: 'bar',
        data: { labels: s.labels, datasets: [{ label: 'Charges patronales', data: s.employeur, backgroundColor: primaire, borderRadius: 2 }] },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          scales: {
            x: { grid: { display: false } },
            y: { beginAtZero: true, grid: { color: grille }, ticks: { callback: function (v) { return nombre(v); } }, title: { display: true, text: 'FCFA' } }
          },
          plugins: { legend: { display: false }, tooltip: { callbacks: { label: function (c) { return 'Charges patronales : ' + fcfa(c.parsed.y); } } } }
        }
      });
    }

    // 3. Départements : même code couleur (net + retenues = brut).
    var retenuesDept = s.departements.brut.map(function (b, i) { return Math.max(0, b - s.departements.net[i]); });
    new Chart(cDept, {
      type: 'bar',
      data: {
        labels: s.departements.noms,
        datasets: [
          { label: 'Net à payer', data: s.departements.net, backgroundColor: succes, borderRadius: 2 },
          { label: 'Retenues salariales', data: retenuesDept, backgroundColor: alerte, borderRadius: 2 }
        ]
      },
      options: optionsEmpilees(true)
    });

    var r1 = document.getElementById('resume-masse');
    var r2 = document.getElementById('resume-dept');
    if (r1) {
      r1.textContent = 'Sur ' + s.annee + ' (mois générés) : brut ' + nombre(somme(s.brut)) + ' FCFA = net à payer ' + nombre(somme(s.net)) +
        ' FCFA + retenues salariales ' + nombre(somme(s.retenues)) + ' FCFA.';
    }
    var r3 = document.getElementById('resume-employeur');
    if (r3) {
      r3.textContent = 'Charges patronales sur ' + s.annee + ' : ' + nombre(somme(s.employeur)) + ' FCFA (en plus du salaire brut).';
    }
    if (r2) {
      r2.textContent = s.departements.noms.length
        ? 'Répartition de ' + s.mois_libelle.toLowerCase() + ' : ' + nombre(somme(s.departements.net)) + ' FCFA de net sur ' + nombre(somme(s.departements.effectifs)) + ' fiche(s).'
        : 'Aucune fiche générée pour ' + s.mois_libelle.toLowerCase() + '.';
    }
  }

  function charger() {
    var mois = cMasse.getAttribute('data-mois');
    fetch('/api/paie_statistiques.php?mois=' + encodeURIComponent(mois), { headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.json().then(function (j) { return { ok: r.ok && j.ok !== false, json: j }; }); })
      .then(function (res) {
        if (!res.ok) { echec(res.json.message || 'Statistiques indisponibles.'); return; }
        dessiner(res.json);
      })
      .catch(function () { echec('Impossible de charger les statistiques.'); });
  }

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
