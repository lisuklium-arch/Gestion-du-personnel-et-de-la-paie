<?php

/**
 * Générateur PDF minimal, sans dépendance (polices standard Helvetica, encodage WinAnsi).
 * Coordonnées en points depuis le coin HAUT-gauche de la page A4 (595,28 × 841,89).
 */
class PdfSimple
{
    public const LARGEUR = 595.28;
    public const HAUTEUR = 841.89;

    /** Largeurs Helvetica (ASCII 32..126, millièmes d'em). */
    private const W_REG = [278,278,355,556,556,889,667,191,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,278,278,584,584,584,556,1015,667,667,722,722,667,611,778,722,278,500,667,556,833,722,778,667,778,722,667,611,722,667,944,667,667,611,278,278,278,469,556,333,556,556,500,556,556,278,556,556,222,222,500,222,833,556,556,556,556,333,500,278,556,500,722,500,500,500,334,260,334,584];
    /** Largeurs Helvetica-Bold. */
    private const W_BOLD = [278,333,474,556,556,889,722,238,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,333,333,584,584,584,611,975,722,722,722,722,667,611,778,722,278,556,722,611,833,722,778,667,778,722,667,611,722,667,944,667,667,611,333,278,333,584,556,333,556,611,556,611,556,333,611,611,278,278,556,278,889,611,611,611,611,389,556,333,611,556,778,556,556,500,389,280,389,584];

    /** @var list<string> */
    private array $pages = [];
    private string $flux = '';
    private bool $ouverte = false;

    public function page(): void
    {
        $this->fermer();
        $this->flux = '';
        $this->ouverte = true;
    }

    private function fermer(): void
    {
        if ($this->ouverte) {
            $this->pages[] = $this->flux;
            $this->ouverte = false;
        }
    }

    private static function num(float $v): string
    {
        return rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.') ?: '0';
    }

    /** Couleur RGB 0-255 → opérateur PDF. */
    private static function rgb(array $c): string
    {
        return self::num($c[0] / 255) . ' ' . self::num($c[1] / 255) . ' ' . self::num($c[2] / 255);
    }

    /** Texte UTF-8 → octets CP1252 ; les caractères hors table deviennent « ? ». */
    public static function encoder(string $t): string
    {
        $t = str_replace(["\u{202F}", "\u{2009}"], "\u{00A0}", $t);
        $r = @iconv('UTF-8', 'CP1252//TRANSLIT//IGNORE', $t);
        return $r === false ? '' : $r;
    }

    public static function largeurTexte(string $texte, float $taille, bool $gras = false): float
    {
        $w = $gras ? self::W_BOLD : self::W_REG;
        $total = 0;
        $o = self::encoder($texte);
        for ($i = 0, $n = strlen($o); $i < $n; $i++) {
            $c = ord($o[$i]);
            if ($c >= 32 && $c <= 126) {
                $total += $w[$c - 32];
            } elseif ($c === 160) {
                $total += 278;
            } else {
                $total += $gras ? 611 : 556;
            }
        }
        return $total * $taille / 1000;
    }

    /** Tronque avec « … » pour tenir dans $largeur. */
    public static function ajuster(string $texte, float $largeur, float $taille, bool $gras = false): string
    {
        if (self::largeurTexte($texte, $taille, $gras) <= $largeur) {
            return $texte;
        }
        while ($texte !== '' && self::largeurTexte($texte . '...', $taille, $gras) > $largeur) {
            $texte = mb_substr($texte, 0, -1);
        }
        return $texte . '...';
    }

    /** $align : 'L', 'R' ou 'C' dans la largeur $largeur. $y = ligne de base mesurée depuis le haut. */
    public function texte(float $x, float $y, string $texte, float $taille = 9, bool $gras = false, string $align = 'L', float $largeur = 0, array $couleur = [27, 31, 36]): void
    {
        if ($texte === '') {
            return;
        }
        if ($largeur > 0) {
            $texte = self::ajuster($texte, $largeur, $taille, $gras);
            $lt = self::largeurTexte($texte, $taille, $gras);
            if ($align === 'R') {
                $x += $largeur - $lt;
            } elseif ($align === 'C') {
                $x += ($largeur - $lt) / 2;
            }
        }
        $o = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], self::encoder($texte));
        $this->flux .= 'BT /' . ($gras ? 'F2' : 'F1') . ' ' . self::num($taille) . ' Tf ' . self::rgb($couleur) . ' rg '
            . self::num($x) . ' ' . self::num(self::HAUTEUR - $y) . ' Td (' . $o . ") Tj ET\n";
    }

    public function rect(float $x, float $y, float $l, float $h, ?array $remplissage = null, bool $contour = true, float $epaisseur = 0.6): void
    {
        $yy = self::HAUTEUR - $y - $h;
        $op = '';
        if ($remplissage !== null) {
            $op .= self::rgb($remplissage) . ' rg ';
        }
        $op .= '0 0 0 RG ' . self::num($epaisseur) . ' w ';
        $op .= self::num($x) . ' ' . self::num($yy) . ' ' . self::num($l) . ' ' . self::num($h) . ' re ';
        $op .= $remplissage !== null ? ($contour ? 'B' : 'f') : ($contour ? 'S' : 'n');
        $this->flux .= $op . "\n";
    }

    public function ligne(float $x1, float $y1, float $x2, float $y2, float $epaisseur = 0.5, array $couleur = [27, 31, 36]): void
    {
        $this->flux .= self::rgb($couleur) . ' RG ' . self::num($epaisseur) . ' w '
            . self::num($x1) . ' ' . self::num(self::HAUTEUR - $y1) . ' m '
            . self::num($x2) . ' ' . self::num(self::HAUTEUR - $y2) . " l S\n";
    }

    public function sortie(string $titre = ''): string
    {
        $this->fermer();
        $objets = [];
        $objets[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $n = count($this->pages);
        $kids = [];
        for ($i = 0; $i < $n; $i++) {
            $kids[] = (5 + $i * 2) . ' 0 R';
        }
        $objets[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . $n . ' >>';
        $objets[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objets[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        foreach ($this->pages as $i => $flux) {
            $idPage = 5 + $i * 2;
            $idFlux = $idPage + 1;
            $objets[$idPage] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' . self::num(self::LARGEUR) . ' ' . self::num(self::HAUTEUR)
                . '] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents ' . $idFlux . ' 0 R >>';
            $comp = function_exists('gzcompress') ? gzcompress($flux, 6) : false;
            $objets[$idFlux] = $comp !== false
                ? '<< /Length ' . strlen($comp) . " /Filter /FlateDecode >>\nstream\n" . $comp . "\nendstream"
                : '<< /Length ' . strlen($flux) . " >>\nstream\n" . $flux . "\nendstream";
        }
        $idInfo = 5 + $n * 2;
        $objets[$idInfo] = '<< /Title (' . str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], self::encoder($titre)) . ') /Producer (PerPay) >>';

        $pdf = "%PDF-1.4\n";
        $offsets = [];
        ksort($objets);
        foreach ($objets as $id => $contenu) {
            $offsets[$id] = strlen($pdf);
            $pdf .= $id . " 0 obj\n" . $contenu . "\nendobj\n";
        }
        $xref = strlen($pdf);
        $max = max(array_keys($objets));
        $pdf .= "xref\n0 " . ($max + 1) . "\n0000000000 65535 f \n";
        for ($i = 1; $i <= $max; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $pdf .= "trailer\n<< /Size " . ($max + 1) . ' /Root 1 0 R /Info ' . $idInfo . " 0 R >>\nstartxref\n" . $xref . "\n%%EOF\n";
        return $pdf;
    }
}
