<?php

declare(strict_types=1);

namespace App\Notification;

use App\Acces\CibleProtegee;
use App\Acces\Droits;
use App\Acces\Matrice;
use App\Acces\Permission;
use App\Utilisateur\Entity\Utilisateur;
use App\Utilisateur\Role;
use Doctrine\ORM\EntityManagerInterface;

/** Comptes qui ont la permission sur la cible, au moment de l'envoi (RG-130). */
final readonly class Destinataires
{
    public function __construct(
        private EntityManagerInterface $em,
        private Matrice $matrice,
        private Droits $droits,
    ) {
    }

    /** @return list<Utilisateur> */
    public function pour(Permission $permission, CibleProtegee $cible, bool $superAdmin): array
    {
        $roles = array_filter(Role::cases(), fn (Role $role) => $this->matrice->accorde($role, $permission) && ($superAdmin || Role::SuperAdmin !== $role));
        // La base écarte l'essentiel ; Droits décide.
        /** @var list<Utilisateur> $comptes */
        $comptes = $this->em->createQueryBuilder()->select('u', 'p')->from(Utilisateur::class, 'u')->leftJoin('u.perimetres', 'p')
            ->where('u.actif = TRUE AND u.suspenduManuellement = FALSE AND u.role IN (:roles)')
            ->andWhere('u.role <> :etablissement OR u.etablissementId = :cible')
            ->setParameter('roles', array_column($roles, 'value'))
            ->setParameter('etablissement', Role::Etablissement->value)
            ->setParameter('cible', $cible->getId() ?? 0)
            ->orderBy('u.id')->getQuery()->getResult();

        return array_values(array_filter($comptes, fn (Utilisateur $compte) => $this->droits->permet($compte, $permission, $cible)));
    }
}
