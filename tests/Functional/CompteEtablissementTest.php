<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\ApiTestCase;
use App\Utilisateur\Role;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouterInterface;

/** US-023 : un compte ETABLISSEMENT n'atteint que les adresses qui lui sont ouvertes. */
final class CompteEtablissementTest extends ApiTestCase
{
    /** Ouvertes à tous, connectés ou non (voir config/packages/security.yaml). */
    private const string PUBLIQUES = '#^/api/((health|session|connexion|deconnexion)$|mot-de-passe/|verifier/|inscription(/|$)|docs)#';
    /** Recopiées d'AccesApiVoter : l'ouverture d'une adresse se décide à deux endroits. */
    private const array OUVERTES = [
        'api_session_langue', 'api_session_mot_de_passe',
        'api_notifications', 'api_notifications_nombre', 'api_notifications_lire', 'api_notifications_tout_lire',
        'api_notifications_preferences', 'api_notifications_regler',
        'api_etablissements_lire', 'api_etablissements_pdf', 'api_etablissements_contacts', 'api_etablissements_devise', 'api_etablissements_chefs',
        'api_etablissements_classes_proposees', 'api_etablissements_classes',
        'api_etablissements_equipements_proposes', 'api_etablissements_equipements',
        'api_etablissements_medias_proposes', 'api_etablissements_medias_ajouter', 'api_etablissements_medias_legender',
        'api_etablissements_medias_supprimer', 'api_etablissements_medias_fichier', 'api_etablissements_medias_miniature',
        'api_etablissements_position', 'api_carte',
    ];

    /** Parcourt toutes les routes : une adresse ajoutée plus tard est contrôlée d'office. */
    public function testToutesLesAutresAdressesSontRefusees(): void
    {
        $this->creerUtilisateur(role: Role::Etablissement);
        $this->connecter();
        self::assertResponseIsSuccessful();
        $jeton = $this->session()['jeton_csrf'];

        $controlees = 0;
        foreach ($this->routes() as $nom => [$methode, $adresse]) {
            $this->client->jsonRequest($methode, $adresse, [], ['HTTP_X_CSRF_TOKEN' => $jeton]);
            if (\in_array($nom, self::OUVERTES, true)) {
                self::assertNotSame(403, $this->client->getResponse()->getStatusCode(), $nom);
                continue;
            }
            self::assertResponseStatusCodeSame(403, "$nom : $methode $adresse");
            ++$controlees;
        }
        self::assertGreaterThan(20, $controlees);
    }

    public function testUnAnonymeEstInviteASeConnecter(): void
    {
        $jeton = $this->session()['jeton_csrf'];
        foreach ($this->routes() as $nom => [$methode, $adresse]) {
            $this->client->jsonRequest($methode, $adresse, [], ['HTTP_X_CSRF_TOKEN' => $jeton]);
            self::assertResponseStatusCodeSame(401, $nom);
        }
    }

    public function testChoisirSaLangue(): void
    {
        $this->creerUtilisateur(role: Role::Etablissement);
        $this->connecter();
        $this->envoyer('PUT', '/api/session/langue', ['langue' => 'en']);
        self::assertResponseIsSuccessful();
    }

    /** @return iterable<string, array{string, string}> routes de l'API qui ne sont pas publiques */
    private function routes(): iterable
    {
        foreach (self::getContainer()->get(RouterInterface::class)->getRouteCollection() as $nom => $route) {
            /** @var Route $route */
            $adresse = (string) preg_replace('/\.?\{_format\}/', '', $route->getPath());
            $adresse = (string) preg_replace(['/\{id\}/', '/\{status\}/', '/\{liste\}/', '/\{index\}/', '/\{type\}/', '/\{canal\}/', '/\{format\}/', '/\{piece\}/', '/\{position\}/', '/\{attestation\}/', '/\{version\}/', '/\{rang\}/', '/\{media\}/', '/\{acte\}/'], ['1', '404', 'ordre', 'index', 'INCONNU', 'COURRIEL', 'csv', '1', '1', '1', '1', '1', '1', '1'], $adresse);
            if (str_starts_with($adresse, '/api') && 1 !== preg_match(self::PUBLIQUES, $adresse)) {
                yield $nom => [$route->getMethods()[0] ?? 'GET', $adresse];
            }
        }
    }
}
