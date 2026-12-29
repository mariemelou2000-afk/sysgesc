<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\ApiTestCase;
use App\Tests\JeuRoutes;
use App\Utilisateur\Role;

/** US-080, revue des accès : adresses atteintes par un compte établissement et par un compte en lecture seule. */
final class AccesRoutesComptesTest extends ApiTestCase
{
    use JeuRoutes;

    /** Un compte établissement n'atteint aucune adresse prévue pour les agents (US-023). */
    public function testCompteEtablissement(): void
    {
        $this->creerListes();
        $fiche = $this->creerFiche();
        $this->agirPourEtablissement($fiche);
        $refusees = $ouvertes = [];
        foreach ($this->routes() as $nom => $route) {
            if (\in_array($nom, self::PUBLIQUES, true)) {
                continue;
            }
            $this->appeler($nom, $route, $fiche);
            403 === $this->client->getResponse()->getStatusCode() ? $refusees[] = $nom : $ouvertes[] = $nom;
        }
        foreach (['api_etablissements_creer', 'api_etablissements_identite', 'api_etablissements_statut', 'api_dossier_validation', 'api_recherche_etablissements', 'api_exports_demander', 'api_proximite_chercher', 'api_imports_deposer', 'api_attestations_generer', 'api_extensions_techniques_chercher'] as $interdite) {
            self::assertContains($interdite, $refusees);
        }
        self::assertSame([], array_values(array_filter($ouvertes, static fn (string $nom): bool => 1 !== preg_match('/^api_(session|notifications|carte$|etablissements_)/', $nom))));
    }

    /** Lecture seule sur tout le pays : aucune écriture sur une fiche qu'il voit pourtant. */
    public function testConsultation(): void
    {
        $this->creerListes();
        $fiche = $this->creerFiche();
        $this->agir(Role::Consultation, '*');
        $this->client->request('GET', self::ADRESSE.'/'.$fiche->getId());
        self::assertResponseIsSuccessful();

        $ouvertes = [];
        foreach ($this->routes() as $nom => $route) {
            if (['GET'] === array_diff($route->getMethods(), ['HEAD']) || \in_array($nom, [...self::PUBLIQUES, ...self::SANS_ECRITURE], true)) {
                continue;
            }
            $this->appeler($nom, $route, $fiche);
            // 404 : la pièce ou la photo n'existe pas ; 422 et 400 : la saisie est lue avant le droit. Aucun ne modifie quoi que ce soit.
            if ($this->client->getResponse()->isSuccessful() || $this->client->getResponse()->isServerError()) {
                $ouvertes[] = $nom;
            }
        }
        self::assertSame([], $ouvertes);
    }
}
