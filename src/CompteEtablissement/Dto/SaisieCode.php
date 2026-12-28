<?php

declare(strict_types=1);

namespace App\CompteEtablissement\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class SaisieCode
{
    public function __construct(
        #[\SensitiveParameter]
        #[Assert\Regex(pattern: '/^\s*(?:\d\s*){6}$/D', message: 'inscription.code_format')]
        public string $code = '',
    ) {
    }
}
