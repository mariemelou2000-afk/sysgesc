<?php

declare(strict_types=1);

namespace App\Utilisateur\Dto;

use App\Commun\Langue\Langue;
use Symfony\Component\Validator\Constraints as Assert;

/** Compte saisi dans l'administration : toujours complet, à la création comme à la modification. */
final readonly class SaisieUtilisateur
{
    /** @param array<mixed> $perimetres lignes {direction, secteur, branche, global_lecture}, contrôlées par GestionUtilisateurs */
    public function __construct(
        #[Assert\NotBlank(message: 'email.requis')]
        #[Assert\Email(message: 'email.invalide')]
        #[Assert\Length(max: 180, maxMessage: 'email.invalide')]
        public string $email = '',
        #[Assert\NotBlank(message: 'referentiel.requis', normalizer: 'trim')]
        #[Assert\Length(max: 100, maxMessage: 'referentiel.trop_long')]
        public string $nom = '',
        #[Assert\Length(max: 100, maxMessage: 'referentiel.trop_long')]
        public ?string $prenom = null,
        #[Assert\Regex('/^\+?[0-9 ]{6,29}$/D', message: 'utilisateur.telephone')]
        public ?string $telephone = null,
        public Langue $langue = Langue::PAR_DEFAUT,
        public string $role = '',
        public bool $peutDeleguer = false,
        public bool $peutGererReferentiels = false,
        public ?int $unite = null,
        public array $perimetres = [],
    ) {
    }
}
