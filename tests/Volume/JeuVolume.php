<?php

declare(strict_types=1);

namespace App\Tests\Volume;

use App\Referentiel\Entity\Commodite;
use App\Referentiel\Entity\TypeLocal;
use App\Referentiel\TypeValeur;
use App\Tests\JeuRecherche;

/** 10 000 établissements remplis et localisés. */
trait JeuVolume
{
    use JeuRecherche;

    protected function remplir(): void
    {
        $this->creerListes();
        $this->creerNiveaux();
        $this->multiplier();
    }

    /** Une fois les listes créées. */
    protected function multiplier(): void
    {
        // Autant de questions et de locaux que dans les listes livrées.
        for ($i = 1; $i <= 25; ++$i) {
            $this->em()->persist(new Commodite("C$i", "Commodité $i", null, TypeValeur::Booleen));
            $this->em()->persist(new TypeLocal(1 === $i ? 'INFIRMERIE' : (2 === $i ? 'ATELIER' : "L$i"), "Local $i", null));
        }
        $this->em()->flush();
        $modele = $this->creerFiche('GENERAL/PRIVE_LAIC', 'Modèle', 'YAOUNDE_1')->getId();
        $base = $this->em()->getConnection();
        $colonnes = $base->fetchFirstColumn("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'etablissement' AND COLUMN_NAME NOT IN ('id', 'nom', 'matricule', 'numero_ordre', 'latitude_courante', 'longitude_courante') AND EXTRA NOT LIKE '%GENERATED%'");
        $liste = implode(', ', array_map(strval(...), array_filter($colonnes, is_string(...))));
        foreach ([
            "INSERT INTO etablissement (nom, matricule, latitude_courante, longitude_courante, $liste) SELECT CONCAT('Collège numéro ', n.seq), CONCAT('2FA1PJ126', n.seq), 2 + MOD(n.seq * 7, 1000) / 100, 9 + MOD(n.seq * 13, 700) / 100, $liste FROM etablissement JOIN seq_1_to_10000 n WHERE id = $modele",
            'INSERT INTO etablissement_commodite (etablissement_id, commodite_id, valeur_bool) SELECT e.id, c.id, MOD(e.id + c.id, 3) = 0 FROM etablissement e JOIN commodite c WHERE MOD(e.id, 4) = 0 OR MOD(e.id + c.id, 2) = 0',
            'INSERT INTO etablissement_local (etablissement_id, type_local_id, nombre) SELECT e.id, t.id, MOD(e.id, 4) FROM etablissement e JOIN type_local t WHERE MOD(e.id + t.id, 2) = 0',
            "INSERT INTO classe_ouverte (etablissement_id, niveau_id, specialite_id) SELECT e.id, n.id, IF(n.code LIKE 'T\\_%', (SELECT MIN(s.id) + MOD(e.id, 4) FROM specialite s), NULL) FROM etablissement e JOIN niveau n",
            "INSERT INTO acte (etablissement_id, type_acte_id, direction_saisie_id, reference, date_acte, applique) SELECT e.id, t.id, e.direction_courante_id, CONCAT('N ', e.id), DATE_ADD('1990-01-01', INTERVAL MOD(e.id * 17, 12000) DAY), 0 FROM etablissement e JOIN type_acte t WHERE t.code IN ('CREATION', 'OUVERTURE')",
            "INSERT INTO chef_etablissement (etablissement_id, nom, date_prise_fonction) SELECT e.id, CONCAT('Chef ', n.seq, ' ', e.id), DATE_ADD('2015-01-01', INTERVAL n.seq YEAR) FROM etablissement e JOIN seq_1_to_3 n WHERE MOD(e.id, 5) <> 0",
        ] as $sql) {
            $base->executeStatement($sql);
        }
        $this->em()->clear();
    }
}
