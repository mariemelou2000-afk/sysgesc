<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Commun\Erreur\ErreurMetier;
use App\Etablissement\Entity\Etablissement;
use App\Etablissement\StatutDossier;
use App\Immatriculation\SeparationTaches;
use App\Tests\ApiTestCase;
use App\Tests\JeuMatricules;
use App\Utilisateur\Role;
use PHPUnit\Framework\Attributes\TestWith;

/** US-043 : qui a soumis un dossier ne le valide pas, sauf si l'option est désactivée. */
final class SeparationTachesTest extends ApiTestCase
{
    use JeuMatricules;

    protected function setUp(): void
    {
        parent::setUp();
        $this->creerCodes();
    }

    #[TestWith([Role::Directeur])]
    #[TestWith([Role::SuperAdmin])]
    public function testLeSoumissionnaireNeValidePas(Role $role): void
    {
        $fiche = $this->soumisParLeValidateur($role);
        try {
            $this->valider($fiche);
            self::fail('Refus attendu.');
        } catch (ErreurMetier $refus) {
            self::assertSame(['dossier.validation_par_un_autre', 403], [$refus->cle, $refus->getStatusCode()]);
        }
        $this->em()->refresh($fiche);
        self::assertSame([null, StatutDossier::AValider], [$fiche->getMatricule(), $fiche->getStatutDossier()]);

        $this->validateur = $this->delimiter($this->creerUtilisateur('autre@minesec.test', role: Role::Directeur), 'DESG');
        $this->valider($fiche);
        self::assertSame('2FA1GSFJP14526126', $fiche->getMatricule());
    }

    public function testOptionDesactivee(): void
    {
        self::getContainer()->set(SeparationTaches::class, new SeparationTaches(false));
        $fiche = $this->soumisParLeValidateur(Role::Directeur);
        $this->valider($fiche);
        self::assertSame(StatutDossier::Valide, $fiche->getStatutDossier());
    }

    private function soumisParLeValidateur(Role $role): Etablissement
    {
        $this->validateur = $this->delimiter($this->creerUtilisateur('soumis@minesec.test', role: $role), ...(Role::SuperAdmin === $role ? [] : ['DESG']));
        $fiche = $this->aValider();
        $fiche->getDossier()->noterSoumission($this->validateur, new \DateTimeImmutable());
        $this->em()->flush();

        return $fiche;
    }
}
