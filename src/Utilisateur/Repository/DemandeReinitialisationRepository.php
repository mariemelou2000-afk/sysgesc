<?php

declare(strict_types=1);

namespace App\Utilisateur\Repository;

use App\Utilisateur\Entity\DemandeReinitialisation;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use SymfonyCasts\Bundle\ResetPassword\Model\ResetPasswordRequestInterface;
use SymfonyCasts\Bundle\ResetPassword\Persistence\Repository\ResetPasswordRequestRepositoryTrait;
use SymfonyCasts\Bundle\ResetPassword\Persistence\ResetPasswordRequestRepositoryInterface;

/** @extends ServiceEntityRepository<DemandeReinitialisation> */
final class DemandeReinitialisationRepository extends ServiceEntityRepository implements ResetPasswordRequestRepositoryInterface
{
    use ResetPasswordRequestRepositoryTrait;

    public function __construct(ManagerRegistry $registre)
    {
        parent::__construct($registre, DemandeReinitialisation::class);
    }

    public function createResetPasswordRequest(object $user, \DateTimeInterface $expiresAt, string $selector, string $hashedToken): ResetPasswordRequestInterface
    {
        \assert($user instanceof Utilisateur);

        return new DemandeReinitialisation($user, $expiresAt, $selector, $hashedToken);
    }
}
