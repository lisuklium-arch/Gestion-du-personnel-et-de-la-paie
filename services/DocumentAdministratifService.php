<?php

require_once __DIR__ . '/../models/Employe.php';
require_once __DIR__ . '/../models/Contrat.php';
require_once __DIR__ . '/../models/DemandeDocument.php';
require_once __DIR__ . '/../models/Utilisateur.php';
require_once __DIR__ . '/JournalService.php';
require_once __DIR__ . '/NotificationService.php';

/** Règles fonctionnelles des documents administratifs relevant du Domaine B. */
class DocumentAdministratifService
{
    public const MAX_DEMANDES_EN_ATTENTE = 3;

    private const TYPES = [
        'attestation_travail' => ['libelle' => 'Attestation de travail', 'code' => 'TRAV'],
        'certificat_travail' => ['libelle' => 'Certificat de travail', 'code' => 'CERT'],
        'attestation_anciennete' => ['libelle' => 'Attestation d’ancienneté', 'code' => 'ANC'],
        'attestation_stage' => ['libelle' => 'Attestation de stage', 'code' => 'STAGE'],
        'attestation_salaire' => ['libelle' => 'Attestation de salaire', 'code' => 'SAL'],
        'domiciliation_salaire' => ['libelle' => 'Domiciliation de salaire', 'code' => 'DOM'],
    ];

    public function __construct(
        private PDO $pdo,
        private Employe $employes,
        private Contrat $contrats,
        private DemandeDocument $demandes,
        private Utilisateur $utilisateurs,
        private JournalService $journal,
        private NotificationService $notifications
    ) {
    }

    public static function libelle(string $type): string
    {
        return self::TYPES[$type]['libelle'] ?? $type;
    }

    public static function types(): array
    {
        return array_map(fn(array $t) => $t['libelle'], self::TYPES);
    }

    public function typesDisponiblesPour(int $employeId): array
    {
        $dossier = $this->employes->trouver($employeId);
        if ($dossier === null) return [];
        $disponibles = [];
        foreach (array_keys(self::TYPES) as $type) {
            if ($this->eligibilite($dossier, $type)['ok']) $disponibles[$type] = self::libelle($type);
        }
        return $disponibles;
    }

    public function creerPourUtilisateur(int $utilisateurId, array $saisie): array
    {
        $resume = $this->employes->trouverParUtilisateurId($utilisateurId);
        if ($resume === null) return ['ok' => false, 'message' => 'Aucun dossier employé n’est associé à ce compte.'];
        $employeId = (int) $resume['id'];
        $type = is_string($saisie['type_attestation'] ?? null) ? trim($saisie['type_attestation']) : '';
        $motif = is_string($saisie['motif'] ?? null) ? trim($saisie['motif']) : '';
        if (!isset(self::TYPES[$type]) || $motif === '' || mb_strlen($motif) > 255) {
            return ['ok' => false, 'message' => 'Type de document ou motif invalide.'];
        }
        $donnees = $this->validerDonnees($type, $saisie);
        if (!$donnees['ok']) return $donnees;

        $this->pdo->beginTransaction();
        try {
            $verrou = $this->pdo->prepare('SELECT id FROM employe WHERE id = :id FOR UPDATE');
            $verrou->execute([':id' => $employeId]);
            $dossier = $this->employes->trouver($employeId);
            if ($dossier === null) throw new RuntimeException('Dossier employé introuvable.');
            $eligibilite = $this->eligibilite($dossier, $type);
            if (!$eligibilite['ok']) throw new RuntimeException($eligibilite['message']);
            if ($this->demandes->existeEnAttente($employeId, $type)) {
                throw new RuntimeException('Une demande de « ' . self::libelle($type) . ' » est déjà en attente.');
            }
            if ($this->demandes->compterEnAttente($employeId) >= self::MAX_DEMANDES_EN_ATTENTE) {
                throw new RuntimeException('Vous avez déjà ' . self::MAX_DEMANDES_EN_ATTENTE . ' demandes de documents en attente.');
            }
            $id = $this->demandes->creer($employeId, $type, $motif, $donnees['donnees']);
            $this->journal->enregistrer($utilisateurId, 'demande_document_administratif', 'demande_document', $id, null, ['type' => $type]);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            return ['ok' => false, 'message' => $e->getMessage() ?: 'La demande n’a pas pu être enregistrée.'];
        }

        foreach ($this->utilisateurs->lister('rh', 'actif') as $rh) {
            if ((int) $rh['id'] !== $utilisateurId) {
                $this->notifications->notifier((int) $rh['id'], 'demande_document_a_traiter', 'Document administratif à traiter',
                    'Une demande de « ' . self::libelle($type) . ' » est en attente.', '/views/rh/demandes_rh.php?type=attestations');
            }
        }
        return ['ok' => true, 'message' => 'Demande envoyée à la RH.', 'id' => $id, 'type' => $type, 'libelle' => self::libelle($type), 'date_demande' => date('Y-m-d H:i:s'), 'statut' => 'en_attente'];
    }

    /** Retourne le contexte validé de génération. */
    public function contextePourGeneration(array $demande): array
    {
        $dossier = $this->employes->trouver((int) $demande['employe_id']);
        if ($dossier === null) throw new RuntimeException('Dossier employé introuvable.');
        $eligibilite = $this->eligibilite($dossier, (string) $demande['type']);
        if (!$eligibilite['ok']) throw new RuntimeException($eligibilite['message']);
        $demande['dossier'] = $dossier;
        $demande['contrat'] = $eligibilite['contrat'] ?? null;
        $demande['donnees'] = json_decode((string) ($demande['donnees_demande'] ?? ''), true) ?: [];
        return $demande;
    }

    public static function reference(string $type, int $demandeId): string
    {
        return 'ADM-' . (self::TYPES[$type]['code'] ?? 'DOC') . '-' . date('Y') . '-' . str_pad((string) $demandeId, 6, '0', STR_PAD_LEFT);
    }

    private function validerDonnees(string $type, array $saisie): array
    {
        if ($type !== 'domiciliation_salaire') return ['ok' => true, 'donnees' => []];
        $banque = is_string($saisie['banque'] ?? null) ? preg_replace('/\s+/u', ' ', trim($saisie['banque'])) : '';
        if ($banque === '' || mb_strlen($banque) < 2 || mb_strlen($banque) > 120) {
            return ['ok' => false, 'message' => 'Indiquez une banque entre 2 et 120 caractères.'];
        }
        return ['ok' => true, 'donnees' => ['banque' => $banque]];
    }

    private function eligibilite(array $dossier, string $type): array
    {
        $actif = $dossier['statut'] === 'actif';
        $contrat = $this->contrats->getContratEnCours((int) $dossier['id']);
        return match ($type) {
            'attestation_travail' => $actif ? ['ok' => true, 'contrat' => $contrat] : ['ok' => false, 'message' => 'L’attestation de travail est réservée aux employés actifs.'],
            'certificat_travail' => $dossier['statut'] === 'sorti' && !empty($dossier['date_sortie'])
                ? ['ok' => true, 'contrat' => $contrat] : ['ok' => false, 'message' => 'Le certificat de travail exige un dossier sorti avec une date de sortie renseignée.'],
            'attestation_anciennete' => in_array($dossier['statut'], ['actif', 'sorti'], true) && !empty($dossier['date_embauche'])
                ? ['ok' => true, 'contrat' => $contrat] : ['ok' => false, 'message' => 'La date d’embauche est requise pour cette attestation.'],
            'attestation_stage' => ($stage = $this->contrats->getDernierParType((int) $dossier['id'], 'stage')) !== null
                ? ['ok' => true, 'contrat' => $stage] : ['ok' => false, 'message' => 'Aucun contrat de stage n’est associé à ce dossier.'],
            'attestation_salaire' => $actif && $contrat !== null
                ? ['ok' => true, 'contrat' => $contrat] : ['ok' => false, 'message' => 'L’attestation de salaire exige un employé actif et un contrat en cours.'],
            'domiciliation_salaire' => $contrat !== null
                ? ['ok' => true, 'contrat' => $contrat] : ['ok' => false, 'message' => 'La domiciliation exige un contrat en cours.'],
            default => ['ok' => false, 'message' => 'Type de document inconnu.'],
        };
    }
}
