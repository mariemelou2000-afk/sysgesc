<?php

declare(strict_types=1);

namespace App\Tests\Unit\Codification;

use App\Codification\ComposantesMatricule;
use App\Commun\Erreur\ErreurMetier;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/** US-041 : formule du matricule (docs/06 §1 et §2). */
final class ComposantesMatriculeTest extends TestCase
{
    /** @return iterable<string, array{array<string, string>}> */
    public static function cas(): iterable
    {
        foreach (self::lire('matricule_cases.csv') as $ligne) {
            yield $ligne['id'] => [$ligne];
        }
    }

    /** @return list<array<string, string>> */
    public static function lire(string $fichier): array
    {
        $lignes = array_map(static fn (string $l): array => array_map(strval(...), str_getcsv($l, escape: '')), file(\dirname(__DIR__, 3)."/referentiels/tests/$fichier", \FILE_IGNORE_NEW_LINES | \FILE_SKIP_EMPTY_LINES) ?: []);
        $entete = array_map(static fn (string $c): string => trim($c, "\u{FEFF}\""), array_shift($lignes) ?? []);

        return array_map(static fn (array $l): array => array_combine($entete, $l), $lignes);
    }

    /** @param array<string, string> $l */
    #[DataProvider('cas')]
    public function testJeuDEssai(array $l): void
    {
        $composantes = new ComposantesMatricule($l['arrondissement_code'], $l['ordre_code'], $l['type_code'], $l['sous_systeme_code'], $l['mode_code'], $l['cycles_code'], (int) $l['numero_ordre'], (int) $l['annee_ouverture']);
        self::assertSame($l['matricule_attendu'], $composantes->matricule());
    }

    /** E06 : au-delà de 20 caractères, la configuration des codes est en cause. */
    public function testLongueurExcessive(): void
    {
        self::assertSame(20, \strlen((new ComposantesMatricule('ABCDEF', '1', 'GS', 'F', 'D', '10', 1, 2026))->matricule()));
        try {
            (new ComposantesMatricule('ABCDEFG', '1', 'GS', 'F', 'D', '10', 1, 2026))->matricule();
            self::fail('E06 attendu.');
        } catch (ErreurMetier $refus) {
            self::assertSame(['matricule.trop_long', 409], [$refus->cle, $refus->getStatusCode()]);
        }
    }

    #[TestWith([1899])]
    #[TestWith([2900])]
    public function testAnneeSansCode(int $annee): void
    {
        $this->expectException(\InvalidArgumentException::class);
        ComposantesMatricule::codeAnnee($annee);
    }
}
