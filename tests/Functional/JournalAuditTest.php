<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Audit\ActeurAudit;
use App\Audit\ActionAudit;
use App\Audit\Attribut\DonneeSensible;
use App\Audit\Attribut\NonAudite;
use App\Audit\Entity\JournalAudit;
use App\Tests\Entites\EssaiEtiquette;
use App\Tests\Entites\EssaiFiche;
use App\Tests\Entites\EssaiTechnique;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\DBAL\Exception as ErreurBase;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\UserInterface;

final class JournalAuditTest extends KernelTestCase
{
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->em = self::getContainer()->get(EntityManagerInterface::class);

        // Tables temporaires : elles ne valident pas la transaction du test et disparaissent avec la connexion.
        foreach ([
            'essai_etiquette (id INT AUTO_INCREMENT PRIMARY KEY, nom VARCHAR(255) NOT NULL UNIQUE)',
            'essai_fiche (id INT AUTO_INCREMENT PRIMARY KEY, nom VARCHAR(255) NOT NULL, date_ouverture DATETIME, choix VARCHAR(255) NOT NULL, mot_de_passe VARCHAR(255) NOT NULL, principale_id INT)',
            'essai_fiche_etiquette (fiche_id INT NOT NULL, etiquette_id INT NOT NULL, PRIMARY KEY (fiche_id, etiquette_id))',
            'essai_technique (id INT AUTO_INCREMENT PRIMARY KEY)',
        ] as $table) {
            $this->em->getConnection()->executeStatement("CREATE TEMPORARY TABLE IF NOT EXISTS $table");
        }
    }

    public function testCreation(): void
    {
        $etiquette = $this->enregistrer(new EssaiEtiquette('Zone A'));
        $fiche = new EssaiFiche('Lycée d’Okola');
        $fiche->dateOuverture = new \DateTimeImmutable('2020-09-01T00:00:00Z');
        $fiche->principale = $etiquette;
        $fiche->etiquettes->add($etiquette);
        $this->enregistrer($fiche);

        $entree = $this->derniere();
        self::assertSame(ActionAudit::Creation, $entree->getAction());
        self::assertSame('essai_fiche', $entree->getEntite());
        self::assertSame((string) $fiche->id, $entree->getEntiteId());
        self::assertNull($entree->getAvant());
        self::assertEquals([
            'id' => $fiche->id,
            'nom' => 'Lycée d’Okola',
            'date_ouverture' => '2020-09-01T00:00:00+00:00',
            'choix' => 'CREATION',
            'mot_de_passe' => '[masqué]',
            'principale_id' => (string) $etiquette->id,
            'etiquettes' => [(string) $etiquette->id],
        ], $entree->getApres());
        self::assertEqualsWithDelta(time(), $entree->getCreeLe()->getTimestamp(), 5);
    }

    public function testModificationNeRetientQueLesChampsChanges(): void
    {
        $fiche = $this->enregistrer(new EssaiFiche('Avant'));
        $fiche->nom = 'Après';
        $fiche->motDePasse = 'secret-nouveau';
        $this->em->flush();

        $entree = $this->derniere();
        self::assertSame(ActionAudit::Modification, $entree->getAction());
        self::assertEquals(['nom' => 'Avant', 'mot_de_passe' => '[masqué]'], $entree->getAvant());
        self::assertEquals(['nom' => 'Après', 'mot_de_passe' => '[masqué]'], $entree->getApres());

        $nombre = $this->nombre();
        $this->em->flush();
        self::assertSame($nombre, $this->nombre(), 'Rien ne change : aucune entrée.');
    }

    public function testSuppression(): void
    {
        $fiche = $this->enregistrer(new EssaiFiche('Supprimée'));
        $identifiant = (string) $fiche->id;
        $this->em->remove($fiche);
        $this->em->flush();

        $entree = $this->derniere();
        self::assertSame(ActionAudit::Suppression, $entree->getAction());
        self::assertSame($identifiant, $entree->getEntiteId());
        self::assertSame('Supprimée', $entree->getAvant()['nom'] ?? null);
        self::assertNull($entree->getApres());
    }

    public function testSuppressionParReference(): void
    {
        $identifiant = $this->enregistrer(new EssaiFiche('Proxy'))->id;
        $this->em->clear();
        $this->em->remove($this->em->getReference(EssaiFiche::class, $identifiant) ?? self::fail());
        $this->em->flush();

        self::assertSame((string) $identifiant, $this->derniere()->getEntiteId());
        self::assertSame('Proxy', $this->derniere()->getAvant()['nom'] ?? null);
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function testRelationPlusieursAPlusieurs(bool $remplacee): void
    {
        $a = $this->enregistrer(new EssaiEtiquette('A'));
        $b = $this->enregistrer(new EssaiEtiquette('B'));
        $fiche = new EssaiFiche('Liaisons');
        $fiche->etiquettes->add($a);
        $this->enregistrer($fiche);
        $nombre = $this->nombre();

        if ($remplacee) {
            $fiche->etiquettes = new ArrayCollection([$b]);
        } else {
            $fiche->etiquettes->removeElement($a);
            $fiche->etiquettes->add($b);
        }
        $this->em->flush();

        self::assertSame($nombre + 1, $this->nombre());
        self::assertSame(ActionAudit::Modification, $this->derniere()->getAction());
        self::assertSame(['etiquettes' => [(string) $a->id]], $this->derniere()->getAvant());
        self::assertSame(['etiquettes' => [(string) $b->id]], $this->derniere()->getApres());
    }

    public function testUneSeuleEntreePourUnChampEtUneRelation(): void
    {
        $a = $this->enregistrer(new EssaiEtiquette('A'));
        $fiche = $this->enregistrer(new EssaiFiche('Avant'));
        $nombre = $this->nombre();

        $fiche->nom = 'Après';
        $fiche->etiquettes->add($a);
        $this->em->flush();

        self::assertSame($nombre + 1, $this->nombre());
        self::assertEquals(['nom' => 'Avant', 'etiquettes' => []], $this->derniere()->getAvant());
        self::assertEquals(['nom' => 'Après', 'etiquettes' => [(string) $a->id]], $this->derniere()->getApres());

        // La suivante ne reprend rien de la précédente.
        $fiche->nom = 'Encore';
        $this->em->flush();
        self::assertSame(['nom' => 'Encore'], $this->derniere()->getApres());
    }

    public function testUneEcritureAnnuleeNeLaisseAucuneTrace(): void
    {
        $this->enregistrer(new EssaiEtiquette('Unique'));
        $nombre = $this->nombre();

        try {
            $this->em->persist(new EssaiFiche('Écrite avant l’échec'));
            $this->em->persist(new EssaiEtiquette('Unique'));
            $this->em->flush();
            self::fail('Le doublon aurait dû être refusé.');
        } catch (ErreurBase\UniqueConstraintViolationException) {
            self::assertSame($nombre, $this->nombre());
        }
    }

    public function testUtilisateurEtAdresse(): void
    {
        $utilisateur = new class implements UserInterface, ActeurAudit {
            public function getId(): int
            {
                return 42;
            }

            public function getRoles(): array
            {
                return [];
            }

            public function eraseCredentials(): void
            {
            }

            public function getUserIdentifier(): string
            {
                return 'agent';
            }
        };
        self::getContainer()->get(TokenStorageInterface::class)->setToken(new UsernamePasswordToken($utilisateur, 'main'));
        self::getContainer()->get(RequestStack::class)->push(Request::create('/', server: ['REMOTE_ADDR' => '192.0.2.7']));
        $this->enregistrer(new EssaiEtiquette('Par un agent'));

        self::assertSame(42, $this->derniere()->getUtilisateurId());
        self::assertSame('192.0.2.7', $this->derniere()->getIp());
    }

    public function testHorsRequeteNiUtilisateurNiAdresse(): void
    {
        $this->enregistrer(new EssaiEtiquette('Par une commande'));

        self::assertNull($this->derniere()->getUtilisateurId());
        self::assertNull($this->derniere()->getIp());
    }

    public function testUneEntiteTechniqueNEstPasAuditee(): void
    {
        $nombre = $this->nombre();
        $this->enregistrer(new EssaiTechnique());

        self::assertSame($nombre, $this->nombre());
    }

    #[TestWith(["UPDATE journal_audit SET entite = 'falsifiée'", 'non modifiable'])]
    #[TestWith(['DELETE FROM journal_audit', 'non supprimable'])]
    public function testLaBaseRefuseDeToucherAuJournal(string $requete, string $message): void
    {
        $this->enregistrer(new EssaiEtiquette('Protégée'));

        $this->expectException(ErreurBase::class);
        $this->expectExceptionMessage($message);
        $this->em->getConnection()->executeStatement($requete);
    }

    public function testLesChampsSecretsSontDeclaresSensibles(): void
    {
        $oublis = [];
        foreach ($this->em->getMetadataFactory()->getAllMetadata() as $meta) {
            if ([] !== $meta->getReflectionClass()->getAttributes(NonAudite::class)) {
                continue;
            }
            foreach ($meta->getReflectionClass()->getProperties() as $propriete) {
                if (1 === preg_match('/mot_?de_?passe|jeton|secret|token|password/i', $propriete->getName())
                    && [] === $propriete->getAttributes(DonneeSensible::class)) {
                    $oublis[] = $meta->getName().'::'.$propriete->getName();
                }
            }
        }

        self::assertSame([], $oublis, 'Ajouter #[DonneeSensible] à ces propriétés.');
    }

    public function testLesMigrationsCorrespondentAuxEntites(): void
    {
        $metadonnees = array_values(array_filter(
            $this->em->getMetadataFactory()->getAllMetadata(),
            static fn ($meta): bool => !str_starts_with($meta->getName(), 'App\\Tests\\'),
        ));
        $ecarts = array_filter(
            (new SchemaTool($this->em))->getUpdateSchemaSql($metadonnees),
            static fn (string $sql): bool => !str_contains($sql, 'doctrine_migration_versions') && !str_contains($sql, 'essai_'),
        );

        self::assertSame([], $ecarts);
    }

    public function testToutesLesTablesSontTransactionnelles(): void
    {
        $autres = $this->em->getConnection()->fetchFirstColumn(
            "SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE' AND engine <> 'InnoDB'",
        );

        self::assertSame([], $autres);
    }

    /**
     * @template T of object
     *
     * @param T $entite
     *
     * @return T
     */
    private function enregistrer(object $entite): object
    {
        $this->em->persist($entite);
        $this->em->flush();

        return $entite;
    }

    private function derniere(): JournalAudit
    {
        return $this->em->getRepository(JournalAudit::class)->findOneBy([], ['id' => 'DESC']) ?? self::fail('Journal vide.');
    }

    private function nombre(): int
    {
        return $this->em->getRepository(JournalAudit::class)->count();
    }
}
