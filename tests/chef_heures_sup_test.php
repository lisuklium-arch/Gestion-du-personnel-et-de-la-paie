<?php
// Tests de règles métier du chef (sans base de données) : php tests/chef_heures_sup_test.php
$R = dirname(__DIR__);
require "$R/services/EquipeChefService.php";
require "$R/services/HeuresSupService.php";
require "$R/services/ParametreSystemeService.php";

class FEq extends EquipeChef {
    public $membres = []; public $absents = []; public $conges = []; public $congeJour = []; public $absExiste = []; public $figee = false; public $crees = [];
    public function __construct() {}
    public function trouverChef(int $u): ?array { return ['id' => 1, 'departement_id' => 2, 'prenom' => 'JP', 'nom' => 'Mbarga', 'departement' => 'Finance']; }
    public function membres(int $d): array { return $this->membres; }
    public function trouverMembre(int $e, int $d): ?array { foreach ($this->membres as $m) { if ((int) $m['id'] === $e) { return $m + ['utilisateur_id' => 50 + $e]; } } return null; }
    public function absentsDuJour(int $d, string $date): array { return $this->absents; }
    public function congesDuJour(int $d, string $date): array { return $this->conges; }
    public function absencesDepuis(int $d, string $s): array { return [['id' => 1, 'date_absence' => '2026-11-15', 'motif' => 'Maladie', 'justifiee' => 1, 'nom' => 'Mballa', 'prenom' => 'Alain']]; }
    public function congesDepuis(int $d, string $s): array { return [['id' => 1, 'date_debut' => '2026-11-25', 'date_fin' => '2027-01-17', 'statut' => 'approuvee', 'libelle' => 'Congé de maternité', 'nom' => 'Ngo', 'prenom' => 'Marie']]; }
    public function absenceExiste(int $e, string $d): bool { return in_array("$e|$d", $this->absExiste, true); }
    public function enConge(int $e, string $d): bool { return in_array("$e|$d", $this->congeJour, true); }
    public function ficheFigee(int $e, string $d): bool { return $this->figee; }
    public function creerAbsence(int $e, string $d, string $m, int $u): int { $this->crees[] = [$e, $d, $m, $u]; return 9; }
    public function joursFeries(int $a, int $b): array { return ['2026-12-25']; }
}
class FHs extends HeureSup {
    public $crees = []; public $jour = []; public $row; public $validees = []; public $contrat = ['salaire_base' => 300000, 'heures_mensuelles' => 173.33];
    public function __construct() { $this->row = ['id' => 4, 'employe_id' => 3, 'utilisateur_id' => 53, 'departement_id' => 2, 'statut' => 'saisie', 'nb_heures' => 2.0, 'date_realisation' => '2026-11-26', 'nom' => 'Mballa', 'prenom' => 'Alain']; }
    public function creer(int $e, string $d, float $n, string $m): int { $this->crees[] = [$e, $d, $n, $m]; return 4; }
    public function trouverDetail(int $id): ?array { return $id === 4 ? $this->row : null; }
    public function existeJour(int $e, string $d): bool { return in_array("$e|$d", $this->jour, true); }
    public function listerDepartement(int $d): array { return [
        ['id' => 1, 'nb_heures' => '2.00', 'statut' => 'saisie'], ['id' => 2, 'nb_heures' => '1.50', 'statut' => 'saisie'],
        ['id' => 3, 'nb_heures' => '3.00', 'statut' => 'validee_chef'], ['id' => 4, 'nb_heures' => '2.25', 'statut' => 'integree']]; }
    public function valider(int $id, int $u, float $t, int $m): bool { $this->validees[] = [$id, $u, $t, $m]; return true; }
    public function contratActif(int $e): ?array { return $this->contrat; }
    public function heuresParMois(int $d, int $a): array { return [11 => ['saisie' => 2.0, 'integree' => 1.5], 3 => ['validee_chef' => 3.25]]; }
}
class FPar extends ParametreSysteme { public $v = []; public function __construct() {} public function trouver(string $c): ?array { return isset($this->v[$c]) ? ['valeur' => $this->v[$c]] : null; } }
class FJou extends JournalService { public $l = []; public function __construct() {} public function enregistrer(int $u, string $a, string $e, ?int $i = null, ?array $x = null, ?array $y = null): void { $this->l[] = $a; } }
class FNot extends NotificationService { public $n = []; public function __construct() {} public function notifier(int $d, string $t, string $ti, string $m, ?string $l = null, bool $p = false): void { $this->n[] = [$d, $t]; } }

$ok = 0; $ko = 0;
function t($nom, $cond) { global $ok, $ko; if ($cond) { $ok++; echo "OK  $nom\n"; } else { $ko++; echo "KO  $nom\n"; } }

// Jour ouvrable simulé : lundi-vendredi sauf 25/12
$ouvrable = static function (string $d): bool { $w = (int) (new DateTimeImmutable($d))->format('N'); return $w < 6 && $d !== '2026-12-25'; };
$membres = [
    ['id' => 1, 'matricule' => 'EMP-0002', 'nom' => 'Mbarga', 'prenom' => 'JP', 'statut' => 'actif', 'date_embauche' => '2016-09-01', 'poste' => 'Chef'],
    ['id' => 3, 'matricule' => 'EMP-0003', 'nom' => 'Mballa', 'prenom' => 'Alain', 'statut' => 'actif', 'date_embauche' => '2021-01-15', 'poste' => 'Comptable'],
    ['id' => 4, 'matricule' => 'EMP-0004', 'nom' => 'Ngo', 'prenom' => 'Marie', 'statut' => 'actif', 'date_embauche' => '2022-03-01', 'poste' => 'Comptable'],
    ['id' => 5, 'matricule' => 'EMP-0005', 'nom' => 'Etoa', 'prenom' => 'David', 'statut' => 'suspendu', 'date_embauche' => '2020-06-01', 'poste' => 'Comptable'],
];
function mkEq(&$eq, &$j, &$n, $membres, $ouvrable) { $eq = new FEq; $eq->membres = $membres; $j = new FJou; $n = new FNot; return new EquipeChefService($eq, $j, $n, $ouvrable); }
function mkHs(&$hs, &$eq, &$p, &$j, &$n, $membres, $ouvrable) { $hs = new FHs; $eq = new FEq; $eq->membres = $membres; $p = new FPar; $j = new FJou; $n = new FNot; return new HeuresSupService($hs, $eq, $p, $j, $n, $ouvrable); }
$chef = ['id' => 1, 'departement_id' => 2];

// ----- Équipe -----
$s = mkEq($eq, $j, $n, $membres, $ouvrable);
$jeudi = new DateTimeImmutable('2026-11-26');
$d = $s->tableau($chef, $jeudi);
t('équipe: 4 membres, 3 actifs', count($d['membres']) === 4 && $d['kpi']['actifs'] === 3);
t('équipe: tous présents sauf suspendu', $d['kpi']['presents'] === 3 && $d['membres'][3]['jour'] === 'suspendu');
$eq->absents = [3]; $eq->conges = [4 => ['date_fin' => '2027-01-17', 'libelle' => 'Maternité']];
$d = $s->tableau($chef, $jeudi);
t('équipe: absent et congé détectés', $d['membres'][1]['jour'] === 'absent' && $d['membres'][2]['jour'] === 'conge' && $d['kpi']['presents'] === 1 && $d['kpi']['en_conge'] === 1);
t('équipe: chef repéré', $d['membres'][0]['est_chef'] === true);
$d = $s->tableau($chef, new DateTimeImmutable('2026-11-29'));
t('dimanche: statut du vendredi, présents par défaut', $d['jour_reference'] === '2026-11-27' && $d['ouvrable'] === false && $d['membres'][0]['jour'] === 'present' && $d['kpi']['presents'] === 1 && str_contains($d['kpi']['presents_note'], '27/11'));
$eq->absents = [3]; $eq->conges = [];
$d = $s->tableau($chef, new DateTimeImmutable('2026-11-29'));
t('absence marquée sur le dernier jour ouvré: Absent(e) affiché', $d['membres'][1]['jour'] === 'absent' && $d['membres'][1]['jour_libelle'] === 'Absent(e)' && $d['membres'][2]['jour'] === 'present');
$eq->absents = [3]; $eq->conges = [4 => ['date_fin' => '2027-01-17', 'libelle' => 'Maternité']];
t('lignes: congé et absence fusionnés, triés', count($d['lignes']) === 2 && $d['lignes'][0]['type'] === 'Congé de maternité' && $d['lignes'][1]['etat'] === 'Justifiée');
t('dernier jour ouvrable depuis dimanche = vendredi', $s->dernierJourOuvrable(new DateTimeImmutable('2026-11-29')) === '2026-11-27');
t('calendrier navigateur: fériés', $s->calendrierNavigateur($jeudi)['feries'] === ['2026-12-25']);

// ----- Absence -----
$today = new DateTimeImmutable('2026-11-26');
$s = mkEq($eq, $j, $n, $membres, $ouvrable);
$r = $s->marquerAbsence(2, $chef, 3, '2026-11-25', 'maladie', 'Grippe', $today);
t('absence valide', $r['ok'] && $eq->crees[0][2] === 'Maladie — Grippe' && $j->l === ['marquage_absence'] && $n->n[0][0] === 53);
foreach ([
    'week-end' => [3, '2026-11-22', 'maladie'], 'férié' => [3, '2026-12-25', 'maladie'], 'futur' => [3, '2026-11-27', 'maladie'],
    'motif inconnu' => [3, '2026-11-25', 'xx'], 'date invalide' => [3, '2026-13-45', 'maladie'], 'avant embauche' => [3, '2020-01-02', 'maladie'],
    'le chef lui-même' => [1, '2026-11-25', 'maladie'], 'hors équipe' => [99, '2026-11-25', 'maladie'], 'suspendu' => [5, '2026-11-25', 'maladie'],
] as $nom => [$e, $date, $motif]) {
    $s = mkEq($eq, $j, $n, $membres, $ouvrable);
    $r = $s->marquerAbsence(2, $chef, $e, $date, $motif, '', $today);
    t("absence refusée: $nom", !$r['ok'] && $eq->crees === []);
}
$s = mkEq($eq, $j, $n, $membres, $ouvrable); $eq->absExiste = ['3|2026-11-25'];
t('absence en double -> 409', ($s->marquerAbsence(2, $chef, 3, '2026-11-25', 'maladie', '', $today)['http'] ?? 0) === 409);
$s = mkEq($eq, $j, $n, $membres, $ouvrable); $eq->congeJour = ['3|2026-11-25'];
t('absence pendant un congé -> 409', ($s->marquerAbsence(2, $chef, 3, '2026-11-25', 'maladie', '', $today)['http'] ?? 0) === 409);
$s = mkEq($eq, $j, $n, $membres, $ouvrable); $eq->figee = true;
t('absence sur mois figé -> 409', ($s->marquerAbsence(2, $chef, 3, '2026-11-25', 'maladie', '', $today)['http'] ?? 0) === 409);
$s = mkEq($eq, $j, $n, $membres, $ouvrable);
t('commentaire trop long', !$s->marquerAbsence(2, $chef, 3, '2026-11-25', 'maladie', str_repeat('a', 201), $today)['ok']);

// ----- Heures supplémentaires -----
$maintenant = new DateTimeImmutable('2026-11-26 22:00:00');
$s = mkHs($hs, $eq, $p, $j, $n, $membres, $ouvrable);
$cfg = $s->config();
t('config par défaut: 18:00 → 21:00', $cfg['debut'] === '18:00' && $cfg['fin_max'] === '21:00' && $cfg['majoration'] === 25.0);
$p->v = ['heures_sup_heure_debut' => '17.5', 'heures_sup_heure_fin_max' => '20'];
t('config depuis les paramètres', $s->config()['debut'] === '17:30' && $s->config()['fin_max'] === '20:00');
$p->v = [];

$r = $s->declarer(2, $chef, 3, '2026-11-25', '20:00', 'Clôture comptable', $maintenant);
t('déclaration valide: 2 h', $r['ok'] && $hs->crees[0][2] === 2.0 && $j->l === ['declaration_heures_sup']);
$s = mkHs($hs, $eq, $p, $j, $n, $membres, $ouvrable);
$r = $s->declarer(2, $chef, 3, '2026-11-25', '21:00', 'Clôture comptable', $maintenant);
t('21:00 accepté (3 h)', $r['ok'] && $hs->crees[0][2] === 3.0);
$s = mkHs($hs, $eq, $p, $j, $n, $membres, $ouvrable);
$r = $s->declarer(2, $chef, 3, '2026-11-25', '21:15', 'Clôture comptable', $maintenant);
t('21:15 refusé (> 21h)', !$r['ok'] && str_contains($r['message'], '21:00') && $hs->crees === []);
foreach ([
    'fin = début (18:00)' => ['2026-11-25', '18:00'], 'fin avant début' => ['2026-11-25', '17:00'], 'fin 23:00' => ['2026-11-25', '23:00'],
    'week-end' => ['2026-11-22', '20:00'], 'férié' => ['2026-12-25', '20:00'], 'date future' => ['2026-11-27', '20:00'],
    'format heure' => ['2026-11-25', '8pm'], 'pas de 15 min' => ['2026-11-25', '20:10'], 'avant embauche' => ['2020-01-02', '20:00'],
] as $nom => [$date, $fin]) {
    $s = mkHs($hs, $eq, $p, $j, $n, $membres, $ouvrable);
    $r = $s->declarer(2, $chef, 3, $date, $fin, 'Clôture comptable', $maintenant);
    t("déclaration refusée: $nom", !$r['ok'] && $hs->crees === []);
}
$s = mkHs($hs, $eq, $p, $j, $n, $membres, $ouvrable);
t('motif trop court', !$s->declarer(2, $chef, 3, '2026-11-25', '20:00', 'ab', $maintenant)['ok']);
t('employé hors équipe', ($s->declarer(2, $chef, 99, '2026-11-25', '20:00', 'Clôture comptable', $maintenant)['http'] ?? 0) === 404);
t('le chef ne se déclare pas lui-même', ($s->declarer(2, $chef, 1, '2026-11-25', '20:00', 'Clôture comptable', $maintenant)['http'] ?? 0) === 404);
$hs->jour = ['3|2026-11-25'];
t('doublon même jour -> 409', ($s->declarer(2, $chef, 3, '2026-11-25', '20:00', 'Clôture comptable', $maintenant)['http'] ?? 0) === 409);
$s = mkHs($hs, $eq, $p, $j, $n, $membres, $ouvrable); $eq->congeJour = ['3|2026-11-25'];
t('employé en congé ce jour -> 409', ($s->declarer(2, $chef, 3, '2026-11-25', '20:00', 'Clôture comptable', $maintenant)['http'] ?? 0) === 409);
$s = mkHs($hs, $eq, $p, $j, $n, $membres, $ouvrable); $eq->figee = true;
t('mois figé -> 409', ($s->declarer(2, $chef, 3, '2026-11-25', '20:00', 'Clôture comptable', $maintenant)['http'] ?? 0) === 409);
$s = mkHs($hs, $eq, $p, $j, $n, $membres, $ouvrable);
$tot = new DateTimeImmutable('2026-11-26 19:00:00');
t('aujourd’hui: fin dans le futur refusée', !$s->declarer(2, $chef, 3, '2026-11-26', '20:00', 'Clôture comptable', $tot)['ok']);
t('aujourd’hui: fin déjà passée acceptée', $s->declarer(2, $chef, 3, '2026-11-26', '18:30', 'Clôture comptable', $tot)['ok']);
$s = mkHs($hs, $eq, $p, $j, $n, $membres, $ouvrable); $p->v = ['heures_sup_heure_debut' => '21', 'heures_sup_heure_fin_max' => '18'];
t('paramètres incohérents refusés', !$s->declarer(2, $chef, 3, '2026-11-25', '20:00', 'Clôture comptable', $maintenant)['ok']);

// Validation
$s = mkHs($hs, $eq, $p, $j, $n, $membres, $ouvrable);
$r = $s->valider(2, $chef, 4);
$attendu = (int) round(2.0 * (300000 / 173.33) * 1.25);
t('validation: montant figé = ' . $attendu, $r['ok'] && $hs->validees[0][3] === $attendu && $hs->validees[0][2] === 25.0 && $n->n[0][1] === 'hs_validee');
$s = mkHs($hs, $eq, $p, $j, $n, $membres, $ouvrable); $hs->row['departement_id'] = 7;
t('validation hors département -> 404', ($s->valider(2, $chef, 4)['http'] ?? 0) === 404);
$s = mkHs($hs, $eq, $p, $j, $n, $membres, $ouvrable); $hs->row['statut'] = 'validee_chef';
t('déjà validée -> 409', ($s->valider(2, $chef, 4)['http'] ?? 0) === 409);
$s = mkHs($hs, $eq, $p, $j, $n, $membres, $ouvrable); $hs->contrat = null;
t('sans contrat -> 409', ($s->valider(2, $chef, 4)['http'] ?? 0) === 409);
$s = mkHs($hs, $eq, $p, $j, $n, $membres, $ouvrable);
t('introuvable -> 404', ($s->valider(2, $chef, 99)['http'] ?? 0) === 404);
$tab = $s->tableau($chef);
t('tableau: totaux par statut', $tab['kpi']['saisie']['n'] === 2 && $tab['kpi']['saisie']['h'] === 3.5 && $tab['kpi']['validee_chef']['h'] === 3.0 && $tab['kpi']['integree']['h'] === 2.25);
t('durée formatée', HeuresSupService::formaterDuree(2.25) === '2 h 15' && HeuresSupService::formaterDuree(3.0) === '3 h');

$st = $s->statistiques($chef, 2026);
t('stats HS: 12 mois, valeurs', count($st['mois']) === 12 && $st['heures']['saisie'][10] === 2.0 && $st['heures']['validee_chef'][2] === 3.25 && $st['total'][10] === 3.5 && $st['total'][0] === 0.0);

// Paramètres
t('param début 18 ok', ParametreSystemeService::normaliser('heures_sup_heure_debut', '18') === '18');
t('param 24 refusé pour le début', is_array(ParametreSystemeService::normaliser('heures_sup_heure_debut', '24')));
t('param fin 21.5 ok', ParametreSystemeService::normaliser('heures_sup_heure_fin_max', '21.5') === '21.5');
t('param fin 21.3 refusé (demi-heure)', is_array(ParametreSystemeService::normaliser('heures_sup_heure_fin_max', '21.3')));

echo "\n$ok OK, $ko KO\n";
