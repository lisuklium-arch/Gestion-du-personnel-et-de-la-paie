<?php

/**
 * Stockage des justificatifs d'avance : storage/justificatifs/avances/ (hors zone publique).
 * PDF, JPG ou PNG, 5 Mo maximum, type contrôlé sur le contenu du fichier.
 */
class AvanceJustificatifStorage
{
    public const TAILLE_MAX = 5 * 1024 * 1024;
    private const TYPES = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'];

    private string $dossier;
    private bool $exigerUploadHttp;

    public function __construct(?string $racineProjet = null, bool $exigerUploadHttp = true)
    {
        $this->dossier = ($racineProjet ?? dirname(__DIR__)) . '/storage/justificatifs/avances';
        $this->exigerUploadHttp = $exigerUploadHttp;
    }

    /**
     * Contrôle un fichier reçu sans le déplacer.
     * @return array|null null si aucun fichier n'a été envoyé, sinon ['tmp','nom','mime','ext','taille'].
     * @throws RuntimeException message affichable à l'employé
     */
    public function controler(array $fichier): ?array
    {
        $erreur = $fichier['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($erreur === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        if ($erreur === UPLOAD_ERR_INI_SIZE || $erreur === UPLOAD_ERR_FORM_SIZE) {
            throw new RuntimeException('Justificatif trop volumineux (5 Mo maximum).');
        }
        if ($erreur !== UPLOAD_ERR_OK) {
            throw new RuntimeException('Le téléversement du justificatif a échoué. Réessayez.');
        }
        $tmp = (string) ($fichier['tmp_name'] ?? '');
        if ($tmp === '' || ($this->exigerUploadHttp && !is_uploaded_file($tmp)) || !is_file($tmp)) {
            throw new RuntimeException('Fichier reçu invalide.');
        }
        $taille = (int) filesize($tmp);
        if ($taille <= 0) {
            throw new RuntimeException('Le justificatif est vide.');
        }
        if ($taille > self::TAILLE_MAX) {
            throw new RuntimeException('Justificatif trop volumineux (5 Mo maximum).');
        }
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp) ?: '';
        if (!isset(self::TYPES[$mime])) {
            throw new RuntimeException('Format non accepté : PDF, JPG ou PNG uniquement.');
        }
        $nom = trim(preg_replace('/[\x00-\x1f\x7f\/\\\\]/', '', (string) ($fichier['name'] ?? 'justificatif')));
        return [
            'tmp' => $tmp,
            'nom' => mb_substr($nom !== '' ? $nom : 'justificatif', 0, 255),
            'mime' => $mime,
            'ext' => self::TYPES[$mime],
            'taille' => $taille,
        ];
    }

    /** Déplace un fichier contrôlé. Retourne le chemin relatif (justificatifs/avances/12_ab12.pdf). */
    public function enregistrer(array $controle, int $avanceId): string
    {
        if (!is_dir($this->dossier) && !mkdir($this->dossier, 0750, true) && !is_dir($this->dossier)) {
            throw new RuntimeException('Impossible de créer le dossier de stockage.');
        }
        $nom = $avanceId . '_' . bin2hex(random_bytes(8)) . '.' . $controle['ext'];
        $cible = $this->dossier . '/' . $nom;
        $ok = $this->exigerUploadHttp ? move_uploaded_file($controle['tmp'], $cible) : copy($controle['tmp'], $cible);
        if (!$ok) {
            throw new RuntimeException('Enregistrement du justificatif impossible.');
        }
        @chmod($cible, 0640);
        return 'justificatifs/avances/' . $nom;
    }

    /** Chemin absolu sécurisé d'un justificatif d'avance, ou null s'il est hors zone ou absent. */
    public function cheminAbsolu(string $relatif): ?string
    {
        $relatif = str_replace('\\', '/', $relatif);
        if (!preg_match('#^justificatifs/avances/[A-Za-z0-9._-]+$#', $relatif)) {
            return null;
        }
        $base = realpath($this->dossier);
        $reel = realpath(dirname($this->dossier, 2) . '/' . $relatif);
        if ($base === false || $reel === false || !is_file($reel) || !str_starts_with($reel, $base . DIRECTORY_SEPARATOR)) {
            return null;
        }
        return $reel;
    }

    public function supprimer(string $relatif): void
    {
        if (preg_match('#^justificatifs/avances/[A-Za-z0-9._-]+$#', $relatif)) {
            @unlink(dirname($this->dossier, 2) . '/' . $relatif);
        }
    }
}
