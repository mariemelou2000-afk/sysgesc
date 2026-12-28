<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Codification\Entity\RegleCodeType;
use App\Referentiel\Entity\Direction;
use App\Referentiel\Entity\ListeDiverse;
use App\Referentiel\Entity\Ordre;
use App\Referentiel\Entity\Referentiel;
use App\Referentiel\Entity\Region;
use App\Referentiel\Entity\TypeEnseignement;
use App\Referentiel\Secteur;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Name\OptionallyQualifiedName;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/** US-010 : tables de docs/04 §1 et §2, telles que créées par les migrations. */
final class SchemaReferentielsTest extends KernelTestCase
{
    private const array GABARIT_R = [
        'region', 'departement', 'arrondissement', 'direction', 'ordre', 'type_enseignement', 'branche',
        'sous_systeme', 'mode_fonctionnement', 'cycle', 'regime', 'zone', 'statut_etablissement',
        'raison_non_fonctionnel', 'nature_technique', 'type_acte', 'type_extension', 'type_piece',
        'categorie_media', 'type_local', 'commodite', 'liste_diverse', 'famille_niveau', 'niveau',
        'option_niveau', 'specialite', 'unite_organisationnelle', 'champ_filtrable',
    ];
    private const array AUTRES = [
        'regle_code_type', 'type_enseignement_famille', 'specialite_nature', 'delegation_referentiel',
        'codification_version', 'sequence_matricule',
    ];

    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
    }

    public function testToutesLesTablesExistent(): void
    {
        $tables = array_map(
            static fn (OptionallyQualifiedName $nom): string => $nom->getUnqualifiedName()->getValue(),
            $this->em->getConnection()->createSchemaManager()->introspectTableNames(),
        );

        self::assertSame([], array_diff([...self::GABARIT_R, ...self::AUTRES], $tables));
    }

    public function testChaqueReferentielSuitLeGabaritAvecUnCodeUnique(): void
    {
        $tables = [];
        foreach ($this->em->getMetadataFactory()->getAllMetadata() as $meta) {
            if (!is_subclass_of($meta->getName(), Referentiel::class)) {
                continue;
            }
            $table = $tables[] = $meta->getTableName();
            self::assertNotSame('', $table);
            $colonnes = array_map(
                static fn (Column $colonne): string => $colonne->getObjectName()->getIdentifier()->getValue(),
                $this->em->getConnection()->createSchemaManager()->introspectTableColumnsByUnquotedName($table),
            );
            self::assertSame([], array_diff(['id', 'code', 'libelle_fr', 'libelle_en', 'actif', 'rang'], $colonnes), $table);

            $index = 'liste_diverse' === $table ? 'liste,code' : 'code';
            self::assertContains($index, $this->em->getConnection()->fetchFirstColumn(
                'SELECT GROUP_CONCAT(column_name ORDER BY seq_in_index) FROM information_schema.statistics
                 WHERE table_schema = DATABASE() AND table_name = ? AND non_unique = 0 GROUP BY index_name',
                [$table],
            ), "Code non unique : $table");
        }

        self::assertEqualsCanonicalizing(self::GABARIT_R, $tables);
    }

    public function testLaMigrationCorrespondAuxEntites(): void
    {
        $ecarts = array_filter(
            (new SchemaTool($this->em))->getUpdateSchemaSql($this->em->getMetadataFactory()->getAllMetadata()),
            // Entités de test, sans table permanente, et table interne des migrations.
            static fn (string $sql): bool => !str_contains($sql, 'essai_') && !str_contains($sql, 'doctrine_migration_versions'),
        );

        self::assertSame([], array_values($ecarts));
    }

    public function testUnCodeEnDoubleEstRefuse(): void
    {
        $this->em->persist(new Direction('ESSAI', 'Première', null));
        $this->em->persist(new Direction('ESSAI', 'Seconde', null));

        $this->expectException(UniqueConstraintViolationException::class);
        $this->em->flush();
    }

    public function testUnCodeDuMatriculeEnDoubleEstRefuse(): void
    {
        $this->em->persist(new Region('ESSAI_1', 'Première', null, 'Z'));
        $this->em->persist(new Region('ESSAI_2', 'Seconde', null, 'Z'));

        $this->expectException(UniqueConstraintViolationException::class);
        $this->em->flush();
    }

    public function testDesOrdresPeuventPartagerUnCodeDuMatricule(): void
    {
        $this->em->persist(new Ordre('ESSAI_1', 'Premier', null, Secteur::Prive, 'Z'));
        $this->em->persist(new Ordre('ESSAI_2', 'Second', null, Secteur::Prive, 'Z'));
        $this->em->flush();

        self::assertCount(2, $this->em->getRepository(Ordre::class)->findBy(['codeMatricule' => 'Z']));
    }

    public function testUnChoixEstUniqueDansSaListeSeulement(): void
    {
        $this->em->persist(new ListeDiverse('AUTRE', 'Autre', null, 'ESSAI_1'));
        $this->em->persist(new ListeDiverse('AUTRE', 'Autre', null, 'ESSAI_2'));
        $this->em->flush();
        $this->em->persist(new ListeDiverse('AUTRE', 'Autre', null, 'ESSAI_1'));

        $this->expectException(UniqueConstraintViolationException::class);
        $this->em->flush();
    }

    public function testUneSeuleRegleParTypeEtCombinaison(): void
    {
        $direction = new Direction('ESSAI', 'Direction', null);
        $type = new TypeEnseignement('ESSAI', 'Type', null, $direction);
        $this->em->persist($direction);
        $this->em->persist($type);
        $this->em->persist(new RegleCodeType($type, 'A+B', 'Z1'));
        $this->em->persist(new RegleCodeType($type, 'A+B', 'Z2'));

        $this->expectException(UniqueConstraintViolationException::class);
        $this->em->flush();
    }

    /** Une option porte sur un niveau ou sur une famille : ni aucun, ni les deux. */
    #[TestWith(['NULL', 'NULL'])]
    #[TestWith(['1', '1'])]
    public function testUneOptionAExactementUnePortee(string $niveau, string $famille): void
    {
        $this->refuse(
            "INSERT INTO option_niveau (code, libelle_fr, niveau_id, famille_niveau_id) VALUES ('ESSAI', 'Essai', $niveau, $famille)",
            'chk_option_niveau_portee',
        );
    }

    #[TestWith([1, 10000])]
    #[TestWith([1, -1])]
    #[TestWith([2, 0])]
    public function testLaSequenceAUneSeuleLigneEtQuatreChiffres(int $id, int $valeur): void
    {
        $this->refuse("INSERT INTO sequence_matricule (id, derniere_valeur) VALUES ($id, $valeur)", 'chk_sequence_matricule');
    }

    private function refuse(string $sql, string $contrainte): void
    {
        $this->expectException(DriverException::class);
        $this->expectExceptionMessage($contrainte);
        $this->em->getConnection()->executeStatement($sql);
    }
}
