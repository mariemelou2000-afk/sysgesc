<?php

declare(strict_types=1);

namespace App\Notification;

/** Ce qui est annoncé, sans dire à qui. */
final readonly class Evenement
{
    /**
     * @param array<string, scalar> $parametres remplacent %nom% dans le texte ; jamais de donnée personnelle
     *                                          sensible, le courriel les contient aussi (RG-132)
     * @param string|null           $lien       écran de l'application, par exemple /etablissements/12
     */
    public function __construct(
        public string $type,
        public array $parametres = [],
        public ?string $lien = null,
        public ?string $entiteType = null,
        public ?int $entiteId = null,
    ) {
        if (null !== $lien && 1 !== preg_match('#^/(?![/\\\\])#', $lien)) {
            throw new \LogicException("Le lien d'une notification reste dans l'application : $lien");
        }
    }
}
