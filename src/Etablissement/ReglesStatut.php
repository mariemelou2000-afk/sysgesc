<?php

declare(strict_types=1);

namespace App\Etablissement;

use App\Commun\Saisie\Controle;
use App\Etablissement\Dto\SaisieStatut;
use App\Referentiel\Entity\RaisonNonFonctionnel;
use App\Referentiel\Entity\StatutEtablissement;

/** RG-21 : la raison accompagne un statut qui l'exige, et lui seul. */
final readonly class ReglesStatut
{
    /** « Autres » : le seul élément qui exige un texte ; code livré, donc figé. */
    private const string AUTRE = 'AUTRE';

    /** @return array{RaisonNonFonctionnel|null, string|null} */
    public function raison(Controle $controle, StatutEtablissement $statut, SaisieStatut $saisie, string $prefixe = ''): array
    {
        if (!$statut->raisonRequise) {
            return [null, null];
        }
        $raison = $controle->choisir(RaisonNonFonctionnel::class, $saisie->raison, "{$prefixe}raison", requis: true);
        $texte = Controle::texte($saisie->raisonAutre);
        if (self::AUTRE !== $raison?->getCode()) {
            return [$raison, null];
        }
        if (null === $texte) {
            $controle->refuser("{$prefixe}raison_autre", 'referentiel.requis');
        }

        return [$raison, $texte];
    }
}
