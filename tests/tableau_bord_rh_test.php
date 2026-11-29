<?php
require __DIR__ . '/../services/TableauBordRhService.php';
class T extends TableauBordRh { public $mois = [2026, 10];
  public function __construct() {}
  public function employesActifs(): int { return 5; } public function departements(): int { return 2; }
  public function demandesEnAttente(): array { return ['conges'=>2,'avances'=>1,'modifications'=>0,'attestations'=>0]; }
  public function plusAnciennes(int $l): array { return [
    ['type'=>'avances','id'=>3,'date'=>'2026-11-20 10:00:00','nom'=>'A','prenom'=>'B','objet'=>'x'],
    ['type'=>'conges','id'=>9,'date'=>'2026-11-10 08:00:00','nom'=>'C','prenom'=>'D','objet'=>'y'],
    ['type'=>'conges','id'=>8,'date'=>'2026-11-25 08:00:00','nom'=>'E','prenom'=>'F','objet'=>'z']]; }
  public function contratsAEcheance(string $du, string $au): array { return [['id'=>1,'type'=>'CDD','date_fin'=>'2026-12-10','nom'=>'N','prenom'=>'P','departement'=>'Fin']]; }
  public function dernierMoisPaie(): ?array { return $this->mois; } }
class P extends Paie { public function __construct() {}
  public function compteurs(int $a, int $m): array { return ['validee'=>['nb'=>3,'net'=>300000,'brut'=>1],'brouillon'=>['nb'=>1,'net'=>100000,'brut'=>1]]; }
  public function cloture(int $a, int $m): ?array { return null; } }
$ok=0;$ko=0; function t($l,$c){global $ok,$ko; if($c){$ok++;}else{$ko++;echo "KO $l\n";}}
$t = new T; $s = new TableauBordRhService($t, new P);
$d = $s->donnees(new DateTimeImmutable('2026-11-29'));
t('actifs', $d['employes_actifs'] === 5 && $d['departements'] === 2);
t('total demandes', $d['total_demandes'] === 3);
t('prioritaires triés du plus ancien', array_column($d['prioritaires'], 'id') === [9, 3, 8]);
t('contrat jours restants', $d['contrats'][0]['jours_restants'] === 11);
t('paie', $d['paie']['total'] === 4 && $d['paie']['publiees'] === 3 && $d['paie']['pourcent'] === 75 && $d['paie']['net'] === 400000 && $d['paie']['libelle'] === 'Octobre 2026');
$t->mois = null; t('sans paie', $s->donnees(new DateTimeImmutable('2026-11-29'))['paie'] === null);
echo "OK=$ok KO=$ko\n";
