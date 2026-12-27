<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Audit\Entity\JournalAudit;
use App\Commun\Langue\Langue;
use App\Tests\ApiTestCase;
use App\Utilisateur\Role;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

final class CreerSuperAdminTest extends ApiTestCase
{
    public function testLeCompteCreePeutAdministrer(): void
    {
        $commande = $this->lancer([' Admin@MINESEC.test ', 'Atangana', self::MOT_DE_PASSE, self::MOT_DE_PASSE], ['--langue' => 'en']);
        self::assertSame(0, $commande->getStatusCode(), $commande->getDisplay());

        $compte = $this->relire('admin@minesec.test');
        self::assertTrue($compte->estActif());
        self::assertSame('Atangana', $compte->getNom());
        self::assertSame(Role::SuperAdmin, $compte->getRole());
        self::assertSame(Langue::Anglais, $compte->getLangue());
        self::assertNotSame(self::MOT_DE_PASSE, $compte->getPassword());

        $journal = json_encode(array_map(static fn (JournalAudit $entree) => $entree->getApres(), $this->em()->getRepository(JournalAudit::class)->findAll()), \JSON_THROW_ON_ERROR);
        self::assertStringContainsString('admin@minesec.test', $journal);
        self::assertStringNotContainsString(self::MOT_DE_PASSE, $journal.$commande->getDisplay());
        self::assertStringNotContainsString($compte->getPassword(), $journal);

        $this->connecter('admin@minesec.test');
        $this->client->request('GET', '/api/admin/essai');
        self::assertResponseStatusCodeSame(204);
    }

    public function testUnDoublonEstRefuse(): void
    {
        $this->creerUtilisateur();
        $commande = $this->lancer(['AGENT@minesec.test', 'Atangana', self::MOT_DE_PASSE, self::MOT_DE_PASSE]);

        self::assertSame(1, $commande->getStatusCode());
        self::assertStringContainsString('existe déjà', $commande->getDisplay());
        self::assertSame(Role::Agent, $this->relire()->getRole());
    }

    /** @param list<string> $saisies */
    #[DataProvider('saisiesRefusees')]
    public function testSaisieRefusee(array $saisies, string $message): void
    {
        $commande = $this->lancer($saisies);

        self::assertSame(1, $commande->getStatusCode());
        self::assertStringContainsString($message, (string) preg_replace('/\s+/', ' ', $commande->getDisplay()));
        self::assertSame(0, $this->em()->getConnection()->fetchOne('SELECT COUNT(*) FROM utilisateur'));
    }

    /** @return iterable<string, array{list<string>, string}> */
    public static function saisiesRefusees(): iterable
    {
        yield 'adresse invalide' => [['admin'], "n'est pas valide"];
        yield 'nom absent' => [['admin@minesec.test', ' '], 'Renseignez ce champ'];
        yield 'mot de passe court' => [['admin@minesec.test', 'Atangana', 'court'], 'au moins 12 caractères'];
        yield 'mot de passe faible' => [['admin@minesec.test', 'Atangana', 'aaaaaaaaaaaaaa'], 'trop facile à deviner'];
        yield 'confirmation différente' => [['admin@minesec.test', 'Atangana', self::MOT_DE_PASSE, 'autre'], 'sont différents'];
    }

    public function testRefuseSansSaisiePossible(): void
    {
        $commande = $this->lancer([], ['email' => 'admin@minesec.test'], false);

        self::assertSame(1, $commande->getStatusCode());
    }

    /**
     * @param list<string>          $saisies
     * @param array<string, string> $arguments
     */
    private function lancer(array $saisies, array $arguments = [], bool $interactif = true): CommandTester
    {
        $application = new Application($this->client->getKernel());
        $commande = new CommandTester($application->find('app:utilisateur:creer-super-admin'));
        $commande->setInputs($saisies);
        $commande->execute($arguments, ['interactive' => $interactif]);

        return $commande;
    }
}
