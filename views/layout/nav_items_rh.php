<?php
require __DIR__ . '/nav_items.php';

$rhBase = '/views/rh/';

$rhItems = [
    'rh_tableau'    => ['label' => 'Tableau de bord',    'short' => 'Accueil',  'icon' => 'fa-solid fa-table-columns', 'url' => $rhBase . 'tableau_bord_rh.php'],
    'rh_employes'   => ['label' => 'Employés',           'short' => 'Employés', 'icon' => 'fa-solid fa-users',         'url' => $rhBase . 'employes_rh.php'],
    'rh_compte'     => ['label' => 'Création de compte', 'short' => 'Compte',   'icon' => 'fa-solid fa-user-plus',     'url' => $rhBase . 'compte_creation_rh.php'],
    'rh_paie'       => ['label' => 'Paie',               'short' => 'Paie',     'icon' => 'fa-solid fa-wallet',        'url' => $rhBase . 'paie_rh.php'],
    'rh_parametres' => ['label' => 'Paramètres',         'short' => 'Réglages', 'icon' => 'fa-solid fa-gear',          'url' => $rhBase . 'parametres_rh.php'],
    'rh_journal'    => ['label' => 'Journal',            'short' => 'Journal',  'icon' => 'fa-solid fa-clock-rotate-left', 'url' => $rhBase . 'journal_rh.php'],
];

/** Sous-menu Congés unique (pas de doublon Décisions / Demandes). */
$rhCongesItems = [
    'rh_demandes'         => ['label' => 'Demandes de congés',  'short' => 'Demandes', 'icon' => 'fa-solid fa-inbox',         'url' => $rhBase . 'conges_rh.php'],
    'rh_conges'           => ['label' => 'Demandes de congés',  'short' => 'Demandes', 'icon' => 'fa-solid fa-inbox',         'url' => $rhBase . 'conges_rh.php'],
    'rh_pilotage_conges'  => ['label' => 'Pilotage & stats',    'short' => 'Pilotage', 'icon' => 'fa-solid fa-chart-line',    'url' => $rhBase . 'pilotage_conges_rh.php'],
    'rh_types_conge'      => ['label' => 'Types de congés',     'short' => 'Types',    'icon' => 'fa-solid fa-tags',          'url' => $rhBase . 'types_conge_rh.php'],
    'rh_politiques_conge' => ['label' => 'Politiques',          'short' => 'Règles',   'icon' => 'fa-solid fa-sliders',       'url' => $rhBase . 'politiques_conge_rh.php'],
    'rh_soldes_annee'     => ['label' => 'Soldes & historique', 'short' => 'Soldes',   'icon' => 'fa-solid fa-calendar-plus', 'url' => $rhBase . 'soldes_annee_rh.php'],
    'rh_export_conges'    => ['label' => 'Export CSV',          'short' => 'Export',   'icon' => 'fa-solid fa-file-csv',      'url' => $rhBase . 'export_conges_rh.php'],
];

$rhBottom = ['rh_tableau', 'rh_demandes', 'rh_employes', 'rh_paie'];
