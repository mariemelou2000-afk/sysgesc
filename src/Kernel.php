<?php

declare(strict_types=1);

namespace App;

use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\ErrorHandler\Debug;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

final class Kernel extends BaseKernel
{
    use MicroKernelTrait;

    /** Noyau du site web et de la console, selon les variables lues par config/demarrage.php. */
    public static function depuisEnvironnement(): self
    {
        $environnement = $_SERVER['APP_ENV'] ?? null;
        if (!\is_string($environnement) || '' === $environnement) {
            throw new \LogicException('APP_ENV doit être défini par config/demarrage.php.');
        }

        $debogage = filter_var($_SERVER['APP_DEBUG'] ?? false, \FILTER_VALIDATE_BOOL);
        if ($debogage) {
            Debug::enable();
        }

        return new self($environnement, $debogage);
    }

    /** Un cache par file de tests (tests/lancer.php). */
    public function getCacheDir(): string
    {
        return parent::getCacheDir().('test' === $this->environment ? (string) getenv('TEST_TOKEN') : '');
    }
}
