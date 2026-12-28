<?php

declare(strict_types=1);

namespace App\Tests\Volume;

use App\Geographie\Dto\DemandeProximite;
use App\Geographie\Proximite\Centre;
use App\Geographie\Proximite\PresentationVoisins;
use App\Geographie\Proximite\RechercheVoisins;
use App\Geographie\Proximite\TypeCentre;
use App\Referentiel\Entity\Commodite;
use App\Referentiel\Entity\TypeLocal;
use App\Referentiel\TypeValeur;
use App\Tests\ApiTestCase;
use App\Tests\JeuRecherche;
use App\Utilisateur\Role;

/** US-091, CA : une recherche en moins d'une seconde sur 10 000 établissements remplis ; proximité (US-096). Hors de « composer test ». */
final class RechercheVolumeTest extends ApiTestCase
{
    use JeuRecherche;

    private const float SECONDES_MAXIMUM = 1.0;

    public function testDixMilleEtablissements(): void
    {
        $this->remplir();
        $f = self::filtre(...);
        $trop = [];
        foreach ([Role::SuperAdmin->value => [], Role::Agent->value => ['DESG/PRIVE', 'DEN//NORMAL_GENERAL']] as $role => $lignes) {
            $this->agir(Role::from($role), ...$lignes);
            foreach ([
                'sans filtre' => [null, []],
                'dernière page' => [null, ['page' => 400]],
                'mots' => [null, ['recherche' => 'numéro 9999']],
                'liste' => [$f('REGION', 'parmi', ['CENTRE']), ['tri' => 'ORDRE']],
                'infirmerie et aire de jeu' => [self::groupe('ET', $f('LOCAL_INFIRMERIE', 'oui'), $f('COMMODITE_C1', 'oui')), []],
                'couture' => [self::groupe('OU', $f('SPECIALITE', 'un', ['COMPTA']), $f('ATELIER_SPECIALITE', 'un', ['COMPTA'])), []],
                'dates' => [$f('DATE_OUVERTURE', 'entre', ['de' => '2010-01-01', 'a' => '2015-01-01']), ['tri' => 'DATE_OUVERTURE']],
                'sans chef' => [$f('SANS_CHEF', 'oui'), ['tri' => 'CHEF_NOM']],
                'doublons' => [$f('DOUBLON_SUSPECTE', 'oui'), []],
                'à compléter' => [$f('A_COMPLETER', 'oui'), []],
                'complétude' => [$f('COMPLETUDE', 'maximum', 40), []],
                'complétude triée' => [null, ['tri' => 'COMPLETUDE', 'colonnes' => ['NOM', 'COMPLETUDE']]],
                'champs manquants' => [$f('CHAMPS_MANQUANTS', 'tous', ['CHEF', 'COMMODITES']), []],
                'rayon' => [$f('LIEU', 'rayon', ['latitude' => 5.0, 'longitude' => 11.5, 'rayon_m' => 50_000]), []],
            ] as $nom => [$filtre, $autres]) {
                $debut = hrtime(true);
                $this->rechercher($filtre, $autres);
                $duree = (hrtime(true) - $debut) / 1e9;
                fwrite(\STDERR, \sprintf("\n%-12s %-28s %5d ms %6d lignes", $role, $nom, $duree * 1000, is_numeric($this->lu('total')) ? $this->lu('total') : 0));
                if ($duree >= self::SECONDES_MAXIMUM) {
                    $trop[] = "$role $nom";
                }
            }
            // Le plus chargé d'abord : tout le pays, puis une région, puis une ville.
            foreach ([[1.6, 13.1, 8.4, 16.3, 6], [3.0, 6.0, 10.0, 13.0, 9], [3.7, 4.0, 11.3, 11.7, 13]] as [$sud, $nord, $ouest, $est, $zoom]) {
                $debut = hrtime(true);
                $this->envoyer('POST', self::ADRESSE.'/carte', ['sud' => $sud, 'nord' => $nord, 'ouest' => $ouest, 'est' => $est, 'zoom' => $zoom]);
                $duree = (hrtime(true) - $debut) / 1e9;
                self::assertResponseIsSuccessful();
                fwrite(\STDERR, \sprintf("\n%-12s carte, zoom %-16d %5d ms", $role, $zoom, $duree * 1000));
                if ($duree >= self::SECONDES_MAXIMUM) {
                    $trop[] = "$role carte $zoom";
                }
            }
        }
        self::assertSame([], $trop);

        // docs/13 §8 : rayon de 50 km en moins de 500 ms. La recherche seule : ici, sans les caches de la production,
        // le démarrage de l'application compte pour 400 ms dans chaque appel.
        $compte = $this->agir(Role::Agent, 'DESG/PRIVE', 'DEN//NORMAL_GENERAL');
        $recherche = self::getContainer()->get(RechercheVoisins::class);
        $presentation = self::getContainer()->get(PresentationVoisins::class);
        foreach (['centre du pays' => [5.0, 11.5], 'au bord' => [2.0, 9.0]] as $nom => [$latitude, $longitude]) {
            $debut = hrtime(true);
            $trouve = $presentation->presenter($recherche->chercher(new Centre(TypeCentre::Point, $latitude, $longitude), 50_000, new DemandeProximite(TypeCentre::Point), $compte), $compte);
            $duree = (hrtime(true) - $debut) / 1e9;
            fwrite(\STDERR, \sprintf("\nproximité    %-28s %5d ms %6d lignes", $nom, $duree * 1000, $trouve['total']));
            self::assertGreaterThan(0, $trouve['total']);
            self::assertLessThan(0.5, $duree);
        }
    }

    private function remplir(): void
    {
        $this->creerListes();
        $this->creerNiveaux();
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
