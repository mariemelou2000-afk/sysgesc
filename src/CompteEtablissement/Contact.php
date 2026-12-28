<?php

declare(strict_types=1);

namespace App\CompteEtablissement;

use App\Etablissement\Chefs;
use App\Etablissement\Entity\Etablissement;

/** Adresse enregistrée au dossier : celle de l'établissement, sinon celle du chef en poste (docs/14 §3). */
final readonly class Contact
{
    public function __construct(private Chefs $chefs)
    {
    }

    public function adresse(Etablissement $etablissement): ?string
    {
        foreach ([$etablissement->email, $this->chefs->actuel($etablissement)?->email] as $email) {
            if (null !== $email && false !== filter_var($email, \FILTER_VALIDATE_EMAIL)) {
                return $email;
            }
        }

        return null;
    }

    /** « m***@gmail.com » */
    public static function masquer(string $email): string
    {
        return mb_substr($email, 0, 1).'***'.strrchr($email, '@');
    }
}
