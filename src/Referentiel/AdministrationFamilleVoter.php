<?php

declare(strict_types=1);

namespace App\Referentiel;

use App\Referentiel\Api\RessourceReferentiel;
use App\Utilisateur\Entity\Utilisateur;
use App\Utilisateur\Securite\AdministrationVoter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * Ouvre, dans l'administration, les seules listes déléguées au compte (US-025). Les éléments d'une
 * autre famille sont écartés par Catalogue\Limite ; codes du matricule, classement et délégations restent fermés.
 *
 * @extends Voter<string, Request>
 */
final class AdministrationFamilleVoter extends Voter
{
    private const array OPERATIONS = [
        RessourceReferentiel::PAGE, RessourceReferentiel::ELEMENT, RessourceReferentiel::CREER,
        RessourceReferentiel::MODIFIER, RessourceReferentiel::SUPPRIMER, RessourceReferentiel::DEPLACER,
    ];

    public function __construct(private readonly LimiteCourante $limites)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return AdministrationVoter::ACCES === $attribute && $subject instanceof Request
            && \in_array($subject->attributes->get('_route'), [RessourceReferentiel::LISTES, RessourceReferentiel::CHOIX, ...self::OPERATIONS], true);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $compte = $token->getUser();
        try {
            $limite = $this->limites->pour($compte instanceof Utilisateur ? $compte : null);
        } catch (AccessDeniedException) {
            return false;
        }
        if (null === $limite) {
            return true;
        }
        $liste = $subject->attributes->getString('liste');

        return match ($subject->attributes->get('_route')) {
            RessourceReferentiel::LISTES => true,
            RessourceReferentiel::CHOIX => $limite->propose($liste),
            default => \in_array($liste, $limite->listesGerees(), true),
        };
    }
}
