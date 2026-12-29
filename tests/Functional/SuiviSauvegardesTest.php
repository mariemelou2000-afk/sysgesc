<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Codification\Sequence;
use App\Commun\Erreur\ErreurMetier;
use App\Tests\ApiTestCase;
use App\Tests\JeuEtablissements;
use App\Tests\JeuSauvegardes;
use App\Utilisateur\Role;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Filesystem\Filesystem;

/** US-080 : sauvegardes gardées, contrôlées, et reprise des immatriculations après une restauration. */
final class SuiviSauvegardesTest extends ApiTestCase
{
    use ClockSensitiveTrait;
    use JeuEtablissements;
    use JeuSauvegardes;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ouvrirDossier();
    }

    protected function tearDown(): void
    {
        $this->fermerDossier();
        parent::tearDown();
    }

    /** E07 après une restauration, puis reprise une fois le dernier numéro confirmé par le super-administrateur. */
    public function testSequenceAConfirmerApresRestauration(): void
    {
        $this->creerListes();
        $this->forcer($this->creerFiche(), 'numero_ordre = 40');
        try {
            $this->em()->beginTransaction();
            self::getContainer()->get(Sequence::class)->verrouiller();
            self::fail('Séquence utilisable.');
        } catch (ErreurMetier $refus) {
            self::assertSame('codification.sequence.non_initialisee', $refus->cle);
            $this->em()->rollback();
        }
        $this->agir(Role::SuperAdmin);
        $this->envoyer('PUT', '/api/admin/sequence', ['valeur' => 39, 'motif' => 'Reprise après sauvegarde', 'confirmation' => true]);
        self::assertResponseStatusCodeSame(422);
        $this->envoyer('PUT', '/api/admin/sequence', ['valeur' => 45, 'motif' => 'Reprise après sauvegarde', 'confirmation' => true]);
        self::assertResponseIsSuccessful((string) $this->client->getResponse()->getContent());
        self::assertSame([true, 45], [$this->lu('initialisee'), $this->lu('derniere_valeur')]);
    }

    /** Les dernières, puis la première de chaque mois ; un fichier reste tant qu'une sauvegarde le cite. */
    public function testConservation(): void
    {
        $systeme = new Filesystem();
        $systeme->dumpFile("$this->stockage/ancien.pdf", 'a');
        $horloge = self::mockTime('2026-10-30 01:00:00');
        $noms = [];
        for ($jour = 0; $jour < 5; ++$jour) {
            $noms[] = substr($this->sauvegardes()->creer()['nom'], 0, 10);
            $systeme->remove("$this->stockage/ancien.pdf");
            $horloge->sleep(86_400);
        }
        self::assertSame(['2026-10-30', '2026-10-31', '2026-11-01', '2026-11-02', '2026-11-03'], $noms);
        self::assertSame(['2026-11-03', '2026-11-02', '2026-11-01', '2026-10-30'], array_map(static fn (string $n): string => substr($n, 0, 10), $this->sauvegardes()->lister()));
        self::assertFileExists("$this->dossier/copies/fichiers/ancien.pdf");

        $horloge->sleep(35 * 86_400);
        $this->sauvegardes()->creer();
        self::assertFileDoesNotExist("$this->dossier/copies/fichiers/ancien.pdf");
    }

    public function testSauvegardeAbimee(): void
    {
        (new Filesystem())->dumpFile("$this->stockage/a.pdf", 'abc');
        $nom = $this->sauvegardes()->creer()['nom'];
        self::assertSame($nom, $this->sauvegardes()->verifier($nom)['nom']);
        $this->refuser('inconnue', fn () => $this->sauvegardes()->verifier('../x'));
        file_put_contents("$this->dossier/copies/fichiers/a.pdf", 'ab');
        $this->refuser('fichier', fn () => $this->sauvegardes()->verifier($nom));
        file_put_contents("$this->dossier/copies/$nom.sql.gz", 'x', \FILE_APPEND);
        $this->refuser('base', fn () => $this->sauvegardes()->verifier($nom));
    }
}
