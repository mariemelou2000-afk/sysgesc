<?php

declare(strict_types=1);

namespace App\Commun\Langue;

use Symfony\Contracts\Translation\TranslatorInterface;

/** Choisit le libellé d'un élément selon la langue active, avec repli sur le français (RG-94). */
final readonly class Libelleur
{
    public function __construct(private TranslatorInterface $traducteur)
    {
    }

    public function libelle(LibelleBilingue $element, ?Langue $langue = null): string
    {
        $langue ??= Langue::tryFrom($this->traducteur->getLocale()) ?? Langue::PAR_DEFAUT;

        if (Langue::Anglais === $langue && !$this->traductionManquante($element)) {
            return (string) $element->getLibelleEn();
        }

        return $element->getLibelleFr();
    }

    /** À signaler dans l'administration des référentiels (US-012). */
    public function traductionManquante(LibelleBilingue $element): bool
    {
        return '' === trim((string) $element->getLibelleEn());
    }
}
