<?php

declare(strict_types=1);

namespace App\Immatriculation;

use App\Immatriculation\Entity\DossierImmatriculation;
use App\Utilisateur\Entity\Utilisateur;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** Qui a soumis un dossier ne le valide pas, super-administrateur compris (US-043, docs/12 H8). Option. */
final readonly class SeparationTaches
{
    public function __construct(
        #[Autowire(param: 'app.immatriculation.separation_des_taches')]
        private bool $active,
    ) {
    }

    public function empeche(Utilisateur $compte, DossierImmatriculation $dossier): bool
    {
        return $this->active && $compte->getId() === $dossier->getSoumisPar()?->getId();
    }
}
