<?php
// Tests de règles métier (sans base de données) : php tests/avance_service_test.php
$R = $GLOBALS["RACINE"] ?? dirname(__DIR__);
$TMP = sys_get_temp_dir() . '/perpay_avance_test';
@mkdir($TMP, 0777, true);
require "$R/services/AvanceService.php";
require "$R/services/ParametreSystemeService.php";

class FAv extends AvanceSalaire {
  public $base=300000; public $ouvertes=0; public $figees=[]; public $crees=[]; public $just=[]; public $annulOk=true; public $rows=[];
  public function __construct(){}
  public function transaction(callable $t){ return $t(); }
  public function verrouillerEmploye(int $e): bool { return true; }
  public function creer(int $e,int $m,string $mo,int $a,int $mm): int { $this->crees[]=[$e,$m,$mo,$a,$mm]; $this->ouvertes++; return 7; }
  public function trouver(int $id): ?array { return $this->rows[$id] ?? null; }
  public function compterOuvertes(int $e): int { return $this->ouvertes; }
  public function totauxParStatut(int $e): array { return ['en_attente'=>0,'accordee'=>0,'refusee'=>0,'annulee'=>0]; }
  public function listerParEmploye(int $e): array { return []; }
  public function annuler(int $id,int $e): bool { return $this->annulOk; }
  public function rattacherJustificatif(int $a,string $n,string $c,string $m,int $t): int { $this->just[]=$c; return 1; }
  public function salaireBaseActif(int $e): ?int { return $this->base; }
  public function ficheFigee(int $e,int $a,int $m): bool { return in_array("$a-$m",$this->figees,true); }
  public function idsUtilisateursRh(): array { return [2]; }
}
class FP extends ParametreSysteme { public $v=[]; public function __construct(){} public function trouver(string $c): ?array { return isset($this->v[$c])?['valeur'=>$this->v[$c]]:null; } }
class FJ extends JournalService { public $l=[]; public function __construct(){} public function enregistrer(int $u,string $a,string $e,?int $i=null,?array $x=null,?array $y=null): void { $this->l[]=$a; } }
class FNotif extends NotificationService { public $n=[]; public function __construct(){} public function notifier(int $d,string $t,string $ti,string $m,?string $l=null,bool $p=false): void { $this->n[]=[$d,$t,$l]; } }

function mk(&$av,&$j,&$n,&$p){ global $TMP; $av=new FAv; $p=new FP; $j=new FJ; $n=new FNotif; return new AvanceService($av,$p,$j,$n,new AvanceJustificatifStorage($TMP.'/proj', false)); }
$ok=0;$ko=0;
function t($nom,$cond){ global $ok,$ko; if($cond){$ok++;echo "OK  $nom\n";}else{$ko++;echo "KO  $nom\n";} }
$d = new DateTimeImmutable('2026-11-29');

$s=mk($av,$j,$n,$p);
t('plafond 50% de 300000 = 150000', $s->plafond(1)===150000);
$m=$s->moisProposes(1,$d);
t('mois: 3 mois à partir de décembre 2026', count($m)===3 && $m[0]['valeur']==='2026-12' && $m[2]['valeur']==='2027-02');
$p->v['avance_jour_limite_demande']='28'; $p->v['avance_mois_max_retenue']='2';
$m=$s->moisProposes(1,new DateTimeImmutable('2026-11-20'));
t('jour limite 28, le 20: novembre proposé, 2 mois', count($m)===2 && $m[0]['valeur']==='2026-11');
$p->v['avance_jour_limite_demande']='15';
t('jour limite 15 dépassé: décembre', $s->moisProposes(1,$d)[0]['valeur']==='2026-12');
$p->v=[]; $av->figees=['2026-12'];
t('mois figé (déc) ignoré', $s->moisProposes(1,$d)[0]['valeur']==='2027-01');
$av->figees=[];

$post=['montant'=>'30000','mois_retenue'=>'2026-12','motif'=>'Frais scolaires'];
$r=$s->demander(1,10,$post,[],$d);
t('demande valide', $r['ok']===true && $av->crees[0][1]===30000 && $av->crees[0][3]===2026 && $av->crees[0][4]===12);
t('journal + notification RH', $j->l===['demande_avance'] && $n->n[0][0]===2 && str_contains($n->n[0][2],'type=avances'));

$s=mk($av,$j,$n,$p);
foreach ([
 'montant 500'=>['montant'=>'500'],
 'montant non multiple'=>['montant'=>'30500'],
 'montant décimal'=>['montant'=>'30000.5'],
 'montant négatif'=>['montant'=>'-1000'],
 'montant texte'=>['montant'=>'abc'],
 'plafond dépassé'=>['montant'=>'151000'],
 'mois invalide (passé)'=>['mois_retenue'=>'2026-10'],
 'mois hors liste'=>['mois_retenue'=>'2027-06'],
 'mois vide'=>['mois_retenue'=>''],
 'motif trop court'=>['motif'=>'ab'],
 'motif vide'=>['motif'=>'   '],
 'motif 256 car.'=>['motif'=>str_repeat('a',256)],
] as $nom=>$chg){
  $av->crees=[]; $r=$s->demander(1,10,array_merge($post,$chg),[],$d);
  t("refus: $nom", $r['ok']===false && $av->crees===[]);
}
t('montant = plafond accepté', $s->demander(1,10,array_merge($post,['montant'=>'150000']),[],$d)['ok']===true);

$s=mk($av,$j,$n,$p); $av->ouvertes=1;
$r=$s->demander(1,10,$post,[],$d);
t('doublon demande ouverte -> 409', !$r['ok'] && $r['http']===409 && $av->crees===[]);
$p->v['avance_max_demandes_ouvertes']='2';
t('limite portée à 2: accepté', $s->demander(1,10,$post,[],$d)['ok']===true);

$s=mk($av,$j,$n,$p); $av->base=null;
t('sans contrat refusé', !$s->demander(1,10,$post,[],$d)['ok']);
$av->base=1500; // plafond 750 <1000
t('salaire trop bas refusé', !$s->demander(1,10,$post,[],$d)['ok']);

// fichiers
$s=mk($av,$j,$n,$p);
file_put_contents("$TMP/ok.pdf","%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
file_put_contents("$TMP/gros.pdf","%PDF-1.4\n".str_repeat('a',5*1024*1024+10));
file_put_contents("$TMP/faux.pdf","<?php echo 1;");
file_put_contents("$TMP/x.png",base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='));
$f=fn($p,$n)=>['name'=>$n,'tmp_name'=>$p,'error'=>0,'size'=>filesize($p)];
$r=$s->demander(1,10,$post,['justificatif_1'=>$f("$TMP/ok.pdf",'a.pdf'),'justificatif_2'=>$f("$TMP/x.png",'b.png')],$d);
t('2 justificatifs valides', $r['ok'] && count($av->just)===2 && is_file("$TMP/proj/storage/justificatifs/avances/".basename($av->just[0])));
$s=mk($av,$j,$n,$p);
$r=$s->demander(1,10,$post,['justificatif_1'=>$f("$TMP/gros.pdf",'g.pdf')],$d);
t('fichier > 5 Mo refusé', !$r['ok'] && $av->crees===[] && str_contains($r['message'],'volumineux'));
$r=$s->demander(1,10,$post,['justificatif_1'=>$f("$TMP/faux.pdf",'faux.pdf')],$d);
t('faux PDF (contenu php) refusé', !$r['ok'] && $av->crees===[]);
$r=$s->demander(1,10,$post,['justificatif_1'=>['name'=>'','tmp_name'=>'','error'=>4,'size'=>0]],$d);
t('aucun fichier = OK', $r['ok']);
$s=mk($av,$j,$n,$p);
$r=$s->demander(1,10,$post,['justificatif_1'=>['name'=>'a','tmp_name'=>'','error'=>1,'size'=>0]],$d);
t('UPLOAD_ERR_INI_SIZE refusé (message volumineux)', !$r['ok'] && str_contains($r['message'],'volumineux'));

// annulation
$s=mk($av,$j,$n,$p); $av->rows[5]=['employe_id'=>1,'montant'=>20000];
t('annuler la sienne', $s->annuler(1,10,5)['ok']===true && $j->l===['annulation_avance']);
$r=$s->annuler(2,11,5); t('annuler celle d\'un autre -> 404', !$r['ok'] && $r['http']===404);
$av->annulOk=false; $r=$s->annuler(1,10,5); t('déjà traitée -> 409', !$r['ok'] && $r['http']===409);
$r=$s->annuler(1,10,99); t('inexistante -> 404', $r['http']===404);

// paramètres
t('param 0 pour jour limite', ParametreSystemeService::normaliser('avance_jour_limite_demande','0')==='0');
t('param jour 29 refusé', is_array(ParametreSystemeService::normaliser('avance_jour_limite_demande','29')));
t('param mois 2.5 refusé', is_array(ParametreSystemeService::normaliser('avance_mois_max_retenue','2.5')));
t('param mois 3 ok', ParametreSystemeService::normaliser('avance_mois_max_retenue','3')==='3');
t('param pct 0 refusé', is_array(ParametreSystemeService::normaliser('avance_max_pct_salaire','0')));
echo "\n$ok OK, $ko KO\n";
