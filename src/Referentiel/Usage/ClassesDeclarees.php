<?php

declare(strict_types=1);

namespace App\Referentiel\Usage;

/** Classes ouvertes déclarées par les établissements : une liste ne change pas au point de les rendre fausses (RG-42, RG-43). */
interface ClassesDeclarees
{
    /** À appeler dans la transaction, une fois le changement écrit : l'exception l'annule. */
    public function exigerCoherentes(): void;
}
