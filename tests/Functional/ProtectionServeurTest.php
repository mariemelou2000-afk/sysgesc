<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Commun\Erreur\ErreurMetier;
use App\Fichier\Antivirus;
use App\Tests\ApiTestCase;
use App\Tests\JeuImports;
use App\Utilisateur\Role;
use PHPUnit\Framework\Attributes\TestWith;
use Psr\Log\NullLogger;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Process\Process;

/** US-080 : débit par compte, et antivirus facultatif. */
final class ProtectionServeurTest extends ApiTestCase
{
    use JeuImports;

    public function testDebitParCompte(): void
    {
        $this->creerCodes();
        $this->agir(Role::Directeur, 'DESG');
        // Refusés, faute d'établissement à exporter, mais comptés : 20 par minute.
        foreach ([...array_fill(0, 20, 422), 429] as $statut) {
            $this->envoyer('POST', '/api/exports', ['format' => 'csv', 'recherche' => []]);
            self::assertResponseStatusCodeSame($statut, (string) $this->client->getResponse()->getContent());
        }
        self::assertResponseHasHeader('Retry-After');
        self::assertSame('erreur.trop_de_requetes', $this->lu('cle'));
        // Les fichiers reçus ont leur propre limite, et les autres comptes aussi.
        $this->envoyerFichier($this->xlsx([['matricule']]));
        self::assertResponseStatusCodeSame(201);
        $this->agir(Role::Directeur, 'DESTP');
        $this->client->request('GET', self::IMPORTS.'/modele');
        self::assertResponseIsSuccessful();
    }

    #[TestWith(['stream: OK', null])]
    #[TestWith(['stream: Eicar-Test-Signature FOUND', 'fichier.infecte'])]
    #[TestWith(['INSTREAM size limit exceeded. ERROR', 'fichier.analyse_impossible'])]
    public function testAntivirus(string $verdict, ?string $attendu): void
    {
        // Faux service ClamAV : lit les morceaux annoncés, vérifie leur contenu, puis répond.
        $code = <<<'PHP'
            $s = stream_socket_server('tcp://127.0.0.1:0'); echo stream_socket_get_name($s, false), "\n";
            $c = stream_socket_accept($s, 10); stream_get_contents($c, 10); $recu = '';
            while (($n = unpack('N', stream_get_contents($c, 4))[1]) > 0) { $recu .= stream_get_contents($c, $n); }
            fwrite($c, ($recu === str_repeat('abc', 50000) ? $argv[1] : 'contenu faux')."\0");
            PHP;
        $service = new Process([\PHP_BINARY, '-r', $code, '--', $verdict]);
        $service->start();
        $service->waitUntil(static fn (string $type, string $sortie): bool => str_contains($sortie, "\n"));
        self::assertSame($attendu, $this->analyser('tcp://'.trim($service->getOutput())));
    }

    /** Réglé mais arrêté : le fichier est refusé, jamais accepté sans analyse. Non réglé : aucun contrôle. */
    public function testAntivirusArrete(): void
    {
        self::assertSame('fichier.analyse_impossible', $this->analyser('tcp://127.0.0.1:1'));
        self::assertNull($this->analyser(''));
    }

    private function analyser(string $adresse): ?string
    {
        $requete = new Request(files: ['fichier' => new UploadedFile($this->csv(str_repeat('abc', 50_000)), 'a.csv', test: true)]);
        try {
            (new Antivirus(new NullLogger(), $adresse))(new ControllerEvent($this->createStub(HttpKernelInterface::class), static fn () => null, $requete, HttpKernelInterface::MAIN_REQUEST));

            return null;
        } catch (ErreurMetier $refus) {
            return $refus->cle;
        }
    }
}
