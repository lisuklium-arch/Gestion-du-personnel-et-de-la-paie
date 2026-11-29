<?php

require_once __DIR__ . '/JournalService.php';

/** Informations de l'entreprise (en-tête des bulletins de paie). Réservé au DG, journalisé. */
class EntrepriseService
{
    private Entreprise $entreprise;
    private JournalService $journal;

    public function __construct(Entreprise $entreprise, JournalService $journal)
    {
        $this->entreprise = $entreprise;
        $this->journal = $journal;
    }

    public function obtenir(): ?array
    {
        return $this->entreprise->obtenir();
    }

    public function enregistrer(int $auteurId, array $brut): array
    {
        $champs = [
            'nom'            => ['Le nom', 150, true],
            'raison_sociale' => ['La raison sociale', 150, true],
            'adresse'        => ['L’adresse', 255, true],
            'code_postal'    => ['Le code postal', 10, true],
            'ville'          => ['La ville', 100, false],
            'siret'          => ['Le numéro SIRET', 20, false],
        ];
        $d = [];
        foreach ($champs as $cle => [$libelle, $max, $requis]) {
            $v = $brut[$cle] ?? '';
            if (!is_string($v)) {
                return ['ok' => false, 'message' => $libelle . ' est invalide.'];
            }
            $v = trim(preg_replace('/\s+/u', ' ', $v));
            if ($requis && $v === '') {
                return ['ok' => false, 'message' => $libelle . ' est obligatoire.'];
            }
            if (mb_strlen($v) > $max) {
                return ['ok' => false, 'message' => $libelle . ' ne doit pas dépasser ' . $max . ' caractères.'];
            }
            $d[$cle] = $v;
        }
        if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9 \-]{1,9}$/', $d['code_postal'])) {
            return ['ok' => false, 'message' => 'Le code postal est invalide (2 à 10 caractères : lettres, chiffres, espace ou tiret).'];
        }
        if ($d['siret'] !== '' && !preg_match('/^[0-9 ]{9,20}$/', $d['siret'])) {
            return ['ok' => false, 'message' => 'Le numéro SIRET ne doit contenir que des chiffres.'];
        }
        $d['ville'] = $d['ville'] === '' ? null : $d['ville'];
        $d['siret'] = $d['siret'] === '' ? null : $d['siret'];

        $avant = $this->entreprise->obtenir();
        unset($avant['date_modification']);
        if ($avant !== null && $avant == $d) {
            return ['ok' => true, 'message' => 'Aucun changement : les informations sont identiques.'];
        }

        $this->entreprise->enregistrer($d);
        $this->journal->enregistrer($auteurId, 'modification_entreprise', 'entreprise', 1, $avant, $d);
        return ['ok' => true, 'message' => 'Informations de l’entreprise enregistrées.'];
    }
}
