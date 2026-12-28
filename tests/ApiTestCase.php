<?php

declare(strict_types=1);

namespace App\Tests;

use App\Commun\Langue\Langue;
use App\Etablissement\Entity\Etablissement;
use App\Referentiel\Entity\Direction;
use App\Referentiel\Entity\Ordre;
use App\Referentiel\Entity\StatutEtablissement;
use App\Referentiel\Entity\TypeEnseignement;
use App\Referentiel\Secteur;
use App\Utilisateur\Entity\Utilisateur;
use App\Utilisateur\Role;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/** Appels à l'API avec le jeton CSRF de la session, comme le fait l'interface. */
abstract class ApiTestCase extends WebTestCase
{
    protected const string MOT_DE_PASSE = 'Okola-Lycee-2026!';

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        self::getContainer()->get('cache.rate_limiter')->clear();
    }

    protected function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    protected function creerUtilisateur(string $email = 'agent@minesec.test', Langue $langue = Langue::Francais, bool $actif = true, Role $role = Role::Agent): Utilisateur
    {
        $utilisateur = new Utilisateur($email, 'Essai', $role, $langue);
        $utilisateur->setActif($actif);
        if (Role::Etablissement === $role) {
            $utilisateur->lierEtablissement((int) $this->creerEtablissementIsole($email)->getId());
        }
        $utilisateur->definirMotDePasse(self::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($utilisateur, self::MOT_DE_PASSE));
        $this->em()->persist($utilisateur);
        $this->em()->flush();

        return $utilisateur;
    }

    /** Avec ses propres listes : ne dépend pas de celles que le test crée. */
    private function creerEtablissementIsole(string $cle): Etablissement
    {
        $code = 'ISOLE_'.strtoupper(hash('crc32b', $cle));
        $direction = new Direction($code, $code, $code);
        $type = new TypeEnseignement($code, $code, $code, $direction);
        $ordre = new Ordre($code, $code, $code, Secteur::Public, '9');
        $statut = $this->em()->getRepository(StatutEtablissement::class)->findOneBy(['code' => StatutEtablissement::OUVERT_FONCTIONNEL])
            ?? new StatutEtablissement(StatutEtablissement::OUVERT_FONCTIONNEL, $code, $code);
        $etablissement = new Etablissement($code, $type, $ordre, null, [], $statut, new \DateTimeImmutable('2020-01-01'), null, new \DateTimeImmutable());
        array_map($this->em()->persist(...), [$direction, $type, $ordre, $statut, $etablissement]);
        $this->em()->flush();

        return $etablissement;
    }

    /** État du compte en base, sans passer par les objets déjà chargés. */
    protected function relire(string $email = 'agent@minesec.test'): Utilisateur
    {
        $this->em()->clear();

        return $this->em()->getRepository(Utilisateur::class)->findOneBy(['email' => $email]) ?? self::fail('Compte absent.');
    }

    /** @return array<mixed> */
    protected function session(): array
    {
        $this->client->request('GET', '/api/session');
        self::assertResponseIsSuccessful();

        return $this->corps();
    }

    /** @param array<string, mixed> $donnees */
    protected function envoyer(string $methode, string $adresse, array $donnees = []): void
    {
        $jeton = $this->session()['jeton_csrf'];
        \assert(\is_string($jeton));
        $this->client->jsonRequest($methode, $adresse, $donnees, ['HTTP_X_CSRF_TOKEN' => $jeton]);
    }

    protected function connecter(string $email = 'agent@minesec.test', string $motDePasse = self::MOT_DE_PASSE): void
    {
        $this->envoyer('POST', '/api/connexion', ['email' => $email, 'mot_de_passe' => $motDePasse]);
    }

    /** @return array<mixed> */
    protected function corps(): array
    {
        $corps = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        \assert(\is_array($corps));

        return $corps;
    }
}
