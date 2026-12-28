<?php

declare(strict_types=1);

namespace App\CompteEtablissement;

use App\Commun\Calendrier;
use App\Commun\Erreur\ErreurMetier;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Protection des formulaires publics sans service externe (US-069, docs/12) : un champ que seul un robot remplit,
 * un délai minimal, et un petit calcul que le navigateur fait seul. Chaque défi ne sert qu'une fois.
 */
final readonly class AntiRobot
{
    private const string CLE = 'inscription_defi';

    public function __construct(
        private RequestStack $requetes,
        private Calendrier $calendrier,
        /** Premiers bits à zéro de l'empreinte : chaque bit double le calcul. */
        #[Autowire(param: 'app.inscription.defi_bits')]
        private int $bits,
        #[Autowire(param: 'app.inscription.defi_secondes')]
        private int $delai,
    ) {
    }

    /** @return array{sel: string, bits: int, secondes: int} */
    public function emettre(): array
    {
        $sel = bin2hex(random_bytes(16));
        $this->requetes->getSession()->set(self::CLE, [$sel, $this->calendrier->maintenant()->getTimestamp()]);

        return ['sel' => $sel, 'bits' => $this->bits, 'secondes' => $this->delai];
    }

    public function exiger(string $piege, string $preuve): void
    {
        $session = $this->requetes->getSession();
        $defi = $session->remove(self::CLE);
        [$sel, $emis] = \is_array($defi) ? [...$defi, null, null] : [null, null];
        if ('' !== $piege || !\is_string($sel) || !\is_int($emis)
            || $this->calendrier->maintenant()->getTimestamp() - $emis < $this->delai
            || !self::prouve($sel, $preuve, $this->bits)) {
            throw new ErreurMetier('inscription.robot');
        }
    }

    public static function prouve(string $sel, string $preuve, int $bits): bool
    {
        if (1 !== preg_match('/^\d{1,12}$/D', $preuve)) {
            return false;
        }
        $empreinte = hexdec(substr(hash('sha256', "$sel:$preuve"), 0, 8));

        return 0 === ((int) $empreinte >> (32 - $bits));
    }
}
