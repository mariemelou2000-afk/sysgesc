<?php

declare(strict_types=1);

namespace App\Utilisateur\Securite;

use App\Acces\Droits;
use App\Acces\Permission;
use App\Utilisateur\Entity\Utilisateur;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Ouvre les adresses des comptes, et elles seules, à qui peut déléguer (US-022).
 * Les comptes visibles et les actions permises : Delegation.
 *
 * @extends Voter<string, Request>
 */
final class AdministrationComptesVoter extends Voter
{
    public function __construct(private readonly Droits $droits)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return AdministrationVoter::ACCES === $attribute && $subject instanceof Request
            && 1 === preg_match('/^api_admin_utilisateurs(_|$)/D', $subject->attributes->getString('_route'));
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $compte = $token->getUser();

        return $compte instanceof Utilisateur && $this->droits->possede($compte, Permission::UtilisateurDeleguer);
    }
}
