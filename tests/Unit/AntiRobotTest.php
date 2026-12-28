<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Commun\Calendrier;
use App\Commun\Erreur\ErreurMetier;
use App\CompteEtablissement\AntiRobot;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

/** US-069 : trois protections, et un défi qui ne sert qu'une fois. */
final class AntiRobotTest extends TestCase
{
    private const int BITS = 6;

    #[TestWith(['', 3, true, true])]
    #[TestWith(['', 2, true, false])]
    #[TestWith(['http://robot.test', 3, true, false])]
    #[TestWith(['', 3, false, false])]
    public function testProtections(string $piege, int $secondes, bool $calcul, bool $accepte): void
    {
        [$protection, $horloge] = $this->creer();
        $preuve = self::chercher($protection->emettre()['sel'], $calcul);
        $horloge->sleep($secondes);
        self::assertSame($accepte, self::accepte($protection, $piege, $preuve));
    }

    public function testUnDefiNeSertQuUneFois(): void
    {
        [$protection, $horloge] = $this->creer();
        self::assertFalse(self::accepte($protection, '', '0'));
        $preuve = self::chercher($protection->emettre()['sel'], true);
        $horloge->sleep(5);
        self::assertTrue(self::accepte($protection, '', $preuve));
        self::assertFalse(self::accepte($protection, '', $preuve));
    }

    #[TestWith([''])]
    #[TestWith(['-1'])]
    #[TestWith(["1\n"])]
    #[TestWith(['1234567890123'])]
    public function testPreuveMalFormee(string $preuve): void
    {
        self::assertFalse(AntiRobot::prouve('sel', $preuve, 0));
    }

    /** @return array{AntiRobot, MockClock} */
    private function creer(): array
    {
        $requete = new Request();
        $requete->setSession(new Session(new MockArraySessionStorage()));
        $requetes = new RequestStack();
        $requetes->push($requete);
        $horloge = new MockClock('2026-12-28 12:00:00');

        return [new AntiRobot($requetes, new Calendrier($horloge), self::BITS, 3), $horloge];
    }

    private static function chercher(string $sel, bool $juste): string
    {
        for ($essai = 0; $juste !== AntiRobot::prouve($sel, (string) $essai, self::BITS); ++$essai) {
        }

        return (string) $essai;
    }

    private static function accepte(AntiRobot $protection, string $piege, string $preuve): bool
    {
        try {
            $protection->exiger($piege, $preuve);

            return true;
        } catch (ErreurMetier $refus) {
            self::assertSame('inscription.robot', $refus->getMessage());

            return false;
        }
    }
}
