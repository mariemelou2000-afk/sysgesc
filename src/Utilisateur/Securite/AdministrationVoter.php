<?php

declare(strict_types=1);

namespace App\Utilisateur\Securite;

use App\Utilisateur\Entity\Utilisateur;
use App\Utilisateur\Role;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Accès aux adresses /api/admin/** (voir config/packages/security.yaml).
 * US-021 et US-025 l'étendront en ajoutant leurs propres Voters, sans changer cette règle.
 *
 * @extends Voter<string, mixed>
 */
final class AdministrationVoter extends Voter
{
    public const string ACCES = 'ADMINISTRATION';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::ACCES === $attribute;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $utilisateur = $token->getUser();

        return $utilisateur instanceof Utilisateur && Role::SuperAdmin === $utilisateur->getRole();
    }
}
