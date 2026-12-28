<?php

declare(strict_types=1);

namespace App\Utilisateur\Message;

/** Nouvel essai d'une invitation qui n'est pas partie. Le lien n'y figure pas : il est créé à l'envoi. */
final readonly class EnvoyerInvitation
{
    /** @param string $empreinte du mot de passe bloqué : s'il a changé entre-temps, l'invitation n'a plus d'objet */
    public function __construct(public int $compte, public string $empreinte)
    {
    }
}
