<?php

/** Informations de l'entreprise : une seule ligne (id = 1). SQL uniquement. */
class Entreprise
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function obtenir(): ?array
    {
        $ligne = $this->pdo->query(
            'SELECT nom, raison_sociale, adresse, code_postal, ville, siret, date_modification FROM entreprise WHERE id = 1'
        )->fetch();
        return $ligne === false ? null : $ligne;
    }

    public function enregistrer(array $d): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO entreprise (id, nom, raison_sociale, adresse, code_postal, ville, siret)
             VALUES (1, :nom, :rs, :adresse, :cp, :ville, :siret)
             ON DUPLICATE KEY UPDATE nom = VALUES(nom), raison_sociale = VALUES(raison_sociale),
                adresse = VALUES(adresse), code_postal = VALUES(code_postal),
                ville = VALUES(ville), siret = VALUES(siret)'
        );
        $stmt->execute([
            ':nom' => $d['nom'], ':rs' => $d['raison_sociale'], ':adresse' => $d['adresse'],
            ':cp' => $d['code_postal'], ':ville' => $d['ville'], ':siret' => $d['siret'],
        ]);
    }
}
