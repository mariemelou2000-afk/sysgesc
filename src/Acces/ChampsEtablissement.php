<?php

declare(strict_types=1);

namespace App\Acces;

use App\Utilisateur\Entity\Utilisateur;
use App\Utilisateur\Role;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * Ce qu'un compte ETABLISSEMENT modifie de sa fiche (docs/03 §3 bis, RG-85). S'ajoute à la permission
 * etablissement.modifier. La position GPS, le logo et les photos passent par gps.proposer et media.televerser.
 */
final readonly class ChampsEtablissement
{
    private const array MODIFIABLES = ['telephone', 'email', 'site_web', 'adresse', 'classes_ouvertes', 'commodites', 'locaux'];
    private const string CHEF = 'chef_etablissement';

    public function __construct(
        #[Autowire(param: 'app.permissions.chef_par_etablissement')]
        private bool $chefParEtablissement,
    ) {
    }

    /** Refuse toute la saisie si un seul champ est réservé aux agents. */
    public function exiger(Utilisateur $compte, string ...$champs): void
    {
        if (Role::Etablissement !== $compte->getRole()) {
            return;
        }
        $interdits = array_diff($champs, self::MODIFIABLES, $this->chefParEtablissement ? [self::CHEF] : []);
        if ([] !== $interdits) {
            throw new AccessDeniedException('Champs réservés aux agents : '.implode(', ', $interdits));
        }
    }
}
