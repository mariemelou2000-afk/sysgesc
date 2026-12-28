<?php

declare(strict_types=1);

namespace App\Tests;

use App\Etablissement\Entity\Etablissement;
use App\Etablissement\Entity\EtablissementCommodite;
use App\Etablissement\Entity\EtablissementLocal;
use App\Referentiel\Entity\Commodite;
use App\Referentiel\Entity\ListeDiverse;
use App\Referentiel\Entity\Specialite;
use App\Referentiel\Entity\TypeLocal;

/** Recherche d'établissements et données à filtrer. */
trait JeuRecherche
{
    use JeuClasses;

    protected const string RECHERCHE = '/api/etablissements/recherche';

    /** @return array{champ: string, operateur: string, valeur?: mixed} */
    protected static function filtre(string $champ, string $operateur, mixed $valeur = null): array
    {
        return ['champ' => $champ, 'operateur' => $operateur] + (null === $valeur ? [] : ['valeur' => $valeur]);
    }

    /**
     * @param array<string, mixed> ...$elements
     *
     * @return array<string, mixed>
     */
    protected static function groupe(string $groupe, array ...$elements): array
    {
        return ['groupe' => $groupe, 'elements' => $elements];
    }

    /**
     * @param array<string, mixed>|null $filtre
     * @param array<string, mixed>      $autres
     *
     * @return list<mixed> noms trouvés
     */
    protected function rechercher(?array $filtre = null, array $autres = []): array
    {
        $this->envoyer('POST', self::RECHERCHE, ['filtre' => $filtre] + $autres);
        self::assertResponseIsSuccessful((string) json_encode($filtre));

        return $this->colonne('lignes', 'nom');
    }

    protected function repondre(Etablissement $fiche, string $commodite, bool|int|string $valeur): void
    {
        $reponse = new EtablissementCommodite($fiche, $this->element(Commodite::class, $commodite));
        $reponse->repondre(\is_string($valeur) ? $this->element(ListeDiverse::class, $valeur) : $valeur);
        $this->em()->persist($reponse);
        $this->em()->flush();
    }

    protected function installer(Etablissement $fiche, string $local, int $nombre = 1, ?string $specialite = null): void
    {
        $this->em()->persist(new EtablissementLocal($fiche, $this->element(TypeLocal::class, $local), null === $specialite ? null : $this->element(Specialite::class, $specialite), $nombre));
        $this->em()->flush();
    }
}
