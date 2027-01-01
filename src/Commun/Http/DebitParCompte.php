<?php

declare(strict_types=1);

namespace App\Commun\Http;

use App\Utilisateur\Entity\Utilisateur;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/** Actions coûteuses pour le serveur, limitées par compte (US-080) : fichiers produits et fichiers reçus. */
#[AsEventListener(event: KernelEvents::CONTROLLER)]
final readonly class DebitParCompte
{
    public const array FICHIERS_PRODUITS = [
        'api_exports_demander', 'api_distances_exporter', 'api_imports_modele', 'api_imports_rapport',
        'api_imports_simuler', 'api_imports_executer', 'api_attestations_generer', 'api_admin_specialites_export',
        'api_etablissements_pdf',
    ];
    public const array FICHIERS_RECUS = [
        'api_imports_deposer', 'api_etablissements_medias_ajouter', 'api_etablissements_pieces_ajouter', 'api_etablissements_pieces_remplacer',
        'api_attestations_scan', 'api_admin_gabarits_deposer', 'api_extensions_techniques_saisir', 'api_extensions_techniques_modifier',
    ];

    public function __construct(
        private Security $securite,
        private RateLimiterFactoryInterface $fichiersProduitsLimiter,
        private RateLimiterFactoryInterface $fichiersRecusLimiter,
    ) {
    }

    public function __invoke(ControllerEvent $evenement): void
    {
        $route = $evenement->getRequest()->attributes->getString('_route');
        $limiteur = match (true) {
            \in_array($route, self::FICHIERS_PRODUITS, true) => $this->fichiersProduitsLimiter,
            \in_array($route, self::FICHIERS_RECUS, true) => $this->fichiersRecusLimiter,
            default => null,
        };
        // Ne lire le compte que sur ces adresses : ailleurs, charger la session changerait son enregistrement. Un changement
        // de mot de passe ne la couperait plus (US-026).
        $compte = null === $limiteur ? null : $this->securite->getUser();
        if (null !== $limiteur && $compte instanceof Utilisateur) {
            Debit::compter($limiteur, (string) $compte->getId());
        }
    }
}
