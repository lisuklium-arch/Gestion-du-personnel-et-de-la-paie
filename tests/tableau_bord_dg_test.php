<?php
require __DIR__ . '/../services/TableauBordDgService.php';
class M extends TableauBordDg { public $paie = true;
 public function __construct() {}
 public function anneesDePaie(): array { return $this->paie ? [2026, 2025] : []; }
 public function moisDePaie(int $a): array { return $this->paie ? ($a === 2026 ? [9, 10] : [12]) : []; }
 public function departements(): array { return [['id'=>1,'nom'=>'Finance','chef_prenom'=>'Jean','chef_nom'=>'M','effectif'=>3],['id'=>2,'nom'=>'RH','chef_prenom'=>null,'chef_nom'=>null,'effectif'=>1]]; }
 public function netParDepartement(int $a, int $m): array { return $this->paie ? [['departement_id'=>1,'fiches'=>3,'net'=>900000,'valide'=>600000,'validees'=>2]] : []; }
 public function comptesRh(): array { return [['id'=>5,'email'=>'b@x.cm','statut_compte'=>'en_attente','nom'=>'Ess','prenom'=>'Béa','date_evt'=>'2026-10-08 10:00:00'],['id'=>6,'email'=>'c@x.cm','statut_compte'=>'actif','nom'=>'Mv','prenom'=>'Ch','date_evt'=>'2026-09-01 09:00:00']]; }
 public function congesRh(): array { return [['id'=>1,'statut'=>'en_attente_dg','nb_jours'=>2,'date_debut'=>'2026-11-12','date_fin'=>'2026-11-13','date_soumission'=>'2026-10-08 08:00:00','nom'=>'Mv','prenom'=>'Ch','date_decision'=>null],['id'=>2,'statut'=>'approuvee','nb_jours'=>5,'date_debut'=>'2026-06-29','date_fin'=>'2026-07-03','date_soumission'=>'2026-06-20 08:00:00','nom'=>'Ab','prenom'=>'Lu','date_decision'=>'2026-06-22 12:00:00']]; } }
$ok=0;$ko=0; function t($l,$c){global $ok,$ko; if($c){$ok++;}else{$ko++;echo "KO $l\n";}}
$m = new M; $s = new TableauBordDgService($m); $j = new DateTimeImmutable('2026-11-29');
$d = $s->donnees($j, []);
t('défauts : dernier mois de paie', $d['annee'] === 2026 && $d['mois'] === 10);
t('synthèse', $d['synthese']['net'] === 900000 && $d['synthese']['valide'] === 600000 && $d['synthese']['effectif'] === 4 && $d['synthese']['lignes']['RH']['chef'] === 'Aucun chef désigné');
t('compteurs', $d['comptes_attente'] === 1 && $d['conges_attente'] === 1 && $d['premier_conge']['jours'] === '2 jours');
t('supervision : en attente d\'abord', count($d['supervisions']) >= 2 && $d['supervisions'][0]['attente'] === true);
$d2 = $s->donnees($j, ['sup_annee' => 2026, 'sup_mois' => 6]);
t('filtre mois : attentes + juin', count(array_filter($d2['supervisions'], fn($e) => !$e['attente'])) === 1 && count(array_filter($d2['supervisions'], fn($e) => $e['attente'])) === 2);
$d3 = $s->donnees($j, ['annee' => '1999', 'mois' => '5']);
t('année/mois invalides ramenés', $d3['annee'] === 2026 && $d3['mois'] === 10);
$d4 = $s->donnees($j, ['mois' => '0']); t('toute l\'année', $d4['mois'] === 0 && $d4['synthese']['nb_mois'] === 2);
$m->paie = false; $d5 = $s->donnees($j, []);
t('sans paie', $d5['annee'] === 2026 && $d5['mois'] === 0 && $d5['synthese']['net'] === 0 && $d5['synthese']['fiches'] === 0);
echo "OK=$ok KO=$ko\n";
