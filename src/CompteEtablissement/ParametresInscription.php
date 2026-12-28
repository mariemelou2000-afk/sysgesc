<?php

declare(strict_types=1);

namespace App\CompteEtablissement;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** Réglages de docs/14 §9 (config/services.yaml, « app.inscription »). */
final readonly class ParametresInscription
{
    public function __construct(
        #[Autowire(param: 'app.inscription.exiger_reference_ouverture')]
        public bool $exigerReference,
        #[Autowire(param: 'app.inscription.exiger_code_verification')]
        public bool $exigerCode,
        #[Autowire(param: 'app.inscription.code_validite_minutes')]
        public int $codeValidite,
        #[Autowire(param: 'app.inscription.code_essais_max')]
        public int $codeEssais,
        #[Autowire(param: 'app.inscription.demande_manuelle_active')]
        public bool $demandeManuelle,
        #[Autowire(param: 'app.inscription.lien_activation_heures')]
        public int $lienHeures,
        #[Autowire(param: 'app.inscription.conditions_version')]
        public string $conditionsVersion,
    ) {
    }
}
