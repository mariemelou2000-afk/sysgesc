<?php

declare(strict_types=1);

namespace App\Referentiel;

use App\Acces\Droits;
use App\Acces\FamillesDeleguees;
use App\Acces\Permission;
use App\Referentiel\Catalogue\Limite;
use App\Utilisateur\Entity\Utilisateur;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/** Ce qu'un compte peut gérer dans les listes. */
final readonly class LimiteCourante
{
    public function __construct(private Droits $droits, private FamillesDeleguees $delegations)
    {
    }

    /**
     * @return Limite|null null : toutes les listes
     *
     * @throws AccessDeniedException aucune liste
     */
    public function pour(?Utilisateur $compte): ?Limite
    {
        if (null !== $compte && $this->droits->possede($compte, Permission::ReferentielGerer)) {
            return null;
        }
        $familles = null !== $compte && $this->droits->possede($compte, Permission::ReferentielGererFamille) ? $this->delegations->pour($compte) : [];

        return [] === $familles ? throw new AccessDeniedException() : new Limite($familles);
    }
}
