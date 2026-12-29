<?php

declare(strict_types=1);

namespace App\Tests;

use App\Etablissement\Entity\Etablissement;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouterInterface;

/** Toutes les adresses de l'API, lues dans le routeur, et un appel à chacune (US-080). */
trait JeuRoutes
{
    use JeuEtablissements;

    private const array PUBLIQUES = [
        'api_sante', 'api_session', 'api_connexion', 'api_deconnexion', 'api_verifier', 'api_mot_de_passe_demande', 'api_mot_de_passe_reinitialisation',
        'api_inscription', 'api_inscription_identification', 'api_inscription_renvoi', 'api_inscription_code', 'api_inscription_compte',
        'api_inscription_confirmation', 'api_inscription_activation', 'api_inscription_demande',
        // Description de l'API, absente en production (config/packages/api_platform.yaml).
        'api_doc', 'api_entrypoint',
    ];

    /** Écritures ouvertes à un compte en lecture seule : ses propres réglages, et des calculs qui ne changent aucune fiche. */
    private const array SANS_ECRITURE = [
        'api_session_langue', 'api_session_mot_de_passe', 'api_notifications_lire', 'api_notifications_tout_lire', 'api_notifications_regler',
        'api_filtres_enregistres_creer', 'api_filtres_enregistres_modifier', 'api_filtres_enregistres_supprimer', 'api_recherche_choisir_colonnes',
        'api_recherche_etablissements', 'api_recherche_carte', 'api_exports_demander', 'api_distances_trajet', 'api_distances_matrice', 'api_distances_exporter',
        'api_proximite_chercher', 'api_proximite_exporter',
    ];

    /** Demandé une fois par connexion, et non à chaque appel. */
    private ?string $jeton = null;

    /** @return array<string, Route> */
    private function routes(): array
    {
        $routes = array_filter(
            self::getContainer()->get(RouterInterface::class)->getRouteCollection()->all(),
            // Les adresses techniques d'API Platform ne donnent rien (« not_exposed ») ; celles des tests n'existent pas en production.
            static fn (Route $r, string $nom): bool => str_starts_with($r->getPath(), '/api') && 1 !== preg_match('#genid|/api/(validation_errors|errors|contexts)|essai#', $r->getPath().$nom),
            \ARRAY_FILTER_USE_BOTH,
        );
        self::assertGreaterThan(130, \count($routes));

        return $routes;
    }

    /** @param array<string, mixed> $saisie */
    private function appeler(string $nom, Route $route, ?Etablissement $fiche = null, array $saisie = []): void
    {
        self::getContainer()->get('cache.rate_limiter')->clear();
        $adresse = (string) preg_replace_callback('/\.?\{(\w+)\}/', static fn (array $lu): string => match (true) {
            '.{_format}' === $lu[0] => '',
            'id' === $lu[1] && null !== $fiche && str_starts_with($route->getPath(), '/api/etablissements/') => (string) $fiche->getId(),
            'jeton' === $lu[1] => str_repeat('0', 32),
            'liste' === $lu[1] => 'regions',
            'format' === $lu[1] => '.csv',
            'type' === $lu[1] => 'GPS_A_VALIDER',
            'canal' === $lu[1] => 'courriel',
            default => '999999',
        }, $route->getPath());
        $methode = $route->getMethods()[0] ?? 'GET';
        if ('GET' === $methode) {
            $this->client->request('GET', $adresse);
        } else {
            $this->jeton ??= \is_string($jeton = $this->session()['jeton_csrf']) ? $jeton : self::fail('Jeton absent.');
            $this->client->jsonRequest($methode, $adresse, $saisie, ['HTTP_X_CSRF_TOKEN' => $this->jeton]);
            if ('erreur.csrf' === $this->cle()) {
                // La déconnexion et le changement de mot de passe renouvellent la session.
                $this->jeton = null;
                $this->appeler($nom, $route, $fiche, $saisie);

                return;
            }
        }
        self::assertNotSame('erreur.methode_non_autorisee', $this->cle(), "$nom $adresse");
    }

    private function cle(): ?string
    {
        $corps = json_decode((string) $this->client->getResponse()->getContent(), true);

        return \is_array($corps) && \is_string($corps['cle'] ?? null) ? $corps['cle'] : null;
    }
}
