<?php
$R = dirname(__DIR__);
// Tests sans base de données : php tests/avance_rh_test.php
require "$R/services/AvanceRhService.php";
function h($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function badge($t,$ton='neutral'){return "<span class=\"b-$ton\">".h($t)."</span>";}
function dateHeure($d){return (new DateTime($d))->format('d/m/Y \à H:i');}
class FM extends AvanceSalaire {
  public $row; public $upd=[]; public $figees=[];
  public function __construct(){ $this->row=['id'=>93,'statut'=>'en_attente','employe_id'=>4,'utilisateur_id'=>5,'montant'=>30000,'annee_retenue'=>2026,'mois_retenue'=>12,'motif'=>'Frais','date_demande'=>'2026-11-20 10:00:00','matricule'=>'EMP-0004','nom'=>'Ngo','prenom'=>'Marie','departement'=>'Finance','poste'=>'Comptable','salaire_base'=>300000]; }
  public function trouverDetail(int $id): ?array { return $id===93?$this->row:null; }
  public function ficheFigee(int $e,int $a,int $m): bool { return in_array("$a-$m",$this->figees); }
  public function decider(int $id,string $s,int $u,int $a,int $m,?string $c): bool { if($this->row['statut']!=='en_attente')return false; $this->upd=[$s,$u,$a,$m,$c]; $this->row['statut']=$s; return true; }
  public function listerJustificatifs(int $a): array { return [['id'=>1,'nom_original'=>'<b>x</b>.pdf','mime'=>'application/pdf','taille'=>10]]; }
  public function derniereAccordee(int $e,int $x): ?array { return null; }
  public function listerEnAttente(): array { return [$this->row+[]]; }
  public function compteurs(int $a): array { return ['en_attente'=>['n'=>1,'total'=>30000],'accordee'=>['n'=>2,'total'=>70000],'refusee'=>['n'=>0,'total'=>0]]; }
  public function demandesParMois(int $a): array { return [11=>['accordee'=>2,'en_attente'=>1],12=>['refusee'=>1]]; }
  public function accordeesParMois(int $a): array { return [11=>['n'=>2,'total'=>70000]]; }
}
class FJ extends JournalService { public $l=[]; public function __construct(){} public function enregistrer(int $u,string $a,string $e,?int $i=null,?array $x=null,?array $y=null): void { $this->l[]=$a; } }
class FNo extends NotificationService { public $n=[]; public function __construct(){} public function notifier(int $d,string $t,string $ti,string $m,?string $l=null,bool $p=false): void { $this->n[]=[$d,$ti,$m]; } }
$ok=0;$ko=0; function t($n,$c){global $ok,$ko; if($c){$ok++;echo "OK  $n\n";}else{$ko++;echo "KO  $n\n";}}
$today=new DateTimeImmutable('2026-11-29');
function mk(&$m,&$j,&$n){ $m=new FM; $GLOBALS["fm"]=$m; $j=new FJ; $n=new FNo; return new AvanceRhService($m,$j,$n); }

$s=mk($m,$j,$n); $r=$s->decider(2,93,'accorder','2027-01','ok',$today);
t('accord valide', $r['ok'] && $m->upd[0]==='accordee' && $m->upd[2]===2027 && $m->upd[3]===1);
t('journal + notification employé 5', $j->l===['decision_avance'] && $n->n[0][0]===5 && str_contains($n->n[0][2],'Janvier 2027'));
$s=mk($m,$j,$n); t('accord mois passé refusé', !$s->decider(2,93,'accorder','2026-10','',$today)['ok']);
$s=mk($m,$j,$n); t('accord mois vide refusé', !$s->decider(2,93,'accorder','','',$today)['ok']);
$s=mk($m,$j,$n); $m->figees=['2026-12']; t('mois figé refusé', !$s->decider(2,93,'accorder','2026-12','',$today)['ok']);
$s=mk($m,$j,$n); t('mois > 12 mois refusé', !$s->decider(2,93,'accorder','2027-12','',$today)['ok'] && $s->decider(2,93,'accorder','2027-10','',$today)['ok']);
$s=mk($m,$j,$n); t('refus sans motif refusé', !$s->decider(2,93,'refuser','','',$today)['ok'] && $m->upd===[]);
$s=mk($m,$j,$n); $r=$s->decider(2,93,'refuser','','Budget épuisé',$today); t('refus avec motif', $r['ok'] && $m->upd[0]==='refusee' && $m->upd[2]===2026 && $m->upd[3]===12 && str_contains($n->n[0][2],'Budget'));
$s=mk($m,$j,$n); $r=$s->decider(5,93,'accorder','2026-12','',$today); t('propre demande -> 403', !$r['ok'] && $r['http']===403);
$s=mk($m,$j,$n); $m->row['statut']='annulee'; $r=$s->decider(2,93,'accorder','2026-12','',$today); t('annulée -> 409', $r['http']===409);
$s=mk($m,$j,$n); $r=$s->decider(2,999,'accorder','2026-12','',$today); t('inconnue -> 404', $r['http']===404);
$s=mk($m,$j,$n); t('décision invalide', !$s->decider(2,93,'supprimer','2026-12','',$today)['ok']);
$s=mk($m,$j,$n); t('commentaire > 255 refusé', !$s->decider(2,93,'accorder','2026-12',str_repeat('a',256),$today)['ok']);
$s=mk($m,$j,$n); $st=$s->statistiques(2026);
t('stats: 12 mois', count($st['mois'])===12 && count($st['demandes']['total'])===12);
t('stats: valeurs', $st['demandes']['accordee'][10]===2 && $st['demandes']['total'][10]===3 && $st['demandes']['refusee'][11]===1 && $st['acceptees']['montant'][10]===70000 && $st['acceptees']['nombre'][0]===0);
// rendu de la vue
$s=mk($m,$j,$n); $avRh=$s; $file=$s->file(); $anneeCourante=2026;
foreach ([0,93] as $refAvance){ $m->row['statut']='en_attente'; ob_start(); include "$R/views/rh/demandes_avances_rh.php"; $html=ob_get_clean();
  t("rendu ref=$refAvance sans erreur", strlen($html)>500);
  t("ref=$refAvance: cartes 3", substr_count($html,'kpi-card__value ')===3);
  t("ref=$refAvance: dossier ".($refAvance?'affiché':'masqué'), $refAvance ? (str_contains($html,'Décision RH') && str_contains($html,'EMP-0004')) : (!str_contains($html,'Décision RH') && !str_contains($html,'Demande sélectionnée')));
  t("ref=$refAvance: échappement", !str_contains($html,'<b>x</b>'));
  t("ref=$refAvance: 2 canvas", substr_count($html,'<canvas')===2);
}
$refAvance=777; ob_start(); include "$R/views/rh/demandes_avances_rh.php"; $html=ob_get_clean(); t('ref inconnue: message, pas de formulaire', str_contains($html,'introuvable') && !str_contains($html,'Décision RH'));
$GLOBALS["fm"]->row["statut"]="accordee"; $refAvance=93; ob_start(); include "$R/views/rh/demandes_avances_rh.php"; $html=ob_get_clean(); t('ref déjà traitée: message', str_contains($html,'déjà été traitée') && !str_contains($html,'Décision RH'));
echo "\n$ok OK, $ko KO\n";
