<?php

declare(strict_types=1);

namespace App\Tests\Unit\Import;

use App\Commun\Normalisation;
use App\Import\Rapprochement\Element;
use App\Import\Rapprochement\IndexListes;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/** US-052 : rapprochement avec les listes livrées dans referentiels/. */
final class IndexListesTest extends TestCase
{
    private static IndexListes $index;

    public static function setUpBeforeClass(): void
    {
        $elements = $alias = $regions = [];
        $parLibelle = ['departement' => [], 'arrondissement' => []];
        $id = 0;
        foreach (['ordre' => 'ordres.csv', 'type_enseignement' => 'types_enseignement.csv', 'cycle' => 'cycles.csv', 'branche' => 'branches.csv', 'sous_systeme' => 'sous_systemes.csv'] as $liste => $fichier) {
            foreach (self::lire($fichier) as $l) {
                $elements[$liste][] = new Element(++$id, $l['code'], $l['libelle_fr'], $l['libelle_en']);
            }
        }
        foreach (self::lire('regions.csv') as $l) {
            $elements['region'][] = new Element(++$id, $l['code'], $l['libelle'], $l['libelle'], region: null);
        }
        foreach (self::lire('departements.csv') as $l) {
            $regions[$l['code']] = $l['region_code'];
            $elements['departement'][] = new Element(++$id, $l['code'], $l['libelle'], $l['libelle'], region: $l['region_code']);
            $parLibelle['departement'][Normalisation::cle($l['libelle'])] = $l['code'];
        }
        foreach (self::lire('arrondissements.csv') as $l) {
            $elements['arrondissement'][] = new Element(++$id, $l['code'], $l['libelle'], $l['libelle'], $l['departement_code'], $regions[$l['departement_code']]);
            $parLibelle['arrondissement'][Normalisation::cle($l['libelle'])] = $l['code'];
        }
        // Homonymes fabriqués : la liste livrée n'en a pas.
        $elements['arrondissement'][] = new Element(++$id, 'H1', 'Doublon', 'Doublon', '7I', '7');
        $elements['arrondissement'][] = new Element(++$id, 'H2', 'Doublon', 'Doublon', '5M', '5');
        foreach (self::lire('alias_geographiques.csv') as $l) {
            $liste = strtolower($l['niveau']);
            $alias[$liste][$l['alias_normalise']] = $parLibelle[$liste][Normalisation::cle($l['cible_libelle'])] ?? self::fail($l['cible_libelle']);
        }
        self::$index = new IndexListes($elements, $alias);
    }

    /** CA : chaque alias du fichier est appliqué. */
    #[DataProvider('alias')]
    public function testAliasGeographiques(string $liste, string $graphie, string $cible): void
    {
        self::assertSame($cible, self::$index->trouver($liste, $graphie)->element?->libelleFr);
        self::assertSame($cible, self::$index->trouver($liste, mb_strtolower($graphie))->element?->libelleFr);
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function alias(): iterable
    {
        foreach (self::lire('alias_geographiques.csv') as $l) {
            yield $l['alias_normalise'] => [strtolower($l['niveau']), $l['alias_normalise'], $l['cible_libelle']];
        }
    }

    #[TestWith(['ordre', 'Privé laïc', 'PRIVE_LAIC'])]
    #[TestWith(['ordre', 'LAY PRIVATE', 'PRIVE_LAIC'])]
    #[TestWith(['ordre', 'prive_laic', 'PRIVE_LAIC'])]
    #[TestWith(['ordre', 'PrivÃ© laÃ¯c', 'PRIVE_LAIC'])]
    #[TestWith(['ordre', 'Priv� la�c', 'PRIVE_LAIC'])]
    #[TestWith(['type_enseignement', 'Polyvalent', 'POLYVALENT'])]
    #[TestWith(['type_enseignement', 'Comprehensive', 'POLYVALENT'])]
    #[TestWith(['branche', 'Normal technique', 'NORMAL_TECHNIQUE'])]
    #[TestWith(['branche', 'ENIEG', 'NORMAL_GENERAL'])]
    #[TestWith(['cycle', '1st and 2nd cycles', 'PREMIER_ET_SECOND'])]
    #[TestWith(['arrondissement', 'Douala 3e', '7IH'])]
    #[TestWith(['arrondissement', 'DOUALA 3ème', '7IH'])]
    #[TestWith(['region', 'Extreme Nord', '0'])]
    public function testReconnait(string $liste, string $valeur, string $code): void
    {
        self::assertSame($code, self::$index->trouver($liste, $valeur)->element?->code);
    }

    /** CA : valeur inconnue, avec des propositions : toute la liste si elle est courte, sinon les plus proches. */
    public function testPropositions(): void
    {
        $ordre = self::$index->trouver('ordre', 'Confessionnel');
        self::assertNull($ordre->element);
        self::assertStringStartsWith('Public ; Privé laïc ; Privé catholique', $ordre->enTexte()['fr']);
        self::assertStringStartsWith('Government ; Lay private', $ordre->enTexte()['en']);

        $arrondissement = self::$index->trouver('arrondissement', 'Batchengua');
        self::assertNull($arrondissement->element);
        self::assertSame('Batschenga', $arrondissement->propositions[0]->libelleFr);
        self::assertLessThanOrEqual(5, \count($arrondissement->propositions));
        self::assertSame([], self::$index->trouver('arrondissement', 'Zzzzzzzzzzzzzzzz')->propositions);
        self::assertNull(self::$index->trouver('ordre', '?')->element);
        self::assertNull(self::$index->trouver('ordre', '')->element);
    }

    public function testHomonymesLevesParLeDepartementOuLaRegion(): void
    {
        $index = self::$index;
        $ambigu = $index->arrondissement('Doublon', null, null);
        self::assertSame([null, 2], [$ambigu->element, \count($ambigu->propositions)]);
        self::assertSame('H1', $index->arrondissement('Doublon', $index->parCode('departement', '7I'), null)->element?->code);
        self::assertSame('H2', $index->arrondissement('Doublon', null, $index->parCode('region', '5'))->element?->code);
        // Un nom unique l'emporte sur un département contradictoire, signalé par ailleurs.
        self::assertSame('7IH', $index->arrondissement('Douala III', $index->parCode('departement', '5M'), null)->element?->code);
    }

    /** @return iterable<array<string, string>> */
    private static function lire(string $fichier): iterable
    {
        $flux = fopen(\dirname(__DIR__, 3)."/referentiels/$fichier", 'r') ?: self::fail();
        $entete = array_map(strval(...), fgetcsv($flux, escape: '') ?: []);
        while (false !== $ligne = fgetcsv($flux, escape: '')) {
            yield array_combine($entete, array_map(strval(...), array_pad($ligne, \count($entete), '')));
        }
        fclose($flux);
    }
}
