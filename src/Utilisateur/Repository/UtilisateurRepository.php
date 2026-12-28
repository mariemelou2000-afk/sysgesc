<?php

declare(strict_types=1);

namespace App\Utilisateur\Repository;

use App\Utilisateur\Entity\Utilisateur;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\Query;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Utilisateur> */
final class UtilisateurRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registre)
    {
        parent::__construct($registre, Utilisateur::class);
    }

    public function parEmail(string $email): ?Utilisateur
    {
        return $this->findOneBy(['email' => Utilisateur::normaliserEmail($email)]);
    }

    public function deLEtablissement(int $id): ?Utilisateur
    {
        return $this->findOneBy(['etablissementId' => $id]);
    }

    /** Verrouille la ligne jusqu'à la fin de la transaction : deux essais simultanés comptent pour deux. */
    public function parEmailPourMiseAJour(string $email): ?Utilisateur
    {
        $utilisateur = $this->createQueryBuilder('u')
            ->where('u.email = :email')
            ->setParameter('email', Utilisateur::normaliserEmail($email))
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->setHint(Query::HINT_REFRESH, true)
            ->getOneOrNullResult();

        return $utilisateur instanceof Utilisateur ? $utilisateur : null;
    }
}
