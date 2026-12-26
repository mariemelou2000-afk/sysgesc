<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Commun\Erreur\ErreurApiListener;
use App\Commun\Langue\Langue;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\Loader\YamlFileLoader;

/** Contrôle de parité des catalogues du serveur (RG-93, docs/10 §4.1). */
final class CataloguesTest extends TestCase
{
    private const string DOSSIER = __DIR__.'/../../translations';

    #[DataProvider('domaines')]
    public function testMemesClesDansToutesLesLangues(string $domaine): void
    {
        $reference = self::catalogue($domaine, Langue::Francais);
        self::assertNotEmpty($reference);

        foreach (Langue::cases() as $langue) {
            $catalogue = self::catalogue($domaine, $langue);
            self::assertSame([], array_keys(array_diff_key($reference, $catalogue)), "Clés absentes : $domaine.$langue->value");
            self::assertSame([], array_keys(array_diff_key($catalogue, $reference)), "Clés en trop : $domaine.$langue->value");

            foreach ($catalogue as $cle => $texte) {
                self::assertNotSame('', trim($texte), "Texte vide : $domaine.$langue->value, $cle");
                self::assertSame(self::parametres($reference[$cle]), self::parametres($texte), "Paramètres différents : $domaine.$langue->value, $cle");
            }
        }
    }

    /** @return iterable<string, array{string}> */
    public static function domaines(): iterable
    {
        $fichiers = glob(self::DOSSIER.'/*.yaml') ?: [];
        foreach (array_unique(array_map(static fn (string $f) => explode('.', basename($f))[0], $fichiers)) as $domaine) {
            yield $domaine => [$domaine];
        }
    }

    public function testLesClesDErreurExistent(): void
    {
        $attendues = [...array_values(ErreurApiListener::CLES), 'erreur.interne', 'erreur.valeur_invalide'];
        self::assertSame([], array_diff($attendues, array_keys(self::catalogue('messages', Langue::Francais))));
    }

    /** @return array<string, string> */
    private static function catalogue(string $domaine, Langue $langue): array
    {
        $fichier = self::DOSSIER."/$domaine.$langue->value.yaml";
        self::assertFileExists($fichier);

        /** @var array<string, string> $textes */
        $textes = (new YamlFileLoader())->load($fichier, $langue->value, $domaine)->all($domaine);

        return $textes;
    }

    /** @return list<string> */
    private static function parametres(string $texte): array
    {
        preg_match_all('/%\w+%|\{\{ ?\w+ ?\}\}/', $texte, $trouves);
        $parametres = array_unique($trouves[0]);
        sort($parametres);

        return $parametres;
    }
}
