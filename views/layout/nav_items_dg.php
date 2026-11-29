<?php

$active = $active ?? '';
$logoutUrl = $logoutUrl ?? '/public/logout.php';

$dgBase = '/views/dg/';

$dgItems = [
    'dg_tableau'    => ['label' => 'Tableau de bord global', 'short' => 'Accueil',  'icon' => 'fa-solid fa-table-columns',     'url' => $dgBase . 'tableau_bord_dg.php'],
    'dg_employes'   => ['label' => 'Employés',               'short' => 'Employés', 'icon' => 'fa-solid fa-users',             'url' => $dgBase . 'employes_dg.php'],
    'dg_compte'     => ['label' => 'Création de compte',     'short' => 'Compte',   'icon' => 'fa-solid fa-user-plus',         'url' => $dgBase . 'compte_creation_dg.php'],
    'dg_comptes_rh' => ['label' => 'Comptes RH',             'short' => 'Comptes',  'icon' => 'fa-solid fa-user-shield',       'url' => $dgBase . 'comptes_rh_dg.php'],
    'dg_conges_rh'  => ['label' => 'Congés des RH',          'short' => 'Congés',   'icon' => 'fa-regular fa-calendar',        'url' => $dgBase . 'conges_rh_dg.php'],
    'dg_parametres' => ['label' => 'Paramètres',             'short' => 'Paramètres', 'icon' => 'fa-solid fa-gear',          'url' => $dgBase . 'parametres_dg.php'],
    'dg_journal'    => ['label' => 'Journal',                'short' => 'Journal',  'icon' => 'fa-solid fa-clock-rotate-left', 'url' => $dgBase . 'journal_dg.php'],
];

$dgBottom = ['dg_tableau', 'dg_employes', 'dg_comptes_rh', 'dg_conges_rh'];

// Pastilles : éléments qui attendent une décision du DG (calculés depuis la base ; absentes à zéro).
if (isset($pdo) && $pdo instanceof PDO) {
    try {
        require_once __DIR__ . '/../../models/CompteursDg.php';
        $dgCompteurs = new CompteursDg($pdo);
        foreach (['dg_comptes_rh' => $dgCompteurs->comptesRhEnAttente(), 'dg_conges_rh' => $dgCompteurs->congesRhEnAttente()] as $cle => $nombreEnAttente) {
            if ($nombreEnAttente > 0) {
                $dgItems[$cle]['badge'] = $nombreEnAttente;
            }
        }
    } catch (Throwable $e) {
        error_log('Pastilles DG : ' . $e->getMessage());
    }
}
