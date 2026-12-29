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

    /**
     * Lecture seule sur tout le pays : aucune écriture sur une fiche qu'il voit pourtant. Seul un refus de droit (403)
     * compte : une saisie incomplète (422) ou un objet absent (404) cacherait un contrôle oublié. Une nouvelle adresse
     * qui lit la saisie avant le droit doit donc recevoir ici une saisie valable.
     */
    public function testConsultation(): void
    {
        $this->creerListes();
        $fiche = $this->creerFiche();
        $this->agir(Role::Consultation, '*');
        $this->client->request('GET', self::ADRESSE.'/'.$fiche->getId());
        self::assertResponseIsSuccessful();

        $identite = ['nom' => 'Essai', 'ordre' => $fiche->getOrdre()->getId()];
        $saisies = [
            'api_etablissements_creer' => $identite, 'api_etablissements_identite' => $identite,
            'api_etablissements_classes' => ['classes' => []], 'api_etablissements_equipements' => ['commodites' => [], 'locaux' => []],
            'api_attestations_generer' => ['numero' => 'N° 1', 'date' => '2026-12-28', 'ville' => 'Yaoundé'],
        ];
        // Toutes les adresses reçoivent ces champs ; chacune ne lit que les siens.
        $commune = ['motif' => 'Essai', 'matricule' => '2FA1GSFJP00012026'];
        $autres = [];
        foreach ($this->routes() as $nom => $route) {
            if (['GET'] === array_diff($route->getMethods(), ['HEAD']) || \in_array($nom, [...self::PUBLIQUES, ...self::SANS_ECRITURE], true)) {
                continue;
            }
            $this->appeler($nom, $route, $fiche, [...$commune, ...$saisies[$nom] ?? []]);
            $statut = $this->client->getResponse()->getStatusCode();
            if (403 !== $statut) {
                $autres[$nom] = $statut;
            }
        }
        // Une demande de compte est cachée, et non refusée, à qui ne la traite pas : DemandesCompteTest::testPerimetre.
        self::assertEquals(['api_demandes_compte_approuver' => 404, 'api_demandes_compte_rejeter' => 404], $autres);
    }
}
