<?php

declare(strict_types=1);

namespace App\Tests\Volume;

use App\Tests\ApiTestCase;
use App\Tests\JeuMatricules;
use App\Utilisateur\Role;

/** US-081 : les autres écrans d'un répertoire de 10 000 établissements, en moins d'une seconde ; une attestation en moins de 5 (docs/10 §3). */
final class EcransVolumeTest extends ApiTestCase
{
    use JeuMatricules;
    use JeuVolume;

    /** @var list<string> */
    private array $lents = [];

    public function testEcrans(): void
    {
        $this->creerCodes();
        $this->creerNiveaux();
        $this->multiplier();
        $fiche = $this->aValider('Lycée Mesuré');
        $adresse = self::ADRESSE.'/'.$fiche->getId();

        $agent = $this->agir(Role::Responsable, 'DESG')->getId();
        $this->mesurer('fiche', 1, 'GET', $adresse);
        $this->mesurer('classes proposées', 1, 'GET', "$adresse/classes");
        $this->mesurer('voisins du dossier', 1, 'GET', "$adresse/proximite");
        $this->mesurer('validation et matricule', 1, 'POST', "$adresse/dossier/validation");
        $this->mesurer('proximité, 50 km', 1, 'POST', '/api/proximite', ['centre' => 'POINT', 'latitude' => 5.0, 'longitude' => 11.5, 'rayon_m' => 50_000]);
        $this->mesurer('attestation', 5, 'POST', "$adresse/attestations", ['numero' => 'N° 1', 'date' => '2026-12-28', 'ville' => 'Yaoundé']);

        // Un compte par établissement, et 20 000 notifications pour l'agent.
        $base = $this->em()->getConnection();
        $base->executeStatement("INSERT INTO utilisateur (email, mot_de_passe, nom, role, langue, actif, echecs_connexion, suspendu_manuellement, peut_deleguer, peut_gerer_referentiels, etablissement_id, cree_le) SELECT CONCAT('e', e.id, '@etablissement.test'), '', e.nom, 'ETABLISSEMENT', 'fr', 1, 0, 0, 0, 0, e.id, NOW() FROM etablissement e");
        $base->executeStatement("INSERT INTO notification (type, cle_message, parametres, affichee, courriel_tentatives, cree_le, destinataire_utilisateur_id) SELECT 'ESSAI', 'essai', '{}', 1, 0, NOW(), $agent FROM seq_1_to_20000");
        $this->mesurer('demandes de compte', 1, 'GET', '/api/demandes-compte');
        $this->mesurer('notifications', 1, 'GET', '/api/notifications');
        $this->mesurer('notifications, nombre', 1, 'GET', '/api/notifications/nombre');
        // Autour d'une grande ville : 2 000 voisins.
        $base->executeStatement('UPDATE etablissement SET latitude_courante = 3.85 + MOD(id, 97) / 1000, longitude_courante = 11.5 + MOD(id, 89) / 1000 WHERE MOD(id, 5) = 0');
        $this->mesurer('proximité, ville dense', 1, 'POST', '/api/proximite', ['centre' => 'POINT', 'latitude' => 3.9, 'longitude' => 11.54, 'rayon_m' => 50_000]);
        $this->agir(Role::SuperAdmin);
        $this->mesurer('comptes', 1, 'GET', '/api/admin/utilisateurs');
        $this->mesurer('comptes, recherche', 1, 'GET', '/api/admin/utilisateurs?recherche=e999');
        $this->mesurer('séquence', 1, 'GET', '/api/admin/sequence');
        $this->mesurer('arrondissements', 1, 'GET', '/api/admin/referentiels/arrondissement');
        $this->mesurer('modèle d\'import', 5, 'GET', '/api/imports/modele');
        self::assertSame([], $this->lents);
    }

    /** @param array<string, mixed> $donnees */
    private function mesurer(string $nom, int $secondes, string $methode, string $adresse, array $donnees = []): void
    {
        // Le jeton d'abord : seule la requête mesurée compte.
        $jeton = $this->session()['jeton_csrf'];
        \assert(\is_string($jeton));
        $debut = hrtime(true);
        $this->client->jsonRequest($methode, $adresse, $donnees, ['HTTP_X_CSRF_TOKEN' => $jeton]);
        $duree = (hrtime(true) - $debut) / 1e9;
        self::assertResponseIsSuccessful("$nom : ".$this->client->getResponse()->getContent());
        fwrite(\STDERR, \sprintf("\n%-28s %5d ms", $nom, $duree * 1000));
        if ($duree >= $secondes) {
            $this->lents[] = $nom;
        }
    }
}
