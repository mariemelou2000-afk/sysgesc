<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Acces\Droits;
use App\Acces\FiltrePerimetre;
use App\Acces\Permission;
use App\Referentiel\Entity\Ordre;
use App\Referentiel\Entity\TypeEnseignement;
use App\Referentiel\Secteur;
use App\Tests\ApiTestCase;
use App\Tests\Cibles\EssaiEtablissement;
use App\Tests\JeuDirections;
use App\Utilisateur\Entity\Utilisateur;
use App\Utilisateur\Role;
use Doctrine\Bundle\DoctrineBundle\Mapping\MappingDriver;
use Doctrine\ORM\Mapping\Driver\AttributeDriver;
use Doctrine\Persistence\Mapping\Driver\MappingDriverChain;
use PHPUnit\Framework\Attributes\DataProvider;

/** US-021 : le filtre des listes et le Voter donnent toujours la même réponse. */
final class FiltrePerimetreTest extends ApiTestCase
{
    use JeuDirections;

    protected function setUp(): void
    {
        parent::setUp();
        $pilotes = $this->em()->getConfiguration()->getMetadataDriverImpl();
        if ($pilotes instanceof MappingDriver) {
            $pilotes = $pilotes->getDriver();
        }
        self::assertInstanceOf(MappingDriverChain::class, $pilotes);
        $pilotes->addDriver(new AttributeDriver([__DIR__.'/../Cibles']), 'App\Tests\Cibles');
        // Table temporaire : elle ne valide pas la transaction du test.
        $this->em()->getConnection()->executeStatement('CREATE TEMPORARY TABLE IF NOT EXISTS essai_etablissement (id INT AUTO_INCREMENT PRIMARY KEY, type_enseignement_id INT, ordre_id INT, direction_courante_id INT, direction_creation_id INT, branche_id INT)');
        $this->creerDirections();
    }

    /** @param list<string> $lignes */
    #[DataProvider('comptes')]
    public function testMemeReponseQueLeVoter(Role $role, array $lignes): void
    {
        $cibles = $this->creerCibles();
        $compte = $this->delimiter($this->creerUtilisateur(role: $role), ...$lignes);
        if (Role::Etablissement === $role) {
            $compte->lierEtablissement((int) $cibles[7]->id);
        }

        foreach ([Permission::EtablissementVoir, Permission::EtablissementModifier, Permission::EtablissementExporter] as $permission) {
            $attendus = array_values(array_filter($cibles, static fn (EssaiEtablissement $c) => self::getContainer()->get(Droits::class)->permet($compte, $permission, $c)));
            self::assertSame(array_column($attendus, 'id'), $this->filtrer($compte, $permission), $permission->value);
        }
    }

    /** @return iterable<string, array{Role, list<string>}> */
    public static function comptes(): iterable
    {
        foreach ([
            [], ['DESG'], ['DESG/PRIVE'], ['DESTP/PUBLIC'], ['DEN//NORMAL_GENERAL'], ['DEN/PRIVE/NORMAL_TECHNIQUE'],
            ['*'], ['*', 'DESG/PUBLIC'], ['DESG/PRIVE', 'DEN/PUBLIC/NORMAL_GENERAL', 'DESTP'],
        ] as $lignes) {
            yield 'agent '.implode(' + ', $lignes) => [Role::Agent, $lignes];
        }
        yield 'consultation' => [Role::Consultation, ['DESG', '*']];
        yield 'super-administrateur' => [Role::SuperAdmin, []];
        yield 'établissement' => [Role::Etablissement, []];
    }

    /** Une condition déjà présente dans la requête n'est ni perdue ni contournée. */
    public function testSAjouteAuxAutresFiltres(): void
    {
        $cibles = $this->creerCibles();
        $compte = $this->delimiter($this->creerUtilisateur(), 'DESG', 'DEN');
        self::assertNotSame([], $this->filtrer($compte, Permission::EtablissementVoir));
        self::assertSame([$cibles[0]->id], $this->filtrer($compte, Permission::EtablissementVoir, 'e.id = '.$cibles[0]->id.' OR 1 = 0'));
    }

    public function testUnePermissionSansEtablissementEstUneErreur(): void
    {
        $this->expectException(\LogicException::class);
        $this->filtrer($this->creerUtilisateur(), Permission::ProximiteVerifier);
    }

    /** @return list<int> */
    private function filtrer(Utilisateur $compte, Permission $permission, string $autre = '1 = 1'): array
    {
        $requete = $this->em()->createQueryBuilder()->select('e.id')->from(EssaiEtablissement::class, 'e')->where($autre)->orderBy('e.id');
        self::getContainer()->get(FiltrePerimetre::class)->appliquer($requete, 'e', $compte, $permission);
        /** @var list<int> $ids */
        $ids = $requete->getQuery()->getSingleColumnResult();

        return $ids;
    }

    /** @return list<EssaiEtablissement> toutes les combinaisons de directions, secteur et branche */
    private function creerCibles(): array
    {
        $type = new TypeEnseignement('ESSAI', 'Essai', null, $this->directions['DESG']);
        $this->em()->persist($type);
        $cibles = [];
        foreach ([Secteur::Public, Secteur::Prive] as $rang => $secteur) {
            $this->em()->persist($ordre = new Ordre($secteur->value, $secteur->value, null, $secteur, (string) $rang));
            foreach ($this->directions as $courante) {
                foreach ($this->directions as $creation) {
                    foreach ([null, ...array_values($this->branches)] as $branche) {
                        $this->em()->persist($cibles[] = new EssaiEtablissement($type, $ordre, $courante, $creation, $branche));
                    }
                }
            }
        }
        $this->em()->flush();

        return $cibles;
    }
}
