<?php

require_once __DIR__ . '/../models/TableauBordDg.php';

/** Assemble les données du tableau de bord du DG à partir de la base. */
class TableauBordDgService
{
    private TableauBordDg $modele;

    public function __construct(TableauBordDg $modele)
    {
        $this->modele = $modele;
    }

    private static function jours($n): string
    {
        $t = rtrim(rtrim(number_format((float) $n, 1, ',', ''), '0'), ',');
        return $t . ((float) $n > 1 ? ' jours' : ' jour');
    }

    private static function periode(string $debut, string $fin): string
    {
        $d = new DateTimeImmutable($debut);
        $f = new DateTimeImmutable($fin);
        return $d == $f ? $d->format('d/m/Y') : $d->format('d/m') . ' – ' . $f->format('d/m/Y');
    }

    /**
     * @param array{annee?:mixed,mois?:mixed,sup_annee?:mixed,sup_mois?:mixed} $f paramètres de la page (valeurs brutes)
     */
    public function donnees(DateTimeImmutable $aujourdhui, array $f): array
    {
        $anneeCourante = (int) $aujourdhui->format('Y');

        // --- Synthèse de paie
        $annees = $this->modele->anneesDePaie();
        if (!in_array($anneeCourante, $annees, true)) {
            array_unshift($annees, $anneeCourante);
        }
        $annee = (int) ($f['annee'] ?? 0);
        if (!in_array($annee, $annees, true)) {
            $annee = $annees[0];
            foreach ($annees as $a) {   // par défaut : l'année la plus récente qui a des fiches
                if ($this->modele->moisDePaie($a)) { $annee = $a; break; }
            }
        }
        $moisDispo = $this->modele->moisDePaie($annee);
        $mois = isset($f['mois']) && $f['mois'] !== '' ? (int) $f['mois'] : ($moisDispo ? max($moisDispo) : 0);
        if ($mois !== 0 && !in_array($mois, $moisDispo, true)) {
            $mois = $moisDispo ? max($moisDispo) : 0;
        }

        $nets = [];
        foreach ($this->modele->netParDepartement($annee, $mois) as $l) {
            $nets[(int) $l['departement_id']] = $l;
        }
        $lignes = [];
        $effectif = 0;
        $net = 0;
        $valide = 0;
        $fiches = 0;
        $validees = 0;
        foreach ($this->modele->departements() as $d) {
            $n = $nets[(int) $d['id']] ?? null;
            $lignes[$d['nom']] = [
                'chef' => $d['chef_nom'] !== null ? $d['chef_prenom'] . ' ' . $d['chef_nom'] : 'Aucun chef désigné',
                'effectif' => (int) $d['effectif'],
                'net' => (int) ($n['net'] ?? 0),
            ];
            $effectif += (int) $d['effectif'];
            $net += (int) ($n['net'] ?? 0);
            $valide += (int) ($n['valide'] ?? 0);
            $fiches += (int) ($n['fiches'] ?? 0);
            $validees += (int) ($n['validees'] ?? 0);
        }

        // --- Supervision : comptes RH et congés RH
        $evts = [];
        $comptesAttente = 0;
        foreach ($this->modele->comptesRh() as $c) {
            $nom = $c['nom'] !== null ? $c['prenom'] . ' ' . $c['nom'] : $c['email'];
            $attente = $c['statut_compte'] === 'en_attente';
            $attente && $comptesAttente++;
            $evts[] = [
                'date' => $c['date_evt'] !== null ? substr($c['date_evt'], 0, 10) : null,
                'objet' => $attente ? 'Activation de compte RH' : ($c['statut_compte'] === 'actif' ? 'Compte RH activé' : 'Compte RH désactivé'),
                'icone' => 'fa-solid fa-user-shield', 'lien' => 'comptes_rh_dg.php', 'cible' => $nom, 'detail' => $c['email'],
                'etat' => $attente ? 'En attente' : ($c['statut_compte'] === 'actif' ? 'Traité' : 'Désactivé'),
                'ton' => $attente ? 'warning' : ($c['statut_compte'] === 'actif' ? 'success' : 'danger'),
                'attente' => $attente,
            ];
        }
        $congesAttente = 0;
        $premierConge = null;
        foreach ($this->modele->congesRh() as $c) {
            $attente = $c['statut'] === 'en_attente_dg';
            if ($attente) {
                $congesAttente++;
                $premierConge ??= ['nom' => $c['prenom'] . ' ' . $c['nom'], 'jours' => self::jours($c['nb_jours'])];
            }
            $evts[] = [
                'date' => substr((string) ($c['date_decision'] ?? $c['date_soumission']), 0, 10),
                'objet' => 'Congé RH', 'icone' => 'fa-regular fa-calendar', 'lien' => 'conges_rh_dg.php',
                'cible' => $c['prenom'] . ' ' . $c['nom'], 'detail' => self::periode($c['date_debut'], $c['date_fin']) . ' • ' . self::jours($c['nb_jours']),
                'etat' => $attente ? 'En attente DG' : ($c['statut'] === 'approuvee' ? 'Validé' : 'Refusé'),
                'ton' => $attente ? 'warning' : ($c['statut'] === 'approuvee' ? 'success' : 'danger'),
                'attente' => $attente,
            ];
        }
        usort($evts, fn ($a, $b) => [(int) $b['attente'], (string) $b['date']] <=> [(int) $a['attente'], (string) $a['date']]);

        $supAnnees = array_values(array_unique(array_merge([$anneeCourante], array_map(fn ($e) => $e['date'] !== null ? (int) substr($e['date'], 0, 4) : $anneeCourante, $evts))));
        rsort($supAnnees);
        $supAnnee = (int) ($f['sup_annee'] ?? $anneeCourante);
        if (!in_array($supAnnee, $supAnnees, true)) {
            $supAnnee = $anneeCourante;
        }
        $supMois = (int) ($f['sup_mois'] ?? 0);
        if ($supMois < 0 || $supMois > 12) {
            $supMois = 0;
        }
        $prefixe = $supMois > 0 ? sprintf('%04d-%02d', $supAnnee, $supMois) : (string) $supAnnee;
        // Une décision en attente est toujours montrée (elle n'a pas de période) ; les autres suivent le filtre.
        $dansPeriode = array_values(array_filter($evts, fn ($e) => $e['attente'] || ($e['date'] !== null && str_starts_with($e['date'], $prefixe))));

        return [
            'annees' => $annees, 'annee' => $annee, 'mois_dispo' => $moisDispo, 'mois' => $mois,
            'synthese' => ['lignes' => $lignes, 'effectif' => $effectif, 'net' => $net, 'valide' => $valide, 'fiches' => $fiches,
                'validees' => $validees, 'nb_mois' => count($moisDispo)],
            'employes_actifs' => $effectif, 'departements' => count($lignes),
            'comptes_attente' => $comptesAttente, 'conges_attente' => $congesAttente, 'premier_conge' => $premierConge,
            'sup_annees' => $supAnnees, 'sup_annee' => $supAnnee, 'sup_mois' => $supMois,
            'supervisions' => $dansPeriode,
        ];
    }
}
