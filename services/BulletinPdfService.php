<?php

require_once __DIR__ . '/PdfSimple.php';

/** Dessine le bulletin de paie en PDF (mêmes blocs que la page HTML : société, salarié, jours du mois, tableau, cumuls, net). */
class BulletinPdfService
{
    private const GRIS = [238, 241, 245];
    private const GRIS_FONCE = [91, 101, 114];
    private const JOUR_GRIS = [243, 244, 246];
    private const COULEURS_JOUR = [
        'A' => [[253, 232, 230], [180, 35, 24]],
        'J' => [[254, 240, 199], [181, 71, 8]],
        'C' => [[224, 236, 255], [23, 92, 211]],
        'T' => [null, [6, 118, 71]],
    ];
    private const SEMAINE = ['', 'Lun', 'Mar', 'Mer', 'Jeu', 'Ven', 'Sam', 'Dim'];

    private static function n($v): string
    {
        return str_replace(',', "\u{00A0}", number_format((int) $v));
    }

    private static function j($v): string
    {
        $t = rtrim(rtrim(number_format((float) $v, 1, ',', ''), '0'), ',');
        return $t === '' ? '0' : $t;
    }

    /** @param array $b résultat de PaieService::bulletin() ; @param array|null $e informations de l'entreprise */
    public function generer(array $b, ?array $e): string
    {
        $f = $b['fiche'];
        $pdf = new PdfSimple();
        $pdf->page();
        $M = 28.0;
        $W = PdfSimple::LARGEUR - 2 * $M;
        $dernier = (int) (new DateTime(sprintf('%04d-%02d-01', $f['annee'], $f['mois'])))->format('t');

        // --- En-tête : société à gauche, titre à droite
        $e = $e ?? [];
        $y = 40;
        if (!empty($e['nom'])) {
            $pdf->texte($M, $y, mb_strtoupper($e['nom']), 11, true, 'L', 250);
            $y += 13;
            if (!empty($e['raison_sociale']) && $e['raison_sociale'] !== $e['nom']) {
                $pdf->texte($M, $y, $e['raison_sociale'], 9, false, 'L', 250);
                $y += 11;
            }
            $pdf->texte($M, $y, (string) ($e['adresse'] ?? ''), 9, false, 'L', 250);
            $y += 11;
            $pdf->texte($M, $y, trim(($e['code_postal'] ?? '') . ' ' . ($e['ville'] ?? '')), 9, false, 'L', 250);
            $y += 11;
            if (!empty($e['siret'])) {
                $pdf->texte($M, $y, 'Siret : ' . $e['siret'], 9, false, 'L', 250);
            }
        } else {
            $pdf->texte($M, $y, 'ENTREPRISE NON RENSEIGNEE', 11, true);
        }
        $bx = 310.0;
        $bw = $M + $W - $bx;
        $pdf->rect($bx, 28, $bw, 50, null, true, 1.4);
        $pdf->texte($bx, 45, 'BULLETIN DE PAIE', 13, true, 'C', $bw);
        $pdf->texte($bx, 59, sprintf('Du 01/%02d/%04d au %02d/%02d/%04d', $f['mois'], $f['annee'], $dernier, $f['mois'], $f['annee']), 9.5, false, 'C', $bw);
        $pdf->texte($bx, 71, $b['reference'], 8.5, false, 'C', $bw, self::GRIS_FONCE);

        if (in_array($f['statut'], ['brouillon', 'verifiee'], true)) {
            $pdf->texte($M, 20, 'DOCUMENT PROVISOIRE - ' . ($f['statut'] === 'brouillon' ? 'brouillon non vérifié' : 'en attente de validation'), 8, true, 'L', 300, [181, 71, 8]);
        }

        // --- Bloc salarié
        $sy = 92.0;
        $pdf->rect($M, $sy, $W, 50);
        $col = $W / 3;
        $champs = [
            ['Salarié', mb_strtoupper($f['nom']) . ' ' . $f['prenom']],
            ['Matricule', $f['matricule']],
            ["Date d'entrée", (new DateTime($f['date_embauche']))->format('d/m/Y')],
            ['Emploi', $f['poste']],
            ['Département', $f['departement']],
            ['Contrat', $f['contrat_type'] . ' - ' . rtrim(rtrim(number_format((float) $f['heures_mensuelles'], 2, ',', ''), '0'), ',') . ' h/mois'],
        ];
        foreach ($champs as $i => [$lib, $val]) {
            $cx = $M + 8 + ($i % 3) * $col;
            $cy = $sy + 11 + intdiv($i, 3) * 23;
            $pdf->texte($cx, $cy, mb_strtoupper($lib), 6.5, true, 'L', $col - 12, self::GRIS_FONCE);
            $pdf->texte($cx, $cy + 10, (string) $val, 9, false, 'L', $col - 14);
        }

        // --- Colonne de gauche : jours du mois
        $top = 156.0;
        $lw = 108.0;
        $rowH = 11.0;
        $pdf->rect($M, $top, $lw, 14, self::GRIS);
        $pdf->texte($M, $top + 10, 'JOURS DU MOIS', 7.5, true, 'C', $lw);
        $yj = $top + 14;
        for ($d = 1; $d <= $dernier; $d++) {
            $code = $b['jours'][$d] ?? ($b['jours'][(string) $d] ?? 'N');
            $sem = self::SEMAINE[(int) (new DateTime(sprintf('%04d-%02d-%02d', $f['annee'], $f['mois'], $d)))->format('N')];
            $grise = in_array($code, ['W', 'F', 'N'], true);
            [$fond, $encre] = self::COULEURS_JOUR[$code] ?? [null, self::GRIS_FONCE];
            if ($grise) {
                $pdf->rect($M, $yj, $lw, $rowH, self::JOUR_GRIS, false);
            } elseif ($fond !== null) {
                $pdf->rect($M + $lw - 26, $yj, 26, $rowH, $fond, false);
            }
            $pdf->texte($M + 5, $yj + 8, sprintf('%02d %s', $d, $sem), 7.5, false, 'L', 70, $grise ? [123, 132, 145] : [27, 31, 36]);
            if (!$grise) {
                $pdf->texte($M + $lw - 26, $yj + 8, $code, 7.5, true, 'C', 26, $encre);
            }
            $pdf->ligne($M, $yj + $rowH, $M + $lw, $yj + $rowH, 0.2, [195, 201, 210]);
            $yj += $rowH;
        }
        $bas = $top + 14 + 31 * $rowH; // hauteur fixe : 31 lignes
        $pdf->rect($M, $top, $lw, $bas - $top, null, true);
        $pdf->ligne($M + $lw - 26, $top + 14, $M + $lw - 26, $top + 14 + $dernier * $rowH, 0.3, [195, 201, 210]);

        $ry = $bas + 14;
        $pdf->rect($M, $bas, $lw, 90);
        foreach ([
            ['Jours ouvrables', self::j($f['jours_ouvrables'])],
            ['Travaillés', self::j($f['jours_travailles'])],
            ['Absences', self::j($f['jours_absence'])],
            ['Abs. justifiées', self::j($f['jours_absence_justifiee'])],
            ['Congés', self::j($f['jours_conge'])],
        ] as [$lib, $val]) {
            $pdf->texte($M + 5, $ry - 2, $lib, 7.5, false, 'L', 72);
            $pdf->texte($M + 5, $ry - 2, $val, 7.5, true, 'R', $lw - 10);
            $ry += 11;
        }
        $pdf->texte($M + 5, $bas + 76, 'T travaillé  -  A absence', 6.5, false, 'L', $lw - 8, self::GRIS_FONCE);
        $pdf->texte($M + 5, $bas + 84, 'J justifiée  -  C congé', 6.5, false, 'L', $lw - 8, self::GRIS_FONCE);

        // --- Tableau principal
        $tx = $M + $lw + 10;
        $tw = $M + $W - $tx;
        $cols = [170.0, 44.0, 34.0, 58.0, 58.0, 0.0];
        $cols[5] = $tw - array_sum($cols);
        $titres = ['LIBELLÉ', 'BASE', 'TAUX', 'À RETENIR', 'À PAYER', 'EMPLOYEUR'];
        $pdf->rect($tx, $top, $tw, 14, self::GRIS);
        $cx = $tx;
        foreach ($cols as $i => $cw) {
            $pdf->texte($cx + 3, $top + 10, $titres[$i], 7, true, $i === 0 ? 'L' : 'R', $cw - 6);
            $cx += $cw;
        }
        $pdf->rect($tx, $top, $tw, $bas - $top);
        $cx = $tx;
        foreach (array_slice($cols, 0, 5) as $cw) {
            $cx += $cw;
            $pdf->ligne($cx, $top, $cx, $bas, 0.4);
        }
        $pdf->ligne($tx, $top + 14, $tx + $tw, $top + 14, 0.8);

        $ligneY = $top + 14 + 11.0;
        $rangee = function (array $cells, bool $gras = false) use ($pdf, &$ligneY, $tx, $cols): void {
            $cx = $tx;
            foreach ($cols as $i => $cw) {
                $pdf->texte($cx + 3, $ligneY, (string) ($cells[$i] ?? ''), 8, $gras, $i === 0 ? 'L' : 'R', $cw - 6);
                $cx += $cw;
            }
            $ligneY += 13;
        };
        $limite = $bas - 34;
        $rangee(['Salaire de base', self::j($f['jours_ouvrables']) . ' j', '', '', self::n($f['salaire_base']), '']);
        foreach ($b['gains'] as $l) {
            if ($ligneY > $limite) { break; }
            $rangee([$l['libelle'], self::baseTexte($l), self::tauxTexte($l), '', self::n($l['montant']), '']);
        }
        $pdf->ligne($tx, $ligneY - 9, $tx + $tw, $ligneY - 9, 0.5);
        $rangee(['Salaire brut', '', '', '', self::n($f['salaire_brut']), ''], true);
        $ligneY += 4;
        foreach ($b['retenues'] as $l) {
            if ($ligneY > $limite) { break; }
            $lib = $l['libelle'] . ($l['justification'] ? ' (' . $l['justification'] . ')' : '');
            $rangee([$lib, self::baseTexte($l), self::tauxTexte($l), self::n($l['montant']), '', $l['montant_employeur'] !== null ? self::n($l['montant_employeur']) : '']);
        }
        // Ligne de total, fixée en bas du tableau
        $pdf->rect($tx, $bas - 20, $tw, 20, self::GRIS);
        $ligneY = $bas - 7;
        $rangee(['TOTAL', '', '', self::n($f['total_retenues']), self::n($f['salaire_brut']), self::n($f['cotisations_employeur'])], true);

        // --- Cumuls et congés
        $by = $bas + 10;
        $c = $b['cumuls'];
        $bw2 = ($tw - 10) / 2;
        $blocs = [
            ['CUMULS ' . $f['annee'], [
                ['Salaire brut', self::n($c['brut'] ?? 0)],
                ['Heures supplémentaires', self::n($c['hs'] ?? 0)],
                ['Retenues', self::n($c['retenues'] ?? 0)],
                ['Net payé', self::n($c['net'] ?? 0)],
            ]],
            ['CONGÉS PAYÉS', [
                ['Acquis ' . $f['annee'], self::j($b['solde']['acquis']) . ' j'],
                ['Pris', self::j($b['solde']['pris']) . ' j'],
                ['Solde', self::j((float) $b['solde']['acquis'] - (float) $b['solde']['pris']) . ' j'],
                ['Absences cumulées', self::j($c['absences'] ?? 0) . ' j'],
            ]],
        ];
        foreach ($blocs as $i => [$titre, $lignes]) {
            $bx2 = $tx + $i * ($bw2 + 10);
            $pdf->rect($bx2, $by, $bw2, 62);
            $pdf->texte($bx2 + 6, $by + 11, $titre, 7, true);
            $yy = $by + 24;
            foreach ($lignes as [$lib, $val]) {
                $pdf->texte($bx2 + 6, $yy, $lib, 8, false, 'L', $bw2 - 80);
                $pdf->texte($bx2 + 6, $yy, $val, 8, true, 'R', $bw2 - 12);
                $yy += 9.5;
            }
        }

        // --- Net à payer
        $ny = $by + 62 + 10;
        $pdf->rect($tx, $ny, $tw, 32, null, true, 1.6);
        $pdf->texte($tx + 10, $ny + 21, 'NET À PAYER', 12, true);
        $pdf->texte($tx, $ny + 21, self::n($f['salaire_net']) . ' FCFA', 14, true, 'R', $tw - 10);

        $pied = 'Montants en FCFA.';
        if (in_array($f['statut'], ['validee', 'archivee'], true) && !empty($f['date_validation'])) {
            $pied .= ' Bulletin validé le ' . (new DateTime($f['date_validation']))->format('d/m/Y') . '.';
        }
        $pdf->texte($tx, $ny + 46, $pied . ' À conserver sans limitation de durée.', 7.5, false, 'L', $tw, self::GRIS_FONCE);

        return $pdf->sortie('Bulletin de paie ' . $b['periode'] . ' - ' . $f['prenom'] . ' ' . $f['nom']);
    }

    private static function baseTexte(array $l): string
    {
        if ($l['base_calcul'] === null) {
            return '';
        }
        $v = (float) $l['base_calcul'];
        if (str_starts_with($l['libelle'], 'Heures')) {
            return rtrim(rtrim(number_format($v, 2, ',', ''), '0'), ',') . ' h';
        }
        if (str_starts_with($l['libelle'], 'Retenue pour absence')) {
            return rtrim(rtrim(number_format($v, 2, ',', ''), '0'), ',') . ' j';
        }
        return self::n($v);
    }

    private static function tauxTexte(array $l): string
    {
        return $l['taux'] === null ? '' : rtrim(rtrim(number_format((float) $l['taux'], 2, ',', ''), '0'), ',') . ' %';
    }
}
