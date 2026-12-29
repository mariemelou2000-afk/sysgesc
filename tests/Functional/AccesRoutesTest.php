<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Commun\Http\DebitParCompte;
use App\Tests\ApiTestCase;
use App\Tests\JeuRoutes;
use App\Utilisateur\Role;

/**
 * US-080, revue des accès : une adresse ajoutée sans règle d'accès, ou ouverte sans être inscrite dans JeuRoutes,
 * fait échouer ces tests.
 */
final class AccesRoutesTest extends ApiTestCase
{
    use JeuRoutes;

    public function testSansConnexion(): void
    {
        $ouvertes = [];
        foreach ($this->routes() as $nom => $route) {
            $this->appeler($nom, $route);
            if (401 !== $this->client->getResponse()->getStatusCode()) {
                $ouvertes[] = $nom;
            }
        }
        self::assertSame([], array_values(array_diff($ouvertes, self::PUBLIQUES)));
    }

    /** L'administration : le super-administrateur, et ceux à qui une partie est déléguée (US-022, US-025). */
    public function testAdministrationFermee(): void
    {
        $this->creerListes();
        $this->agir(Role::Agent, 'DESG');
        $ouvertes = [];
        foreach ($this->routes() as $nom => $route) {
            if (str_starts_with($route->getPath(), '/api/admin')) {
                $this->appeler($nom, $route);
                if (403 !== $this->client->getResponse()->getStatusCode()) {
                    $ouvertes[] = $nom;
                }
            }
        }
        self::assertSame([], $ouvertes);
    }

    /** Une adresse renommée ne doit pas perdre sa limite de débit. */
    public function testAdressesLimitees(): void
    {
        self::assertSame([], array_values(array_diff([...DebitParCompte::FICHIERS_PRODUITS, ...DebitParCompte::FICHIERS_RECUS, ...self::SANS_ECRITURE], array_keys($this->routes()))));
    }
}
