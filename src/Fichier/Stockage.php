<?php

declare(strict_types=1);

namespace App\Fichier;

use App\Commun\Saisie\Controles;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Fichiers téléversés, hors du dossier public (RG-92) : contrôlés à l'arrivée, servis par un contrôleur. */
final readonly class Stockage
{
    /** Type réel accepté => extension. Chacun a son traitement dans le code : ce n'est pas une liste de choix. */
    private const array TYPES = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'];

    private Filesystem $systeme;

    public function __construct(
        private Controles $controles,
        #[Autowire(param: 'app.fichiers.dossier')]
        private string $dossier,
        #[Autowire(param: 'app.fichiers.pdf_mo_maximum')]
        private int $pdfMaximum,
        #[Autowire(param: 'app.fichiers.image_mo_maximum')]
        private int $imageMaximum,
        #[Autowire(param: 'app.fichiers.image_cote_maximum')]
        private int $coteMaximum,
        #[Autowire(param: 'app.fichiers.image_megapixels_maximum')]
        private int $megapixelsMaximum,
        #[Autowire(param: 'app.medias.miniature_cote')]
        private int $miniatureCote,
    ) {
        $this->systeme = new Filesystem();
    }

    /**
     * Image seule, avec une miniature pour les listes.
     *
     * @return array{FichierDepose, FichierDepose}
     */
    public function deposerPhoto(?UploadedFile $recu, string $sousDossier): array
    {
        $photo = $this->deposer($recu, $sousDossier, imageSeulement: true);
        $octets = Image::reecrire($this->chemin($photo->chemin), $photo->mime, $this->miniatureCote);
        if (null === $octets) {
            $this->abandonner($photo);
            throw new \LogicException('Miniature impossible pour une image acceptée.');
        }

        return [$photo, $this->ranger($octets, $sousDossier, $photo->nom, self::TYPES[$photo->mime], $photo->mime)];
    }

    /** @param string $sousDossier par exemple « pieces/12 » */
    public function deposer(?UploadedFile $recu, string $sousDossier, string $champ = 'fichier', bool $imageSeulement = false): FichierDepose
    {
        $controle = $this->controles->ouvrir();
        if (null === $recu || \UPLOAD_ERR_NO_FILE === $recu->getError()) {
            $controle->refuser($champ, 'fichier.requis');
        } elseif (\in_array($recu->getError(), [\UPLOAD_ERR_INI_SIZE, \UPLOAD_ERR_FORM_SIZE], true)) {
            $controle->refuser($champ, 'fichier.trop_lourd', ['{{ maximum }}' => (string) $this->pdfMaximum]);
        } elseif (!$recu->isValid()) {
            $controle->refuser($champ, 'fichier.illisible');
        } else {
            $contenu = $recu->getPathname();
            // Lu dans le contenu : le nom et le type annoncés par le navigateur ne prouvent rien.
            $mime = (string) $recu->getMimeType();
            $maximum = 'application/pdf' === $mime ? $this->pdfMaximum : $this->imageMaximum;
            if (!isset(self::TYPES[$mime])) {
                $controle->refuser($champ, $imageSeulement ? 'fichier.image' : 'fichier.type');
            } elseif ($imageSeulement && 'application/pdf' === $mime) {
                $controle->refuser($champ, 'fichier.image');
            } elseif ($recu->getSize() > $maximum * 1024 * 1024) {
                $controle->refuser($champ, 'fichier.trop_lourd', ['{{ maximum }}' => (string) $maximum]);
            } elseif ('application/pdf' !== $mime) {
                [$largeur, $hauteur] = @getimagesize($contenu) ?: [0, 0];
                // Une petite image très compressée peut occuper toute la mémoire une fois ouverte.
                if ($largeur * $hauteur > $this->megapixelsMaximum * 1_000_000) {
                    $controle->refuser($champ, 'fichier.dimensions', ['{{ maximum }}' => (string) $this->megapixelsMaximum]);
                } else {
                    $octets = $largeur > 0 ? Image::reecrire($contenu, $mime, $this->coteMaximum) : null;
                    if (null === $octets) {
                        $controle->refuser($champ, 'fichier.illisible');
                    }
                }
            } else {
                $octets = (string) file_get_contents($contenu);
            }
        }
        $controle->terminer($recu);
        if (!isset($mime, $octets, $recu)) {
            throw new \LogicException('Fichier accepté sans contenu.');
        }

        return $this->ranger($octets, $sousDossier, $recu->getClientOriginalName(), self::TYPES[$mime], $mime);
    }

    /** Contenu déjà contrôlé, ou produit par l'application. */
    public function ranger(string $octets, string $sousDossier, string $nom, string $extension, string $mime): FichierDepose
    {
        $chemin = $sousDossier.'/'.bin2hex(random_bytes(16)).'.'.$extension;
        $this->systeme->dumpFile("$this->dossier/$chemin", $octets);

        return new FichierDepose($chemin, self::nom($nom, $extension), \strlen($octets), $mime, hash('sha256', $octets));
    }

    /** Emplacement réel, pour une bibliothèque qui lit elle-même le fichier. */
    public function chemin(string $fichier): string
    {
        return "$this->dossier/$fichier";
    }

    /** Seulement quand l'enregistrement qui devait le citer a échoué. */
    public function abandonner(FichierDepose $depose): void
    {
        $this->systeme->remove("$this->dossier/$depose->chemin");
    }

    /** Fichiers que plus rien ne cite : à appeler une fois le changement enregistré. */
    public function effacer(string ...$chemins): void
    {
        $this->systeme->remove(array_map($this->chemin(...), $chemins));
    }

    /** Affichée dans la page : réécrite à l'arrivée, elle ne contient qu'une image. Gardée une heure par le navigateur, pour les connexions lentes. */
    public function servirPhoto(string $chemin, string $mime): BinaryFileResponse
    {
        $reponse = $this->servir($chemin, 'photo.'.self::TYPES[$mime], $mime);
        $reponse->headers->set('Content-Disposition', 'inline');
        $reponse->headers->set('Cache-Control', 'private, max-age=3600');

        return $reponse;
    }

    /** Toujours en téléchargement : le navigateur n'interprète jamais un fichier reçu. */
    public function servir(string $chemin, string $nom, string $mime): BinaryFileResponse
    {
        if (!is_file("$this->dossier/$chemin")) {
            throw new NotFoundHttpException();
        }
        $repli = (string) preg_replace('/[^A-Za-z0-9._-]+/', '_', $nom);

        return new BinaryFileResponse("$this->dossier/$chemin", headers: [
            'Content-Type' => $mime,
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $nom, $repli),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ], public: false);
    }

    /** Nom affiché : sans chemin ni caractère de commande, avec l'extension du type réel. */
    private static function nom(string $recu, string $extension): string
    {
        $nom = (string) preg_replace(['#^.*[/\\\\]#su', '/[\p{C}\s%<>:"|?*]+/u', '/\.[^.]*$/u'], ['', ' ', ''], mb_scrub($recu));
        $nom = trim(mb_substr($nom, 0, 200), " .\t\n");

        return ('' === $nom ? 'document' : $nom).'.'.$extension;
    }
}
