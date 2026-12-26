<?php

declare(strict_types=1);

namespace App\Tests\Unit\Commun;

use App\Commun\Langue\Langue;
use App\Commun\Langue\LibelleBilingue;
use App\Commun\Langue\Libelleur;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\Translator;

final class LibelleurTest extends TestCase
{
    #[TestWith(['fr', 'Rural area', 'Zone rurale', false])]
    #[TestWith(['en', 'Rural area', 'Rural area', false])]
    #[TestWith(['en', null, 'Zone rurale', true])]
    #[TestWith(['en', '  ', 'Zone rurale', true])]
    public function testLibelleSelonLaLangueActive(string $langue, ?string $libelleEn, string $attendu, bool $manquante): void
    {
        $libelleur = new Libelleur(new Translator($langue));
        $element = self::element($libelleEn);

        self::assertSame($attendu, $libelleur->libelle($element));
        self::assertSame($manquante, $libelleur->traductionManquante($element));
    }

    public function testLangueImposee(): void
    {
        self::assertSame('Rural area', (new Libelleur(new Translator('fr')))->libelle(self::element('Rural area'), Langue::Anglais));
    }

    private static function element(?string $libelleEn): LibelleBilingue
    {
        return new readonly class($libelleEn) implements LibelleBilingue {
            public function __construct(private ?string $libelleEn)
            {
            }

            public function getLibelleFr(): string
            {
                return 'Zone rurale';
            }

            public function getLibelleEn(): ?string
            {
                return $this->libelleEn;
            }
        };
    }
}
