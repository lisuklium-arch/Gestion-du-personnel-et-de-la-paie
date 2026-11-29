<?php
require __DIR__ . '/../services/BulletinService.php';
class P2 extends Paie {
    public $statuts = ['brouillon'=>0,'verifiee'=>0,'validee'=>2,'archivee'=>0]; public $cloture = null; public $archive = 0; public $envoyees = []; public $pdfs = []; public $actifs = 2;
    public $statutFiche = 'validee'; public $email = 'alain@demo.test';
    public function __construct() {}
    public function commencer(): void {} public function valider(): void {} public function annuler(): void {}
    public function cloture(int $a, int $m): ?array { return $this->cloture; }
    public function compteurs(int $a, int $m): array { $o=[]; foreach ($this->statuts as $k=>$n) { if ($n) $o[$k]=['nb'=>$n,'net'=>$n*100000,'brut'=>$n*120000]; } return $o; }
    public function employesAPayer(string $f, ?int $e = null): array { return array_fill(0, $this->actifs, ['id'=>1]); }
    public function creerCloture(int $a, int $m, int $p, int $n, int $b, int $net): void { $this->cloture = compact('a','m','n','b','net'); }
    public function archiverMois(int $a, int $m): int { $this->archive = 1; return 2; }
    public function trouverFiche(int $id): ?array { return ['id'=>$id,'employe_id'=>1,'utilisateur_id'=>10,'email'=>$this->email,'annee'=>2026,'mois'=>10,'statut'=>$this->statutFiche,'matricule'=>'E1','nom'=>'T','prenom'=>'Alain','date_embauche'=>'2020-01-01','poste'=>'P','departement'=>'D','contrat_type'=>'CDI','heures_mensuelles'=>173.33,'jours_json'=>'{}','jours_ouvrables'=>22,'jours_travailles'=>22,'jours_absence'=>0,'jours_absence_justifiee'=>0,'jours_conge'=>0,'salaire_base'=>300000,'salaire_brut'=>300000,'total_retenues'=>12600,'salaire_net'=>287400,'cotisations_employeur'=>33600,'date_validation'=>'2026-11-02 10:00:00','envoyee_le'=>null]; }
    public function lignesFiche(int $id): array { return []; }
    public function cumulsAnnee(int $e, int $a, int $m): array { return []; }
    public function soldeConges(int $e, int $a): array { return ['acquis'=>18,'pris'=>2]; }
    public function definirPdf(int $id, string $c): void { $this->pdfs[$id] = $c; }
    public function marquerEnvoyee(int $id): void { $this->envoyees[] = $id; }
    public function idsNonEnvoyees(int $a, int $m): array { return [11, 12]; }
    public function totauxParMois(int $a): array { return [['mois'=>10,'nb'=>2,'brut'=>240000,'net'=>200000,'retenues'=>40000,'employeur'=>20000,'hs'=>0]]; }
    public function totauxParDepartement(int $a, int $m): array { return [['nom'=>'Finance','nb'=>2,'brut'=>240000,'net'=>200000]]; }
}
class FP extends ParametreSysteme { public function __construct() {} public function trouver(string $c): ?array { return null; } }
class FJ extends JournalService { public $n=[]; public function __construct() {} public function enregistrer(int $u, string $a, string $e, ?int $i = null, ?array $v = null, ?array $n = null): void { $this->n[]=$a; } }
class FNot extends NotificationService { public function __construct() {} public function notifier(int $d, string $t, string $ti, string $m, ?string $l = null, bool $p = false): void {} }
class FM extends MailService { public $envois = []; public $ok = true; public function __construct() {} public function envoyer(string $d, string $s, string $h, ?string $pj = null): bool { $this->envois[] = [$d, $s, $pj, $pj && is_file($pj) && str_starts_with(file_get_contents($pj), '%PDF')]; return $this->ok; } }
class FE extends Entreprise { public function __construct() {} public function obtenir(): ?array { return ['nom'=>'ACME','raison_sociale'=>'ACME SARL','adresse'=>'1 rue','code_postal'=>'4000','ville'=>'Douala','siret'=>null]; } }
$ok=0;$ko=0; function t($l,$c){global $ok,$ko; if($c){$ok++;}else{$ko++;echo "KO $l\n";}}
$aujourdhui = fn() => new DateTimeImmutable('2026-11-29');
$p = new P2(); $j = new FJ();
$s = new PaieService($p, new FP, $j, new FNot, fn($d) => true, $aujourdhui);
// clôture
t('cloture ok', ($r = $s->cloturer(1, '2026-10'))['ok'] === true && $p->archive === 1 && $p->cloture['n'] === 2 && in_array('cloture_paie', $j->n));
$p->cloture = null; $p->statuts['verifiee'] = 1;
t('refus si fiche non validée', $s->cloturer(1, '2026-10')['ok'] === false);
$p->statuts['verifiee'] = 0; $p->actifs = 3;
$r = $s->cloturer(1, '2026-10'); t('refus si employé sans fiche', $r['ok'] === false && ($r['manquants'] ?? 0) === 1);
t('forcer', $s->cloturer(1, '2026-10', true)['ok'] === true);
t('déjà clôturé', $s->cloturer(1, '2026-10')['ok'] === false);
t('génération refusée mois clôturé', $s->generer(1, '2026-10')['ok'] === false);
$p->cloture = null; $p->statuts = ['brouillon'=>0,'verifiee'=>0,'validee'=>0,'archivee'=>0];
t('rien à clôturer', $s->cloturer(1, '2026-10')['ok'] === false);
t('futur refusé', $s->cloturer(1, '2027-01')['ok'] === false);
// stats
$st = $s->statistiques(2026, 10); t('stats', $st['net'][9] === 200000 && $st['net'][0] === 0 && count($st['labels']) === 12 && $st['departements']['noms'] === ['Finance']);
// bulletins
$dir = sys_get_temp_dir() . '/bul' . uniqid(); $m = new FM();
$p->statutFiche = 'validee';
$bs = new BulletinService($s, $p, new BulletinPdfService, new FE, $m, $j, $dir);
$r = $bs->envoyer(1, 11);
t('envoi ok', $r['ok'] === true && $m->envois[0][0] === 'alain@demo.test' && $m->envois[0][3] === true && $p->envoyees === [11] && isset($p->pdfs[11]));
t('journal envoi', in_array('envoi_bulletin', $j->n));
t('nom fichier', str_ends_with($m->envois[0][2], 'bulletin_E1_2026-10.pdf'));
$p->statutFiche = 'brouillon'; t('refus brouillon', $bs->envoyer(1, 11)['ok'] === false);
$p->statutFiche = 'validee'; $p->email = 'x'; t('refus e-mail invalide', $bs->envoyer(1, 11)['ok'] === false);
$p->email = 'a@b.cm'; $m->ok = false; t('échec smtp', $bs->envoyer(1, 11)['ok'] === false);
$m->ok = true; $r = $bs->envoyerTous(1, '2026-10'); t('envoi tous', $r['ok'] === true && count($p->envoyees) >= 3);
// téléchargement
t('pdf rh brouillon', ($p->statutFiche = 'brouillon') && ($f = $bs->pdfPour(5, 'rh', 0)) !== null && str_starts_with($f['contenu'], '%PDF') && $f['chemin'] === null);
t('employé : brouillon interdit', $bs->pdfPour(5, 'employe', 1) === null);
$p->statutFiche = 'validee';
t('employé : sien validé', ($f = $bs->pdfPour(5, 'employe', 1)) !== null && $f['chemin'] !== null && is_file($f['chemin']));
t('employé : celui d\'un autre', $bs->pdfPour(5, 'employe', 2) === null);
t('rh pdf mis en cache', $bs->pdf(5)['chemin'] === $f['chemin']);
exec('rm -rf ' . escapeshellarg($dir));
echo "OK=$ok KO=$ko\n";
