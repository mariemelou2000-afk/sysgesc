<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Codification\CodesMatricule;
use App\Codification\CompteurEtablissements;
use App\Etablissement\Entity\Etablissement;
use App\Tests\ApiTestCase;
use App\Tests\JeuMatricules;
use App\Utilisateur\Role;
use Doctrine\DBAL\Exception\DriverException;

/** US-051 : matricule existant, conservé tel quel (RG-12). */
final class MatriculeImporteTest extends ApiTestCase
{
    use JeuMatricules;

    protected function setUp(): void
    {
        parent::setUp();
        $this->creerCodes();
    }

    /** docs/06 §7 : aller-retour génération → décodage, reporté du jalon 4. */
    public function testAllerRetourGenerationDecodage(): void
    {
        $fiche = $this->immatriculer();
        $lu = $this->codes()->decodeur()->decoder((string) $fiche->getMatricule());
        self::assertSame([true, 4526, 2026], [$lu->estConforme(), $lu->numero, $lu->annee]);
        self::assertSame([false, true], [$fiche->estMatriculeImporte(), $fiche->estMatriculeConforme()]);
        // Mêmes composantes que l'instantané de la génération.
        $repris = $lu->instantane(['ordre' => 'PUBLIC'], new \DateTimeImmutable());
        foreach (['region', 'departement', 'arrondissement', 'ordre', 'type', 'sous_systeme', 'mode', 'cycles', 'numero_ordre', 'annee'] as $cle) {
            self::assertSame(($fiche->getMatriculeInstantane() ?? [])[$cle], $repris[$cle]);
        }
    }

    /** CA : un matricule non conforme est conservé et signalé. */
    public function testNonConformeConserveEtSignale(): void
    {
        $fiche = $this->reprendre('1CB1GSFJP14000099', 4000);
        $this->agir(Role::Agent, 'DESG');
        $this->client->request('GET', self::ADRESSE.'/'.$fiche->getId());
        self::assertSame(['1CB1GSFJP14000099', true, false], [$this->lu('matricule'), $this->lu('matricule_importe'), $this->lu('matricule_conforme')]);
        self::assertNull($fiche->getNumeroOrdre());
    }

    /** Un matricule repris compte comme les autres lors d'un changement de code (RG-72). */
    public function testMatriculeRepris(): void
    {
        $fiche = $this->reprendre('2FA1GSFJP14000099', 4000);
        self::assertSame([4000, 1999, true], [$fiche->getNumeroOrdre(), $fiche->getAnneeOuvertureMatricule(), $fiche->estMatriculeConforme()]);
        \assert(null !== $fiche->arrondissement);
        self::assertSame(1, self::getContainer()->get(CompteurEtablissements::class)->compter($fiche->arrondissement));
    }

    /** docs/12, 28/12/2026 : lisible après la correction d'un code, il reçoit son numéro ; le matricule ne change pas. */
    public function testRelectureApresCorrectionDUnCode(): void
    {
        $fiche = $this->reprendre('1CB1GSFJP14000099', 4000);
        $this->em()->getConnection()->executeStatement("UPDATE arrondissement SET code_matricule = '1CB' WHERE code = 'YAOUNDE_1'");
        $this->em()->clear();
        $fiche = $this->em()->find(Etablissement::class, $fiche->getId()) ?? self::fail();
        $this->appliquer($fiche, '1CB1GSFJP14000099', 4000);
        $this->em()->refresh($fiche);
        self::assertSame(['1CB1GSFJP14000099', 4000, 1999, true], [$fiche->getMatricule(), $fiche->getNumeroOrdre(), $fiche->getAnneeOuvertureMatricule(), $fiche->estMatriculeConforme()]);

        $this->refuseEnBase(['numero_ordre = 4001', 'matricule_conforme = 0', 'matricule_importe = 0', "matricule = '2FA1GSFJP14000099'"]);
        $this->expectException(\LogicException::class);
        $this->appliquer($fiche, '1CB1GSFJP14000099', 4000);
    }

    /** L'exception ne laisse passer ni un autre matricule, ni un numéro sans relecture. */
    public function testLaBaseProtegeUnMatriculeNonConforme(): void
    {
        $this->reprendre('1CB1GSFJP14000099', 4000);
        $this->refuseEnBase(['numero_ordre = 4000', "matricule = '2FA1GSFJP14000099', matricule_conforme = 1", 'matricule_importe = 0']);
    }

    /** Un matricule généré ici n'est jamais « relu ». */
    public function testLaBaseProtegeUnMatriculeGenere(): void
    {
        $this->immatriculer();
        $this->refuseEnBase(['matricule_importe = 1', 'matricule_conforme = 0', 'matricule_conforme = NULL']);
    }

    /** @param list<string> $changements */
    private function refuseEnBase(array $changements): void
    {
        foreach ($changements as $sql) {
            try {
                $this->em()->getConnection()->executeStatement("UPDATE etablissement SET $sql WHERE matricule IS NOT NULL");
                self::fail("Accepté : $sql");
            } catch (DriverException $refus) {
                self::assertStringContainsString('immuable', $refus->getMessage());
            }
        }
    }

    private function reprendre(string $matricule, int $numero): Etablissement
    {
        $fiche = $this->creerFicheComplete();
        $this->appliquer($fiche, $matricule, $numero);

        return $fiche;
    }

    private function appliquer(Etablissement $fiche, string $matricule, int $numero): void
    {
        $lu = $this->codes()->decodeur()->decoder($matricule);
        $fiche->reprendreMatricule($lu, $lu->instantane(['ordre' => 'PUBLIC'], new \DateTimeImmutable()), $numero);
        $this->em()->flush();
    }

    private function codes(): CodesMatricule
    {
        return new CodesMatricule($this->em());
    }
}
