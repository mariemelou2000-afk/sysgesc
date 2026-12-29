<?php

declare(strict_types=1);

namespace App\Commun\Http;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * En-têtes de sécurité de toutes les réponses de Symfony (US-080, docs/10 §2).
 * Les fichiers servis directement par le serveur web ont les leurs dans public/.htaccess.
 */
#[AsEventListener(event: KernelEvents::RESPONSE)]
final readonly class EntetesSecurite
{
    private string $politique;

    /** @param array{tuiles: string} $satellite */
    public function __construct(
        #[Autowire(param: 'app.carte.tuiles')]
        string $tuiles,
        #[Autowire(param: 'app.carte.satellite')]
        array $satellite,
        #[Autowire(param: 'app.securite.hsts_secondes')]
        private int $hsts,
    ) {
        // Tout vient du site lui-même, sauf les images des fonds de carte. blob: et data: sont produits par la page.
        $images = array_unique(array_filter(["'self'", 'blob:', 'data:', self::origine($tuiles), self::origine($satellite['tuiles'])]));
        $this->politique = "default-src 'self'; img-src ".implode(' ', $images)."; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'";
    }

    public function __invoke(ResponseEvent $evenement): void
    {
        $entetes = $evenement->getResponse()->headers;
        foreach ([
            'Content-Security-Policy' => $this->politique,
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            // Le serveur d'OpenStreetMap refuse les appels sans origine : elle est donnée, jamais l'adresse complète.
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'geolocation=(self), camera=(self), microphone=(), payment=(), usb=()',
            'Cross-Origin-Opener-Policy' => 'same-origin',
        ] as $nom => $valeur) {
            if (!$entetes->has($nom)) {
                $entetes->set($nom, $valeur);
            }
        }
        if ($this->hsts > 0 && $evenement->getRequest()->isSecure()) {
            $entetes->set('Strict-Transport-Security', "max-age=$this->hsts");
        }
    }

    /** « https://{s}.exemple.org/{z}/{x}/{y}.png » donne « https://*.exemple.org ». */
    private static function origine(string $adresse): ?string
    {
        return 1 === preg_match('#^(https?://)(\{s\}\.)?([a-z0-9.-]+(?::\d+)?)/#i', $adresse, $lu) ? $lu[1].('' === $lu[2] ? '' : '*.').$lu[3] : null;
    }
}
