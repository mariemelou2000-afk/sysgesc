<?php

declare(strict_types=1);

namespace App\Tests\Unit\Codification;

use App\Codification\ComposantesMatricule;
use App\Codification\DecodeurMatricule;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/** US-051 : décodage avec les codes livrés dans referentiels/ (docs/06 §6). */
final class DecodeurMatriculeTest extends TestCase
{
    private static DecodeurMatricule $decodeur;

    public static function setUpBeforeClass(): void
    {
        $codes = [];
        foreach (self::lire('arrondissements.csv') as $l) {
            $codes['localisation'][$l['code']][] = ['arrondissement' => ['code' => $l['code'], 'code_matricule' => $l['code']]];
        }
        foreach (['ordre' => 'ordres.csv', 'sous_systeme' => 'sous_systemes.csv', 'mode' => 'modes_fonctionnement.csv', 'cycles' => 'cycles.csv'] as $bloc => $fichier) {
            foreach (self::lire($fichier) as $l) {
                $codes[$bloc][$l['code_matricule']][] = [$bloc => ['code' => $l['code'], 'code_matricule' => $l['code_matricule']]];
            }
        }
        foreach (self::lire('regles_code_type.csv') as $l) {
            $codes['type'][$l['code_matricule']][] = ['type' => ['code' => $l['type_enseignement_code'], 'code_matricule' => $l['code_matricule'], 'regle' => $l['signature_natures']]];
        }
        self::$decodeur = new DecodeurMatricule($codes);
    }

    /**
     * CA : les 6 matricules de test sont bien décodés, puis recomposés à l'identique (docs/06 §7).
     *
     * @param array<string, string> $l
     */
    #[DataProviderExternal(ComposantesMatriculeTest::class, 'cas')]
    public function testJeuDEssai(array $l): void
    {
        $lu = self::$decodeur->decoder($l['matricule_attendu']);
        self::assertSame([], $lu->inconnus);
        self::assertTrue($lu->estConforme());
        self::assertSame(
            [$l['arrondissement_code'], $l['ordre_code'], $l['type_code'], $l['sous_systeme_code'], $l['mode_code'], $l['cycles_code']],
            array_values($lu->codes),
        );
        self::assertSame([(int) $l['numero_ordre'], (int) $l['annee_ouverture']], [$lu->numero, $lu->annee]);
        self::assertNotNull($lu->numero);
        self::assertNotNull($lu->annee);
        self::assertSame($l['matricule_attendu'], (new ComposantesMatricule(...[...array_values($lu->codes), $lu->numero, $lu->annee]))->matricule());
    }

    /**
     * CA : un matricule non conforme est conservé tel quel, et les blocs en cause sont nommés.
     *
     * @param list<string> $inconnus
     */
    #[TestWith(['7IH2GSFD10452612', ['type', 'sous_systeme', 'mode', 'cycles']])]
    #[TestWith(['1CB2GSFD104526126', ['localisation']])]
    #[TestWith(['7IH3XXFD104526126', ['ordre', 'type']])]
    #[TestWith(['7ih2gsfd104526126', ['localisation', 'type', 'sous_systeme', 'mode']])]
    #[TestWith(['7IH2GSFD100000126', ['numero_ordre']])]
    #[TestWith(['7IH2GSFD10452612X', ['annee']])]
    #[TestWith(['MINESEC/98/001', ['longueur']])]
    #[TestWith(['', ['longueur']])]
    #[TestWith(['7IH2GSFD10 4526126', ['longueur']])]
    #[TestWith(['7ÎH2GSFD104526126', ['longueur']])]
    public function testNonConforme(string $matricule, array $inconnus): void
    {
        $lu = self::$decodeur->decoder($matricule);
        self::assertSame([$matricule, false, $inconnus], [$lu->matricule, $lu->estConforme(), $lu->inconnus]);
    }

    /** docs/08 §6 : I, l et 1 confondus. La proposition n'est donnée que si elle existe dans les listes et qu'elle est seule. */
    #[TestWith(['71H2GSFD104526126', '7IH2GSFD104526126'])]
    #[TestWith(['7lH2GSFDl0452612I', '7IH2GSFD104526121'])]
    #[TestWith(['7ih2gsfd104526126', '7IH2GSFD104526126'])]
    #[TestWith(['1CB2GSFD104526126', null])]
    #[TestWith(['7IH2GSFD104526126', null])]
    public function testCorrectionProposee(string $matricule, ?string $attendue): void
    {
        self::assertSame($attendue, self::$decodeur->decoder($matricule)->suggestion);
    }

    public function testEcartsAvecLeFichier(): void
    {
        $lu = self::$decodeur->decoder('7IH2GSFD104526126');
        self::assertSame([], $lu->ecarts(['localisation' => '7IH', 'ordre' => '2', 'type' => null], 2026));
        self::assertSame(
            [['bloc' => 'type', 'lu' => 'GS', 'attendu' => 'W'], ['bloc' => 'annee', 'lu' => '2026', 'attendu' => '2025']],
            $lu->ecarts(['ordre' => '2', 'type' => 'W', 'cycles' => null], 2025),
        );
        // Un bloc non reconnu est déjà signalé.
        self::assertSame([], self::$decodeur->decoder('1CB2GSFD104526126')->ecarts(['localisation' => '1CE'], null));
    }

    /** Les quatre ordres privés ont le même code : celui du fichier est retenu, sinon seul le code est certain. */
    public function testInstantaneDUnCodePartage(): void
    {
        $lu = self::$decodeur->decoder('7IH2GSFD104526126');
        $date = new \DateTimeImmutable('2026-12-28T10:00:00Z');
        self::assertSame(['code' => 'PRIVE_CATHOLIQUE', 'code_matricule' => '2'], $lu->instantane(['ordre' => 'PRIVE_CATHOLIQUE'], $date)['ordre']);
        $instantane = $lu->instantane(['ordre' => 'PUBLIC'], $date);
        self::assertSame(['code' => null, 'code_matricule' => '2'], $instantane['ordre']);
        self::assertSame([4526, ['annee' => 2026, 'code' => '126'], 'IMPORT', []], [$instantane['numero_ordre'], $instantane['annee'], $instantane['origine'], $instantane['non_reconnus']]);
        self::assertArrayNotHasKey('arrondissement', self::$decodeur->decoder('1CB2GSFD104526126')->instantane([], $date));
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
