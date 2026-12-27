<?php

declare(strict_types=1);

namespace App\Notification;

use App\Acces\Droits;
use App\Acces\Permission;
use App\Acces\Portee;
use App\Utilisateur\Entity\Utilisateur;
use App\Utilisateur\Role;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** Types déclarés dans « app.notifications.types ». Chaque story qui produit un événement y ajoute le sien. */
final readonly class Catalogue
{
    /** @var array<string, TypeNotification> */
    private array $types;

    /** @param array<string, array{permission?: string, super_admin?: bool}> $types */
    public function __construct(
        #[Autowire(param: 'app.notifications.types')]
        array $types,
        private Droits $droits,
    ) {
        $lus = [];
        foreach ($types as $code => $reglage) {
            $permission = isset($reglage['permission']) ? Permission::from($reglage['permission']) : null;
            if (Portee::SansCible === $permission?->portee()) {
                throw new \LogicException("Notification $code : la permission ne porte pas sur un établissement.");
            }
            $lus[$code] = new TypeNotification($code, $permission, $reglage['super_admin'] ?? false);
        }
        $this->types = $lus;
    }

    public function type(string $code): TypeNotification
    {
        return $this->types[$code] ?? throw new \LogicException("Type de notification inconnu : $code");
    }

    /** @return list<TypeNotification> types que le compte peut recevoir */
    public function pour(Utilisateur $compte): array
    {
        return array_values(array_filter($this->types, fn (TypeNotification $type) => (Role::SuperAdmin !== $compte->getRole() || $type->superAdmin)
            && (null === $type->permission || $this->droits->possede($compte, $type->permission))));
    }
}
