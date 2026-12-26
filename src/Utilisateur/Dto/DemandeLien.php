<?php

declare(strict_types=1);

namespace App\Utilisateur\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class DemandeLien
{
    public function __construct(
        #[Assert\NotBlank(message: 'email.requis')]
        #[Assert\Email(message: 'email.invalide')]
        #[Assert\Length(max: 180, maxMessage: 'email.invalide')]
        public string $email = '',
    ) {
    }
}
