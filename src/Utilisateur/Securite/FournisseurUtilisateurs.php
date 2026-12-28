<?php

declare(strict_types=1);

namespace App\Utilisateur\Securite;

use App\CompteEtablissement\AccesCompte;
use App\Utilisateur\Entity\Utilisateur;
use App\Utilisateur\Repository\UtilisateurRepository;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;

/**
 * Relit le compte à chaque requête, adresses publiques comprises. Un compte établissement dont le statut
 * n'est plus « ouvert et fonctionnel » est déconnecté (RG-125) ; le reste est vérifié par Utilisateur::isEqualTo.
 *
 * @implements UserProviderInterface<Utilisateur>
 */
final readonly class FournisseurUtilisateurs implements UserProviderInterface
{
    public function __construct(private UtilisateurRepository $utilisateurs, private AccesCompte $acces)
    {
    }

    public function refreshUser(UserInterface $user): Utilisateur
    {
        if (!$user instanceof Utilisateur) {
            throw new UnsupportedUserException();
        }
        $compte = $this->utilisateurs->find((int) $user->getId());

        return null !== $compte && $this->acces->statutPermet($compte) ? $compte : throw new UserNotFoundException();
    }

    public function loadUserByIdentifier(string $identifier): Utilisateur
    {
        return $this->utilisateurs->parEmail($identifier) ?? throw new UserNotFoundException();
    }

    public function supportsClass(string $class): bool
    {
        return Utilisateur::class === $class || is_subclass_of($class, Utilisateur::class);
    }
}
