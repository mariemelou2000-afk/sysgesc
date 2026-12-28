<?php

declare(strict_types=1);

namespace App\Fichier;

use App\Commun\Erreur\ErreurMetier;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;

/** Champ « fichier » d'un formulaire « multipart/form-data ». */
final class Reception
{
    public static function fichier(Request $requete): ?UploadedFile
    {
        $fichier = $requete->files->get('fichier');
        // Au-delà de post_max_size, PHP vide tout l'envoi : sans ce contrôle, le fichier paraîtrait oublié.
        if (null === $fichier && $requete->headers->get('Content-Length', '0') > ini_parse_quantity((string) \ini_get('post_max_size'))) {
            throw new ErreurMetier('erreur.trop_volumineux', statut: 413);
        }

        return $fichier instanceof UploadedFile ? $fichier : null;
    }
}
