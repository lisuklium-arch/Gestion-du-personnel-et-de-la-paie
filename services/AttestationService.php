<?php

require_once __DIR__ . '/../models/DemandeDocument.php';
require_once __DIR__ . '/../models/DocumentEmploye.php';
require_once __DIR__ . '/DocumentAdministratifService.php';
require_once __DIR__ . '/JournalService.php';
require_once __DIR__ . '/NotificationService.php';
require_once __DIR__ . '/../vendor/autoload.php';

use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\IOFactory;

class AttestationService
{
    public function __construct(
        private PDO $pdo,
        private DemandeDocument $demandes,
        private DocumentEmploye $documents,
        private DocumentAdministratifService $regles,
        private JournalService $journal,
        private NotificationService $notifications,
        private string $dossierDocuments
    ) {
        $this->dossierDocuments = rtrim($dossierDocuments, '/\\');
    }

    public function traiter(int $rhId, int $demandeId, string $decision): array
    {
        if (!in_array($decision, ['generee', 'refusee'], true)) return ['ok' => false, 'message' => 'Décision invalide.'];
        $demande = $this->demandes->trouverEnAttente($demandeId);
        if ($demande === null) return ['ok' => false, 'message' => 'Cette demande n’est plus disponible.'];
        if ((int) $demande['utilisateur_id'] === $rhId) return ['ok' => false, 'message' => 'Vous ne pouvez pas traiter votre propre demande de document.'];

        $fichier = null;
        $reference = null;
        try {
            $this->pdo->beginTransaction();
            $documentId = null;
            if ($decision === 'generee') {
                $contexte = $this->regles->contextePourGeneration($demande);
                $reference = DocumentAdministratifService::reference((string) $demande['type'], $demandeId);
                $nomInterne = bin2hex(random_bytes(16)) . '.docx';
                $fichier = $this->dossierDocuments . DIRECTORY_SEPARATOR . $nomInterne;
                $nomOriginal = $this->genererWord($contexte, $reference, $fichier);
                $documentId = $this->documents->creer((int) $demande['employe_id'], 'attestation', $nomOriginal,
                    'documents/' . $nomInterne, $rhId, $reference, date('Y-m-d H:i:s'));
            }
            if (!$this->demandes->traiter($demandeId, $rhId, $decision, $documentId)) throw new RuntimeException('La demande a déjà été traitée.');
            $this->journal->enregistrer($rhId, 'generation_document_administratif', 'demande_document', $demandeId,
                ['statut' => 'en_attente'], ['statut' => $decision, 'type' => $demande['type'], 'reference' => $reference]);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            if ($fichier !== null && is_file($fichier)) unlink($fichier);
            error_log('Document administratif #' . $demandeId . ' : ' . $e->getMessage());
            return ['ok' => false, 'message' => $e->getMessage() === 'La demande a déjà été traitée.' ? $e->getMessage() : 'La génération du document a échoué.'];
        }

        $libelle = DocumentAdministratifService::libelle((string) $demande['type']);
        $this->notifications->notifier((int) $demande['utilisateur_id'], 'demande_document_' . $decision,
            $decision === 'generee' ? 'Document disponible' : 'Demande de document refusée',
            $decision === 'generee' ? 'Votre document « ' . $libelle . ' » (' . $reference . ') est disponible dans votre coffre-fort documentaire.' : 'Votre demande de « ' . $libelle . ' » a été refusée.',
            '/views/employe/documents_employe.php');
        return ['ok' => true, 'message' => $decision === 'generee' ? 'Document Word généré et mis à disposition.' : 'Demande de document refusée.', 'reference' => $reference];
    }

    private function genererWord(array $contexte, string $reference, string $fichier): string
    {
        $d = $contexte['dossier'];
        $contrat = $contexte['contrat'];
        $type = (string) $contexte['type'];
        $word = new PhpWord();
        $section = $word->addSection(['marginTop' => 1000, 'marginLeft' => 1200, 'marginRight' => 1200, 'marginBottom' => 1000]);
        $section->addText('PERPAY', ['bold' => true, 'size' => 16]);
        $section->addText('Direction des Ressources Humaines');
        $section->addText('Référence : ' . $reference . ' • Émis le ' . date('d/m/Y'));
        $section->addTextBreak(2);
        $section->addText(mb_strtoupper(DocumentAdministratifService::libelle($type)), ['bold' => true, 'size' => 14], ['alignment' => 'center']);
        $section->addTextBreak(2);
        $section->addText('Nous soussignés, Direction des Ressources Humaines de PerPay, certifions les informations suivantes concernant :');
        $section->addText($d['prenom'] . ' ' . $d['nom'], ['bold' => true], ['alignment' => 'center']);
        $section->addText('Matricule : ' . $d['matricule'] . ' • Poste : ' . $d['poste'] . ' • Département : ' . $d['departement'] . '.');
        $section->addTextBreak();
        foreach ($this->paragraphes($type, $d, $contrat, $contexte['donnees']) as $texte) {
            $section->addText($texte);
            $section->addTextBreak();
        }
        $section->addText('Le présent document est établi à la demande de l’intéressé(e), pour servir et valoir ce que de droit.');
        $section->addTextBreak(3);
        $section->addText('Fait le ' . date('d/m/Y') . '.', [], ['alignment' => 'right']);
        $section->addText('La Direction des Ressources Humaines', ['bold' => true], ['alignment' => 'right']);
        IOFactory::createWriter($word, 'Word2007')->save($fichier);
        return str_replace('-', '_', $reference) . '_' . $d['matricule'] . '.docx';
    }

    private function paragraphes(string $type, array $d, ?array $contrat, array $donnees): array
    {
        $dateEmbauche = $this->dateFr((string) $d['date_embauche']);
        $typeContrat = $contrat['type'] ?? 'non renseigné';
        return match ($type) {
            'attestation_travail' => ['M./Mme ' . $d['prenom'] . ' ' . $d['nom'] . ' est employé(e) au sein de PerPay depuis le ' . $dateEmbauche . '.', 'Il/Elle occupe actuellement le poste de ' . $d['poste'] . ' au département ' . $d['departement'] . ', dans le cadre d’un contrat de type ' . $typeContrat . '.'],
            'certificat_travail' => ['M./Mme ' . $d['prenom'] . ' ' . $d['nom'] . ' a travaillé au sein de PerPay du ' . $dateEmbauche . ' au ' . $this->dateFr((string) $d['date_sortie']) . '.', 'Le poste renseigné dans son dossier administratif est : ' . $d['poste'] . ', au département ' . $d['departement'] . '.'],
            'attestation_anciennete' => ['M./Mme ' . $d['prenom'] . ' ' . $d['nom'] . ' justifie d’une ancienneté de ' . $this->anciennete((string) $d['date_embauche'], $d['statut'] === 'sorti' ? (string) $d['date_sortie'] : date('Y-m-d')) . '.', 'Cette ancienneté est calculée à partir de sa date d’embauche, le ' . $dateEmbauche . '.'],
            'attestation_stage' => ['M./Mme ' . $d['prenom'] . ' ' . $d['nom'] . ' a effectué un stage au sein de PerPay du ' . $this->dateFr((string) $contrat['date_debut']) . ' au ' . $this->dateFr((string) $contrat['date_fin']) . '.', 'Le stage est rattaché au poste de ' . $d['poste'] . ' et au département ' . $d['departement'] . '.'],
            'attestation_salaire' => ['M./Mme ' . $d['prenom'] . ' ' . $d['nom'] . ' est employé(e) dans le cadre d’un contrat de type ' . $typeContrat . ' depuis le ' . $dateEmbauche . '.', 'Son salaire de base brut contractuel est de ' . number_format((float) $contrat['salaire_base'], 0, ',', ' ') . ' FCFA par mois.', 'Aucun montant net n’est mentionné : il sera alimenté uniquement par une fiche de paie validée lors de l’intégration du Domaine Paie.'],
            'domiciliation_salaire' => ['La présente est établie à l’attention de ' . ($donnees['banque'] ?? 'la banque indiquée') . '.', 'M./Mme ' . $d['prenom'] . ' ' . $d['nom'] . ' perçoit un salaire de base brut contractuel de ' . number_format((float) $contrat['salaire_base'], 0, ',', ' ') . ' FCFA par mois.', 'Aucun montant net n’est mentionné : il sera alimenté uniquement par une fiche de paie validée lors de l’intégration du Domaine Paie.'],
            default => throw new RuntimeException('Type de document inconnu.'),
        };
    }

    private function dateFr(string $date): string { return (new DateTime($date))->format('d/m/Y'); }

    private function anciennete(string $debut, string $fin): string
    {
        $intervalle = (new DateTime($debut))->diff(new DateTime($fin));
        return $intervalle->y . ' an' . ($intervalle->y > 1 ? 's' : '') . ' et ' . $intervalle->m . ' mois';
    }
}
