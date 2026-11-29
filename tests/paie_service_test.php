<?php
require __DIR__ . '/../services/PaieService.php';
class FakePaie extends Paie {
    public $fiches = []; public $lignes = []; public $hsLies = []; public $avLies = [];
    public function __construct() {}
    public function commencer(): void {} public function valider(): void {} public function annuler(): void {}
    public function employesAPayer(string $fin, ?int $e = null): array { return [['id'=>1,'utilisateur_id'=>10,'prenom'=>'Alain','nom'=>'T','date_embauche'=>'2020-01-01','poste_id'=>2,'matricule'=>'E1']]; }
    public function contratPeriode(int $e, string $d, string $f): ?array { return ['id'=>5,'type'=>'CDI','date_debut'=>'2020-01-01','date_fin'=>null,'salaire_base'=>300000,'heures_mensuelles'=>173.33]; }
    public function absences(int $e, string $d, string $f): array { return [['date_absence'=>'2026-10-05','justifiee'=>0],['date_absence'=>'2026-10-06','justifiee'=>1],['date_absence'=>'2026-10-10','justifiee'=>0]]; }
    public function conges(int $e, string $d, string $f): array { return [['date_debut'=>'2026-10-26','date_fin'=>'2026-10-27']]; }
    public function rubriquesPoste(int $p): array { return [['id'=>2,'code'=>'PRIME_RESP','libelle'=>'Prime resp','nature'=>'prime','mode_calcul'=>'fixe','montant'=>50000],['id'=>3,'code'=>'CNPS','libelle'=>'x','nature'=>'retenue','mode_calcul'=>'pourcentage','montant'=>2.8]]; }
    public function rubriquesEmploye(int $e, string $d, string $f): array { return [['id'=>2,'code'=>'PRIME_RESP','libelle'=>'Prime resp','nature'=>'prime','mode_calcul'=>'fixe','montant'=>60000]]; }
    public function rubriqueParCode(string $c): ?array { return ['id'=>['CNPS'=>3,'RET_ABSENCE'=>4,'RET_AVANCE'=>5][$c] ?? 9]; }
    public function heuresSupValidees(int $e, string $d, string $f): array { return [['id'=>7,'date_realisation'=>'2026-10-08','nb_heures'=>2,'taux_majoration'=>25,'montant'=>4000]]; }
    public function avancesARetenir(int $e, int $a, int $m): array { return [['id'=>3,'montant'=>20000,'motif'=>'x']]; }
    public function ficheExistante(int $e, int $a, int $m): ?array { return null; }
    public function creerFiche(array $f): int { $this->fiches[] = $f; return 99; }
    public function creerLigne(int $id, array $l): void { $this->lignes[] = $l; }
    public function lierHeuresSup(array $i, int $f): void { $this->hsLies = $i; }
    public function lierAvances(array $i, int $f): void { $this->avLies = $i; }
}
class FP extends ParametreSysteme { public $v = []; public function __construct() {} public function trouver(string $c): ?array { return isset($this->v[$c]) ? ['valeur'=>(string)$this->v[$c]] : null; } }
class FJ extends JournalService { public function __construct() {} public function enregistrer(int $u, string $a, string $e, ?int $i = null, ?array $v = null, ?array $n = null): void {} }
class FNot extends NotificationService { public function __construct() {} public function notifier(int $d, string $t, string $ti, string $m, ?string $l = null, bool $p = false): void {} }
$ok = 0; $ko = 0;
function t($l, $c) { global $ok, $ko; if ($c) { $ok++; } else { $ko++; echo "KO $l\n"; } }
$p = new FakePaie();
$s = new PaieService($p, new FP, new FJ, new FNot, fn($d) => true, fn() => new DateTimeImmutable('2026-11-29'));
$r = $s->generer(1, '2026-10');
t('ok', $r['ok'] === true); $f = $p->fiches[0];
echo json_encode($f), "\n";
t('ouvrables 22', $f['jours_ouvrables'] == 22);
t('abs nj 1 (le 10 = samedi ignoré)', $f['jours_absence'] == 1);
t('abs j 1', $f['jours_absence_justifiee'] == 1);
t('conge 2', $f['jours_conge'] == 2);
t('travailles', $f['jours_travailles'] == 22 - 1 - 1 - 2);
t('hs', $f['total_heures_sup'] == 4000 && $p->hsLies === [7]);
t('prime surchargée 60000', $f['total_primes'] == 60000);
t('brut', $f['salaire_brut'] == 364000);
$cn = array_values(array_filter($p->lignes, fn($l) => $l['libelle'] === 'Cotisation CNPS'));
t('cnps unique', count($cn) === 1);
t('cnps taux', $cn[0]['montant'] == (int) round(364000 * 0.042) && $cn[0]['montant_employeur'] == (int) round(364000 * 0.112));
t('avance', $p->avLies === [3]);
$abs = array_values(array_filter($p->lignes, fn($l) => str_starts_with($l['libelle'], 'Retenue pour absence')));
t('ret absence', count($abs) === 1 && $abs[0]['montant'] == (int) round(300000 / 22));
t('net', $f['salaire_net'] === $f['salaire_brut'] - $f['total_retenues']);
t('jours json 31', count(json_decode($f['jours_json'], true)) === 31);
$p2 = new FakePaie(); $fp = new FP; $fp->v = ['cotisation_cnps_plafond' => 300000];
$s2 = new PaieService($p2, $fp, new FJ, new FNot, fn($d) => true, fn() => new DateTimeImmutable('2026-11-29'));
$s2->generer(1, '2026-10');
$c2 = array_values(array_filter($p2->lignes, fn($l) => $l['libelle'] === 'Cotisation CNPS'))[0];
t('plafond appliqué', $c2['montant'] == 12600 && $c2['montant_employeur'] == 33600 && $c2['base_calcul'] == 300000);
t('futur refusé', $s->generer(1, '2026-12')['ok'] === false);
t('mois invalide', $s->generer(1, 'x')['ok'] === false);
t('mois proposes', count($s->moisProposes()) === 13 && array_key_first($s->moisProposes()) === '2026-11');
echo "OK=$ok KO=$ko\n";
