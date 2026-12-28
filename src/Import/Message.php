<?php

declare(strict_types=1);

namespace App\Import;

use App\Commun\Langue\Langue;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Erreur ou avertissement d'une ligne : gardé sous forme de clé, traduit à l'affichage (RG-93). */
final readonly class Message implements \JsonSerializable
{
    /** @param array<string, string|int|array{fr: string, en: string}> $parametres noms sans délimiteur ; un tableau donne un texte par langue */
    public function __construct(
        public string $cle,
        public array $parametres = [],
        /** Champ du fichier concerné ; vide : toute la ligne. */
        public ?string $champ = null,
    ) {
    }

    /** @param array<mixed> $donnees */
    public static function lire(array $donnees): self
    {
        $cle = $donnees['cle'] ?? '';
        $champ = $donnees['champ'] ?? null;
        /** @var array<string, string|int|array{fr: string, en: string}> $parametres */
        $parametres = \is_array($donnees['parametres'] ?? null) ? $donnees['parametres'] : [];

        return new self(\is_string($cle) ? $cle : '', $parametres, \is_string($champ) ? $champ : null);
    }

    public function traduire(TranslatorInterface $traducteur): string
    {
        $langue = Langue::tryFrom($traducteur->getLocale()) ?? Langue::PAR_DEFAUT;
        $parametres = [];
        foreach ($this->parametres as $nom => $valeur) {
            $parametres["%$nom%"] = \is_array($valeur) ? $valeur[$langue->value] : (string) $valeur;
        }

        return $traducteur->trans("ligne.$this->cle", $parametres, 'import');
    }

    /** @return array{cle: string, parametres: array<string, string|int|array{fr: string, en: string}>, champ: string|null} */
    public function jsonSerialize(): array
    {
        return ['cle' => $this->cle, 'parametres' => $this->parametres, 'champ' => $this->champ];
    }
}
