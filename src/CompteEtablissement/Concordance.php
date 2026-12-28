<?php

declare(strict_types=1);

namespace App\CompteEtablissement;

use App\Etablissement\Entity\Etablissement;

/** Ce que vaut une saisie, comparée au dossier. Pour le serveur et les agents : jamais renvoyé au demandeur. */
final readonly class Concordance
{
    /** @param list<string> $ecarts champs qui ne concordent pas : matricule, nom, chef, reference */
    public function __construct(
        public string $matricule,
        public ?Etablissement $etablissement,
        public array $ecarts,
        public bool $eligible,
        public bool $dejaUnCompte,
    ) {
    }

    public function permetLInscription(): bool
    {
        return null !== $this->etablissement && [] === $this->ecarts && $this->eligible && !$this->dejaUnCompte;
    }

    public function resultat(): ResultatTentative
    {
        return match (true) {
            [] !== $this->ecarts => ResultatTentative::EchecIdentification,
            !$this->eligible || $this->dejaUnCompte => ResultatTentative::Ineligible,
            default => ResultatTentative::Ok,
        };
    }

    /** Pour le journal. */
    public function cause(): ?string
    {
        $causes = [...$this->ecarts, ...($this->eligible || null === $this->etablissement ? [] : ['ineligible']), ...($this->dejaUnCompte ? ['compte'] : [])];

        return [] === $causes ? null : implode(',', $causes);
    }
}
