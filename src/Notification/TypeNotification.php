<?php

declare(strict_types=1);

namespace App\Notification;

use App\Acces\Permission;

/** Textes : « notification.<code>.libelle » (préférences, objet du courriel) et « notification.<code>.message ». */
final readonly class TypeNotification
{
    public function __construct(
        public string $code,
        /** Permission exigée sur la cible pour être destinataire ; vide : envoi à des comptes désignés. */
        public ?Permission $permission,
        /** Un super-administrateur détient tout : il ne reçoit que les types qui lui sont destinés. */
        public bool $superAdmin,
    ) {
    }

    public function libelle(): string
    {
        return "notification.$this->code.libelle";
    }

    public function message(): string
    {
        return "notification.$this->code.message";
    }
}
