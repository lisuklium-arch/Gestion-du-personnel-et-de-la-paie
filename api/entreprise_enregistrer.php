<?php

require __DIR__ . '/../config/init.php';
require_once __DIR__ . '/../config/api.php';
require_once __DIR__ . '/../models/Entreprise.php';
require_once __DIR__ . '/../services/EntrepriseService.php';

exigerRole(['dg'], true);
exigerPost();

$service = new EntrepriseService(new Entreprise($pdo), new JournalService(new JournalAction($pdo)));
$resultat = $service->enregistrer(auteurCourant()['id'], $_POST);

reponseJson($resultat['ok'] ? 200 : 422, $resultat);
