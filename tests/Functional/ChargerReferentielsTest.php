<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Audit\Entity\JournalAudit;
use App\Codification\Entity\CodificationVersion;
use App\Codification\Entity\RegleCodeType;
use App\Codification\Versions;
use App\Commun\Erreur\ErreurMetier;
use App\Import\Entity\AliasImport;
use App\Recherche\SynchronisationFiltres;
use App\Referentiel\Chargement\ChargeurReferentiels;
use App\Referentiel\Chargement\LecteurCsv;
use App\Referentiel\EffetExtension;
use App\Referentiel\Entity\Arrondissement;
use App\Referentiel\Entity\Commodite;
use App\Referentiel\Entity\DelegationReferentiel;
use App\Referentiel\Entity\Departement;
use App\Referentiel\Entity\ListeDiverse;
use App\Referentiel\Entity\Niveau;
use App\Referentiel\Entity\OptionNiveau;
use App\Referentiel\Entity\Referentiel;
use App\Referentiel\Entity\Regime;
use App\Referentiel\Entity\Region;
use App\Referentiel\Entity\Specialite;
use App\Referentiel\Entity\StatutEtablissement;
use App\Referentiel\Entity\TypeEnseignement;
use App\Referentiel\Entity\TypeExtension;
use App\Referentiel\Entity\UniteOrganisationnelle;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;

/** US-011 : chargement de referentiels/*.csv. */
final class ChargerReferentielsTest extends KernelTestCase
{
    private const string DOSSIER = __DIR__.'/../../referentiels';

    private EntityManagerInterface $em;
    private ?string $copie = null;

    protected function setUp(): void
    {
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
    }

    protected function tearDown(): void
    {
        if (null !== $this->copie) {
            (new Filesystem())->remove($this->copie);
        }
        parent::tearDown();
    }

    public function testPremierChargement(): void
    {
        $this->executer();

        foreach ([Region::class => 10, Departement::class => 58, Arrondissement::class => 353, Specialite::class => 95] as $classe => $nombre) {
            self::assertSame($nombre, $this->em->getRepository($classe)->count(), $classe);
        }

        // Aucune ligne perdue, dans aucun fichier.
        foreach ($this->em->getMetadataFactory()->getAllMetadata() as $meta) {
            if (is_subclass_of($meta->getName(), Referentiel::class)) {
                if (UniteOrganisationnelle::class === $meta->getName()) {
                    continue; // Livrée vide : libellés officiels attendus (docs/12, question C3).
                }
                $elements = $this->em->getRepository($meta->getName())->findAll();
                self::assertNotEmpty($elements, $meta->getName());
                self::assertSame([], array_filter($elements, static fn (Referentiel $e): bool => !$e->estInitial()));
            }
        }

        $aVerifier = array_map(static fn (Referentiel $e): string => $e->getCode(), [
            ...$this->em->getRepository(Departement::class)->findBy(['aVerifier' => true]),
            ...$this->em->getRepository(Arrondissement::class)->findBy(['aVerifier' => true]),
            ...$this->em->getRepository(Specialite::class)->findBy(['aVerifier' => true]),
        ]);
        self::assertEqualsCanonicalizing(['1I', '0IK', '1CE', '7CC', '9ES', 'TC', 'AG_BI', 'AG_PV', 'AG_TP', 'BP_CF'], $aVerifier);
        self::assertStringContainsString('1CB', (string) $this->trouver(Arrondissement::class, '1CE')->getNote());

        $douala = $this->trouver(Arrondissement::class, '7IH');
        self::assertSame('7IH', $douala->codeMatricule);
        self::assertSame('7', $douala->departement->region->codeMatricule);
        self::assertSame($douala->getLibelleFr(), $douala->getLibelleEn());

        self::assertSame(['GENERAL', 'TECHNIQUE'], $this->codes($this->trouver(TypeEnseignement::class, 'POLYVALENT')->familles));
        self::assertSame(['COMMERCIAL'], $this->codes($this->trouver(Specialite::class, 'ACC_MKT')->natures));
        self::assertSame([], $this->codes($this->trouver(Specialite::class, 'TC')->natures));
        self::assertSame('4EME', $this->trouver(OptionNiveau::class, '4EME_ESP')->getNiveau()?->getCode());
        self::assertNull($this->trouver(Niveau::class, 'N_AN1')->sousSysteme);
        self::assertSame('ELECTRICITE', $this->trouver(Commodite::class, 'SOURCE_ELECTRICITE')->siCommodite?->getCode());
        self::assertSame([true, false], [$this->trouver(Commodite::class, 'INTERNAT_PLACES_FILLES')->siInternat, $this->trouver(Commodite::class, 'INTERNET')->siInternat]);
        self::assertSame([false, true, true], array_map(fn (string $code): bool => $this->trouver(Regime::class, $code)->internat, ['EXTERNAT', 'INTERNAT', 'MIXTE']));
        self::assertCount(4, $this->em->getRepository(ListeDiverse::class)->findBy(['code' => 'AUTRE']));
        self::assertSame(EffetExtension::PassagePolyvalent, $this->trouver(TypeExtension::class, 'AJOUT_ENSEIGNEMENT_TECHNIQUE')->effet);
        self::assertTrue($this->trouver(StatutEtablissement::class, 'OUVERT_FONCTIONNEL')->defautCreation);
        self::assertFalse($this->trouver(StatutEtablissement::class, 'CLANDESTIN')->selectionnableCreation);
        self::assertSame([true, true, false], array_map(fn (string $code): bool => $this->trouver(StatutEtablissement::class, $code)->excluProximite, ['FERME', 'CLANDESTIN', 'NON_FONCTIONNEL']));
        self::assertSame(8, $this->em->getRepository(RegleCodeType::class)->count());

        $actives = $this->em->getRepository(DelegationReferentiel::class)->findBy(['actif' => true]);
        self::assertCount(1, $actives);
        self::assertSame('DEN', $actives[0]->direction->getCode());

        $alias = $this->em->getRepository(AliasImport::class)->findOneBy(['aliasNormalise' => 'KOUPE ET MANENGOUBA']);
        self::assertSame([9, 'departement', '6E'], [$this->em->getRepository(AliasImport::class)->count(), $alias?->getListe(), $alias?->getCibleCode()]);

        self::assertSame(1, $this->em->getRepository(CodificationVersion::class)->findOneBy([])?->getNumero());
        self::assertSame(353, $this->em->getRepository(JournalAudit::class)->count(['entite' => 'arrondissement']));
    }

    public function testRelancerNeCreeAucunDoublonEtGardeLesCorrections(): void
    {
        $this->executer();
        $douala = $this->trouver(Arrondissement::class, '7IH');
        $douala->definirLibelles('Douala corrigé', 'Douala fixed');
        $douala->setActif(false);
        $specialite = $this->trouver(Specialite::class, 'ACC_MKT');
        $specialite->natures->clear();
        // Libellé corrigé, graphie devenue inutile et retirée : le chargement ne s'arrête pas dessus.
        $this->trouver(Departement::class, '5M')->definirLibelles('Nyong et Kéllé', 'Nyong et Kéllé');
        $this->em->remove($this->em->getRepository(AliasImport::class)->findOneBy(['cibleCode' => '5M']) ?? self::fail());
        $this->em->flush();
        $this->em->clear();
        $avant = $this->nombres();

        $sortie = $this->executer('en');

        self::assertStringContainsString('0 items added', $sortie);
        self::assertSame($avant, $this->nombres());
        $this->em->clear();
        $douala = $this->trouver(Arrondissement::class, '7IH');
        self::assertSame('Douala corrigé', $douala->getLibelleFr());
        self::assertFalse($douala->estActif());
        self::assertCount(0, $this->trouver(Specialite::class, 'ACC_MKT')->natures);
    }

    public function testUnNouvelElementAvecCodeCreeUneVersion(): void
    {
        $this->executer();
        $dossier = $this->copier();
        file_put_contents("$dossier/arrondissements.csv", "7IZ,7I,Nouveau,,\n", \FILE_APPEND);

        $bilan = $this->chargeur($dossier)->charger();

        self::assertSame(1, $bilan->totalAjoutes());
        self::assertSame('7IZ', $this->trouver(Arrondissement::class, '7IZ')->codeMatricule);
        self::assertSame(2, $this->em->getRepository(CodificationVersion::class)->count());
    }

    #[TestWith(['delegations_referentiels.csv', "DEN,INCONNUE,oui,\n", 'referentiel.csv.valeur_inconnue', 5])]
    #[TestWith(['delegations_referentiels.csv', "DEN,GENERAL,peut-être,\n", 'referentiel.csv.valeur_inconnue', 5])]
    #[TestWith(['delegations_referentiels.csv', "DEN,GENERAL\n", 'referentiel.csv.ligne_invalide', 5])]
    #[TestWith(['delegations_referentiels.csv', "DEN,GENERAL,,\n", 'referentiel.csv.valeur_absente', 5])]
    public function testUneAnomalieAnnuleToutEtIndiqueLaLigne(string $fichier, string $ajout, string $cle, int $ligne): void
    {
        $dossier = $this->copier();
        file_put_contents("$dossier/$fichier", $ajout, \FILE_APPEND);

        try {
            $this->chargeur($dossier)->charger();
            self::fail('Le chargement aurait dû être refusé.');
        } catch (ErreurMetier $erreur) {
            self::assertSame($cle, $erreur->cle);
            self::assertSame($fichier, $erreur->parametres['fichier']);
            self::assertSame($ligne, $erreur->parametres['ligne']);
        }

        self::assertSame(0, (int) $this->nombre('region'));
    }

    public function testUnFichierAbsentEstSignale(): void
    {
        $dossier = $this->copier();
        unlink("$dossier/regions.csv");

        $this->expectExceptionObject(new ErreurMetier('referentiel.csv.fichier_absent', ['fichier' => 'regions.csv']));
        $this->chargeur($dossier)->charger();
    }

    private function executer(string $langue = 'fr'): string
    {
        self::assertNotNull(self::$kernel);
        $commande = new CommandTester((new Application(self::$kernel))->find('app:referentiels:charger'));
        $commande->execute(['--langue' => $langue]);
        $commande->assertCommandIsSuccessful($commande->getDisplay());

        return $commande->getDisplay();
    }

    private function chargeur(string $dossier): ChargeurReferentiels
    {
        return new ChargeurReferentiels($this->em, new LecteurCsv($dossier), self::getContainer()->get(Versions::class), self::getContainer()->get(SynchronisationFiltres::class));
    }

    /** Copie modifiable des fichiers, supprimée à la fin du test. */
    private function copier(): string
    {
        $this->copie = sys_get_temp_dir().'/sysgesc-'.bin2hex(random_bytes(6));
        (new Filesystem())->mirror(self::DOSSIER, $this->copie);

        return $this->copie;
    }

    /**
     * @template T of Referentiel
     *
     * @param class-string<T> $classe
     *
     * @return T
     */
    private function trouver(string $classe, string $code): Referentiel
    {
        return $this->em->getRepository($classe)->findOneBy(['code' => $code]) ?? self::fail("Absent : $code");
    }

    /**
     * @param iterable<Referentiel> $elements
     *
     * @return list<string>
     */
    private function codes(iterable $elements): array
    {
        $codes = [];
        foreach ($elements as $element) {
            $codes[] = $element->getCode();
        }
        sort($codes);

        return $codes;
    }

    /** @return array<string, mixed> nombre de lignes de chaque table, journal compris */
    private function nombres(): array
    {
        $nombres = [];
        foreach ($this->em->getMetadataFactory()->getAllMetadata() as $meta) {
            if (str_starts_with($meta->getName(), 'App\Tests\\') || $meta->isMappedSuperclass) {
                continue;
            }
            $nombres[$meta->getTableName()] = $this->nombre($meta->getTableName());
        }

        return $nombres;
    }

    private function nombre(string $table): int
    {
        $nombre = $this->em->getConnection()->fetchOne("SELECT COUNT(*) FROM `$table`");

        return is_numeric($nombre) ? (int) $nombre : self::fail($table);
    }
}
