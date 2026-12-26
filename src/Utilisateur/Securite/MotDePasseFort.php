<?php

declare(strict_types=1);

namespace App\Utilisateur\Securite;

use Symfony\Component\Validator\Constraints as Assert;

/** Règle unique des mots de passe (docs/03 §8). */
#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::TARGET_PARAMETER)]
final class MotDePasseFort extends Assert\Compound
{
    public const int LONGUEUR_MINIMALE = 12;

    /** @param array<string, mixed> $options */
    protected function getConstraints(array $options): array
    {
        return [new Assert\Sequentially([
            new Assert\NotBlank(message: 'mot_de_passe.requis'),
            new Assert\Length(
                min: self::LONGUEUR_MINIMALE,
                max: 4096,
                minMessage: 'mot_de_passe.trop_court',
                maxMessage: 'mot_de_passe.trop_long',
            ),
            new Assert\PasswordStrength(minScore: Assert\PasswordStrength::STRENGTH_MEDIUM, message: 'mot_de_passe.trop_faible'),
        ])];
    }
}
