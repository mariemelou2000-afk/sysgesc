<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Codification\Entity\SequenceMatricule;
use App\Codification\OrigineSequence;
use App\Sauvegarde\CopieBase;
use App\Tests\ApiTestCase;
use App\Tests\BaseSimultanee;
use App\Tests\JeuEtablissements;
use App\Tests\JeuSauvegardes;
use Doctrine\DBAL\Exception\DriverException;
use Symfony\Component\Filesystem\Filesystem;

/** US-080 : une vraie sauvegarde, remise dans une base vide, puis comparée. */
final class SauvegardeTest extends ApiTestCase
{
    use BaseSimultanee;
    use JeuEtablissements;
    use JeuSauvegardes;

    protected function setUp(): void
    {
        $this->ouvrirBase();
        parent::setUp();
        $this->ouvrirDossier();
    }

    protected function tearDown(): void
    {
        $this->em()->getConnection()->executeStatement('DROP DATABASE IF EXISTS '.$this->cible());
        $this->fermerDossier();
        $this->supprimerBase();
        parent::tearDown();
        $this->reprendreBase();
    }

    public function testSauvegardeRemiseDansUneBaseVide(): void
    {
        $this->creerListes();
        // Ce qui casse une copie mal faite : apostrophes, retours à la ligne, marques de fin, emoji, valeurs vides.
        $nom = "École d'Ébolowa \\ \"A\"\n-- fin\n;; 🏫 ? :x";
        $fiche = $this->creerFiche(nom: $nom);
        $this->em()->find(SequenceMatricule::class, SequenceMatricule::ID)?->initialiser(4526, OrigineSequence::Manuelle, 'Essai', null, new \DateTimeImmutable());
        $this->em()->flush();
        $this->forcer($fiche, "matricule = '2FA1GSFJP45262026', numero_ordre = 4526");
        (new Filesystem())->dumpFile("$this->stockage/pieces/1/a.pdf", 'arrêté');
        (new Filesystem())->dumpFile("$this->stockage/exports/1/b.csv", 'temporaire');
        (new Filesystem())->dumpFile("$this->stockage/perdu.pdf", 'perdu');
        (new Filesystem())->dumpFile("$this->stockage/garde.pdf", 'garde');

        $faite = $this->sauvegardes()->creer();
        self::assertSame(['garde.pdf', 'perdu.pdf', 'pieces/1/a.pdf'], array_keys($faite['fichiers']));
        self::assertSame(4526, $faite['derniere_valeur']);
        self::assertGreaterThan(10, $faite['declencheurs']);

        // Jamais par-dessus une base remplie.
        $this->refuser('base_pleine', fn () => $this->sauvegardes()->restaurer($faite['nom']));

        (new Filesystem())->remove($this->stockage);
        // Une copie abîmée et un fichier déjà présent : signalés, sans empêcher de remettre la base.
        file_put_contents($this->copie('perdu'), 'PERDU');
        (new Filesystem())->dumpFile("$this->stockage/garde.pdf", 'autre');
        $origine = $this->em()->getConnection();
        $origine->executeStatement('CREATE DATABASE '.$this->cible().' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $base = CopieBase::connecter($origine, $this->cible());
        [, $perdus, $differents] = $this->sauvegardes(new CopieBase($base))->restaurer($faite['nom']);
        self::assertSame([['perdu.pdf'], ['garde.pdf']], [$perdus, $differents]);
        self::assertFileDoesNotExist("$this->stockage/perdu.pdf");
        self::assertStringEqualsFile("$this->stockage/garde.pdf", 'autre');

        self::assertStringEqualsFile("$this->stockage/pieces/1/a.pdf", 'arrêté');
        self::assertSame($nom, $base->fetchOne('SELECT nom FROM etablissement'));
        foreach (array_keys($faite['tables']) as $table) {
            if ('sequence_matricule' !== $table) {
                $somme = "CHECKSUM TABLE `$table` EXTENDED";
                self::assertSame($origine->fetchAssociative($somme)['Checksum'] ?? null, $base->fetchAssociative($somme)['Checksum'] ?? null, $table);
            }
            $structure = "SHOW CREATE TABLE `$table`";
            self::assertSame($origine->fetchNumeric($structure), $base->fetchNumeric($structure), $table);
        }
        // Les protections du matricule et du journal sont revenues avec la base.
        foreach (["UPDATE etablissement SET matricule = '2FA1GSFJP99992026'", 'DELETE FROM sequence_matricule'] as $interdit) {
            try {
                $base->executeStatement($interdit);
                self::fail($interdit);
            } catch (DriverException $refus) {
                self::assertSame('45000', $refus->getSQLState());
            }
        }
        // Des numéros ont pu être attribués après la sauvegarde : rien ne se génère avant une confirmation (E07).
        self::assertEquals([4526, 0], $base->fetchNumeric('SELECT derniere_valeur, initialisee FROM sequence_matricule'));
        $base->close();
    }

    private function cible(): string
    {
        return $this->em()->getConnection()->getDatabase().'_remise';
    }
}
