<?php

declare(strict_types=1);

namespace App\Audit;

/** Utilisateur connecté dont l'identifiant est inscrit au journal. */
interface ActeurAudit
{
    public function getId(): ?int;
}
