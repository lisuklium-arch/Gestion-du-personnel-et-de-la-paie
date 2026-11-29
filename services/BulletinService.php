<?php

require_once __DIR__ . '/PaieService.php';
require_once __DIR__ . '/BulletinPdfService.php';
require_once __DIR__ . '/MailService.php';
require_once __DIR__ . '/JournalService.php';
require_once __DIR__ . '/../models/Entreprise.php';

/** PDF des bulletins (fichiers dans storage/fiches_paie/AAAA-MM/) et envoi par e-mail. */
class BulletinService
{
    private PaieService $paie;
    private Paie $modele;
    private BulletinPdfService $pdf;
    private Entreprise $entreprise;
    private MailService $mail;
    private JournalService $journal;
    private string $dossier;

    public function __construct(PaieService $paie, Paie $modele, BulletinPdfService $pdf, Entreprise $entreprise, MailService $mail, JournalService $journal, ?string $dossier = null)
    {
        $this->paie = $paie;
        $this->modele = $modele;
        $this->pdf = $pdf;
        $this->entreprise = $entreprise;
        $this->mail = $mail;
        $this->journal = $journal;
        $this->dossier = $dossier ?? dirname(__DIR__) . '/storage/fiches_paie';
    }

    private static function nomFichier(array $f): string
    {
        $base = preg_replace('/[^A-Za-z0-9_-]+/', '_', (string) $f['matricule']) ?: 'employe';
        return sprintf('bulletin_%s_%04d-%02d.pdf', $base, $f['annee'], $f['mois']);
    }

    /**
     * Fichier PDF d'un bulletin. Les bulletins publiés sont conservés sur disque (et figés) ;
     * les brouillons sont générés à la volée, sans être enregistrés.
     * @return array{nom:string,contenu:string,chemin:?string}|null
     */
    public function pdf(int $id): ?array
    {
        $b = $this->paie->bulletin($id);
        if ($b === null) {
            return null;
        }
        $f = $b['fiche'];
        $nom = self::nomFichier($f);
        $publie = in_array($f['statut'], ['validee', 'archivee'], true);
        $rel = sprintf('%04d-%02d/%s', $f['annee'], $f['mois'], $nom);
        $abs = $this->dossier . '/' . $rel;

        if ($publie && is_file($abs)) {
            return ['nom' => $nom, 'contenu' => (string) file_get_contents($abs), 'chemin' => $abs];
        }
        $contenu = $this->pdf->generer($b, $this->entreprise->obtenir());
        if (!$publie) {
            return ['nom' => $nom, 'contenu' => $contenu, 'chemin' => null];
        }
        if (!is_dir(dirname($abs)) && !@mkdir(dirname($abs), 0775, true) && !is_dir(dirname($abs))) {
            return ['nom' => $nom, 'contenu' => $contenu, 'chemin' => null];
        }
        if (@file_put_contents($abs, $contenu, LOCK_EX) === false) {
            return ['nom' => $nom, 'contenu' => $contenu, 'chemin' => null];
        }
        $this->modele->definirPdf($id, $rel);
        return ['nom' => $nom, 'contenu' => $contenu, 'chemin' => $abs];
    }

    /** Qui peut télécharger : le RH (toute fiche) ; un employé ou un chef, seulement son bulletin publié. */
    public function pdfPour(int $id, string $role, int $employeId): ?array
    {
        if ($role !== 'rh') {
            if ($this->paie->bulletinPourEmploye($id, $employeId) === null) {
                return null;
            }
        }
        return $this->pdf($id);
    }

    public function envoyer(int $auteurId, int $id): array
    {
        $b = $this->paie->bulletin($id);
        if ($b === null) {
            return ['ok' => false, 'message' => 'Fiche introuvable.', 'http' => 404];
        }
        $f = $b['fiche'];
        if (!in_array($f['statut'], ['validee', 'archivee'], true)) {
            return ['ok' => false, 'message' => 'Seul un bulletin validé peut être envoyé.'];
        }
        if (empty($f['email']) || !filter_var($f['email'], FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'message' => 'Adresse e-mail de ' . $f['prenom'] . ' ' . $f['nom'] . ' invalide ou absente.'];
        }
        $fichier = $this->pdf($id);
        if ($fichier === null || $fichier['chemin'] === null) {
            return ['ok' => false, 'message' => 'Le PDF n’a pas pu être enregistré sur le serveur (droits du dossier storage/fiches_paie).'];
        }
        $periode = mb_strtolower($b['periode']);
        $html = '<p>Bonjour ' . htmlspecialchars($f['prenom']) . ',</p>'
            . '<p>Votre bulletin de paie de ' . htmlspecialchars($periode) . ' est joint à ce message (PDF).</p>'
            . '<p>Vous pouvez aussi le consulter dans votre espace PerPay, rubrique « Fiches de paie ».</p>'
            . '<p>Ce message contient des données personnelles : ne le transférez pas.</p>';
        if (!$this->mail->envoyer($f['email'], 'Votre bulletin de paie - ' . $b['periode'], $html, $fichier['chemin'])) {
            return ['ok' => false, 'message' => 'L’envoi à ' . $f['prenom'] . ' ' . $f['nom'] . ' a échoué. Vérifiez la configuration du courrier.'];
        }
        $this->modele->marquerEnvoyee($id);
        $this->journal->enregistrer($auteurId, 'envoi_bulletin', 'fiche_paie', $id, null, ['employe_id' => (int) $f['employe_id']]);
        return ['ok' => true, 'message' => 'Bulletin envoyé à ' . $f['prenom'] . ' ' . $f['nom'] . '.'];
    }

    /** Envoie tous les bulletins publiés du mois qui n'ont pas encore été envoyés. */
    public function envoyerTous(int $auteurId, $periode): array
    {
        $p = $this->paie->lirePeriode($periode);
        if ($p === null) {
            return ['ok' => false, 'message' => 'Choisissez un mois valide.'];
        }
        $ids = $this->modele->idsNonEnvoyees($p[0], $p[1]);
        if (!$ids) {
            return ['ok' => false, 'message' => 'Aucun bulletin validé en attente d’envoi pour ce mois.'];
        }
        $ok = 0;
        $echecs = [];
        foreach ($ids as $id) {
            $r = $this->envoyer($auteurId, $id);
            $r['ok'] ? $ok++ : $echecs[] = $r['message'];
        }
        $msg = $ok . ' bulletin(s) envoyé(s)';
        if ($echecs) {
            $msg .= ', ' . count($echecs) . ' échec(s) : ' . implode(' ', array_slice($echecs, 0, 3));
        }
        return ['ok' => $ok > 0, 'message' => $msg . '.'];
    }
}
