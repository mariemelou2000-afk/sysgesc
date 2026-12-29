<?php

declare(strict_types=1);

namespace App\Fichier;

use App\Commun\Erreur\ErreurMetier;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/** Tout fichier envoyé passe par ClamAV avant d'être lu, si l'antivirus est réglé (docs/10 §2). */
#[AsEventListener(event: KernelEvents::CONTROLLER, priority: -10)]
final readonly class Antivirus
{
    private const int MORCEAU = 65_536;
    private const int SECONDES = 30;

    public function __construct(
        private LoggerInterface $logger,
        #[Autowire(param: 'app.fichiers.antivirus')]
        private string $adresse,
    ) {
    }

    public function __invoke(ControllerEvent $evenement): void
    {
        if ('' === $this->adresse || !$evenement->isMainRequest()) {
            return;
        }
        $fichiers = $evenement->getRequest()->files->all();
        array_walk_recursive($fichiers, function (mixed $fichier): void {
            if ($fichier instanceof UploadedFile && $fichier->isValid()) {
                $this->analyser($fichier->getPathname());
            }
        });
    }

    /** Protocole INSTREAM de clamd : des morceaux précédés de leur taille, puis une taille nulle. */
    private function analyser(string $chemin): void
    {
        $verdict = '';
        $service = @stream_socket_client($this->adresse, $code, $raison, 5);
        $source = fopen($chemin, 'r');
        if (false !== $service && false !== $source) {
            stream_set_timeout($service, self::SECONDES);
            @fwrite($service, "zINSTREAM\0");
            while (!feof($source)) {
                $morceau = (string) fread($source, self::MORCEAU);
                if ('' !== $morceau && false === @fwrite($service, pack('N', \strlen($morceau)).$morceau)) {
                    break;
                }
            }
            @fwrite($service, pack('N', 0));
            $verdict = trim((string) stream_get_contents($service), "\0\r\n ");
            fclose($service);
        }
        if (false !== $source) {
            fclose($source);
        }
        if (str_ends_with($verdict, ' FOUND')) {
            $this->logger->warning('Fichier refusé par l\'antivirus.', ['verdict' => $verdict]);
            throw new ErreurMetier('fichier.infecte', statut: 422);
        }
        if ('stream: OK' !== $verdict) {
            $this->logger->error('Antivirus indisponible : envoi refusé.', ['verdict' => $verdict, 'raison' => $raison]);
            throw new ErreurMetier('fichier.analyse_impossible', statut: 503);
        }
    }
}
