<?php

declare(strict_types=1);

namespace App\Audit\Attribut;

/** Entité purement technique, absente du journal. Par défaut, toute entité est auditée (RG-90). */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class NonAudite
{
}
