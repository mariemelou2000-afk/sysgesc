<?php

declare(strict_types=1);

namespace App\Tests;

use App\CompteEtablissement\AntiRobot;
use App\Etablissement\Entity\ChefEtablissement;
use App\Etablissement\Entity\Etablissement;
use App\Etablissement\StatutDossier;
use App\Referentiel\Entity\StatutEtablissement;
use Symfony\Component\Mime\Email;

/** Établissements prêts à créer leur compte, et parcours public d'inscription. */
trait JeuInscriptions
{
    use JeuEtablissements;

    protected const string MATRICULE = '2FA1GSFJP00012026';
    protected const string INSCRIPTION = '/api/inscription';
    protected const string TITULAIRE = 'principal@exemple.cm';
    protected const string CONTACT = 'marie.contact@exemple.cm';

    /** Fiche immatriculée, avec un chef en poste et un contact. */
    protected function creerEligible(string $genre = 'GENERAL/PUBLIC', string $matricule = self::MATRICULE, string $nom = 'Lycée de Mbalmayo'): Etablissement
    {
        $fiche = $this->creerFicheComplete($genre, $nom);
        $fiche->email = self::CONTACT;
        $this->em()->persist(new ChefEtablissement($fiche, 'Mme ESSAI Jeanne Marie', new \DateTimeImmutable('2024-09-01')));
        $this->em()->flush();
        $this->em()->getConnection()->executeStatement('UPDATE etablissement SET matricule = ?, statut_dossier = ? WHERE id = ?', [$matricule, StatutDossier::Valide->value, $fiche->getId()]);
        $this->em()->refresh($fiche);

        return $fiche;
    }

    /** Ce que le navigateur calcule avant d'envoyer un formulaire public. */
    protected function preuve(): string
    {
        $this->client->request('GET', self::INSCRIPTION);
        $defi = $this->corps()['defi'];
        \assert(\is_array($defi) && \is_string($defi['sel']) && \is_int($defi['bits']));
        for ($essai = 0; !AntiRobot::prouve($defi['sel'], (string) $essai, $defi['bits']); ++$essai) {
        }

        return (string) $essai;
    }

    /** @param array<string, string> $changements */
    protected function identifier(array $changements = []): void
    {
        $this->envoyer('POST', self::INSCRIPTION.'/identification', [...['matricule' => self::MATRICULE, 'nom' => 'Lycée de Mbalmayo', 'chef' => 'Jeanne Marie Essai', 'reference' => 'n° 2', 'preuve' => $this->preuve()], ...$changements]);
    }

    protected function codeRecu(): string
    {
        $courriel = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $courriel);
        self::assertSame(1, preg_match('/^(\d{6})\r?$/m', (string) $courriel->getTextBody(), $trouve));

        return $trouve[1];
    }

    protected function jetonRecu(string $page): string
    {
        $courriel = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $courriel);
        self::assertSame(1, preg_match("~$page#(\\w+)~", (string) $courriel->getTextBody(), $trouve), (string) $courriel->getTextBody());

        return $trouve[1];
    }

    /** Étapes 1 et 2. */
    protected function atteindreLeCompte(): void
    {
        $this->identifier();
        self::assertResponseIsSuccessful();
        $this->envoyer('POST', self::INSCRIPTION.'/code', ['code' => $this->codeRecu()]);
        self::assertResponseIsSuccessful();
    }

    /** @param array<string, mixed> $changements */
    protected function demanderCompte(array $changements = []): void
    {
        $this->envoyer('POST', self::INSCRIPTION.'/compte', [...['nom' => 'Essai', 'prenom' => 'Jeanne', 'email' => self::TITULAIRE, 'telephone' => '699 00 11 22', 'mot_de_passe' => self::MOT_DE_PASSE, 'langue' => 'fr', 'conditions' => true], ...$changements]);
    }

    protected function placerStatut(Etablissement $fiche, string $code): void
    {
        $this->em()->getConnection()->executeStatement('UPDATE etablissement SET statut_id = ? WHERE id = ?', [$this->idDe(StatutEtablissement::class, $code), $fiche->getId()]);
        $this->em()->clear();
    }
}
