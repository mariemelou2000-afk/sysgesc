<?php

declare(strict_types=1);

namespace App\Commun\Saisie;

use App\Commun\Calendrier;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Ouvre le contrôle d'une saisie. */
final readonly class Controles
{
    public function __construct(
        private EntityManagerInterface $em,
        private TranslatorInterface $traducteur,
        private Calendrier $calendrier,
    ) {
    }

    public function ouvrir(): Controle
    {
        return new Controle($this->em, $this->traducteur, $this->calendrier);
    }
}
