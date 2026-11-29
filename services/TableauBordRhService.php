<?php

require_once __DIR__ . '/../models/TableauBordRh.php';
require_once __DIR__ . '/../models/Paie.php';
require_once __DIR__ . '/PaieService.php';

/** Assemble les données du tableau de bord RH à partir de la base. */
class TableauBordRhService
{
    public const TYPES = [
        'conges' => ['Congés', 'congés'],
        'avances' => ['Avances', 'avances'],
        'modifications' => ['Modifications', 'modifications'],
        'attestations' => ['Attestations', 'attestations'],
    ];
    public const JOURS_ECHEANCE = 30;
    public const NB_PRIORITAIRES = 6;

    private TableauBordRh $tableau;
    private Paie $paie;

    public function __construct(TableauBordRh $tableau, Paie $paie)
    {
        $this->tableau = $tableau;
        $this->paie = $paie;
    }

    public function donnees(DateTimeImmutable $aujourdhui): array
    {
        $parType = [];
        foreach ($this->tableau->demandesEnAttente() as $type => $n) {
            $parType[$type] = ['libelle' => self::TYPES[$type][0], 'pluriel' => self::TYPES[$type][1], 'nombre' => $n];
        }

        $prioritaires = $this->tableau->plusAnciennes(self::NB_PRIORITAIRES);
        usort($prioritaires, fn (array $a, array $b) => [$a['date'], $a['id']] <=> [$b['date'], $b['id']]);
        $prioritaires = array_slice($prioritaires, 0, self::NB_PRIORITAIRES);

        $contrats = $this->tableau->contratsAEcheance($aujourdhui->format('Y-m-d'), $aujourdhui->modify('+' . self::JOURS_ECHEANCE . ' days')->format('Y-m-d'));
        $jours = [];
        foreach ($contrats as &$c) {
            $c['jours_restants'] = (int) $aujourdhui->diff(new DateTimeImmutable($c['date_fin']))->days;
        }
        unset($c);

        $paie = null;
        if (($m = $this->tableau->dernierMoisPaie()) !== null) {
            $c = $this->paie->compteurs($m[0], $m[1]);
            $nb = fn (string $s): int => (int) ($c[$s]['nb'] ?? 0);
            $total = array_sum(array_column($c, 'nb'));
            $publiees = $nb('validee') + $nb('archivee');
            $paie = [
                'annee' => $m[0], 'mois' => $m[1], 'libelle' => PaieService::libelleMois($m[0], $m[1]),
                'total' => $total, 'publiees' => $publiees, 'brouillons' => $nb('brouillon') + $nb('verifiee'),
                'net' => array_sum(array_column($c, 'net')),
                'pourcent' => $total > 0 ? (int) round($publiees / $total * 100) : 0,
                'cloture' => $this->paie->cloture($m[0], $m[1]) !== null,
            ];
        }

        return [
            'employes_actifs' => $this->tableau->employesActifs(),
            'departements' => $this->tableau->departements(),
            'par_type' => $parType,
            'total_demandes' => array_sum(array_column($parType, 'nombre')),
            'prioritaires' => $prioritaires,
            'contrats' => $contrats,
            'paie' => $paie,
        ];
    }
}
