<?php

declare(strict_types=1);

namespace App\Acces;

use App\Utilisateur\Entity\Utilisateur;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Répond à isGranted('etablissement.modifier', $etablissement) et à isGranted('import.lancer').
 * Une permission qui porte sur un établissement est refusée si l'appelant oublie de le fournir.
 *
 * @extends Voter<string, mixed>
 */
final class PermissionVoter extends Voter
{
    public function __construct(private readonly Droits $droits)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return null !== Permission::tryFrom($attribute);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $compte = $token->getUser();
        $permission = Permission::from($attribute);
        if (!$compte instanceof Utilisateur) {
            return false;
        }
        if ($subject instanceof CibleProtegee) {
            return $this->droits->permet($compte, $permission, $subject);
        }

        return null === $subject && Portee::SansCible === $permission->portee() && $this->droits->possede($compte, $permission);
    }
}
