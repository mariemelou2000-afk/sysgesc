<?php

declare(strict_types=1);

namespace App\Tests;

use App\Etablissement\Entity\Etablissement;
use App\Referentiel\Chargement\ChargeurReferentiels;
use App\Referentiel\Entity\Arrondissement;
use App\Referentiel\Entity\Branche;
use App\Referentiel\Entity\Cycle;
use App\Referentiel\Entity\Direction;
use App\Referentiel\Entity\ModeFonctionnement;
use App\Referentiel\Entity\NatureTechnique;
use App\Referentiel\Entity\Ordre;
use App\Referentiel\Entity\Referentiel;
use App\Referentiel\Entity\Regime;
use App\Referentiel\Entity\SousSysteme;
use App\Referentiel\Entity\TypeEnseignement;
use App\Referentiel\Entity\TypePiece;
use App\Utilisateur\Role;

/** Recette (US-084) : les vraies listes de referentiels/, et tout par l'API, comme le fait l'interface. */
trait JeuRecette
{
    use JeuExtensions;

    protected function setUp(): void
    {
        parent::setUp();
        self::getContainer()->get(ChargeurReferentiels::class)->charger();
        foreach ($this->em()->getRepository(Direction::class)->findAll() as $direction) {
            $this->directions[$direction->getCode()] = $direction;
        }
        foreach ($this->em()->getRepository(Branche::class)->findAll() as $branche) {
            $this->branches[$branche->getCode()] = $branche;
        }
    }

    /** Sans import à reprendre : le super-administrateur fixe le dernier numéro attribué. */
    protected function initialiserSequence(int $valeur): void
    {
        $this->agir(Role::SuperAdmin);
        $this->envoyer('PUT', '/api/admin/sequence', ['valeur' => $valeur, 'motif' => 'Mise en service', 'confirmation' => true]);
        $this->reussir();
    }

    /**
     * Toutes les rubriques, par le compte connecté, puis la soumission.
     *
     * @param list<string> $natures
     */
    protected function saisirDossier(string $nom, string $ordre, string $arrondissement, string $sousSysteme = 'FRANCOPHONE', string $cycle = 'PREMIER', ?string $type = null, array $natures = [], ?string $branche = null, bool $soumettre = true): int
    {
        $this->envoyer('POST', self::ADRESSE, [
            'nom' => $nom, 'ordre' => $this->idDe(Ordre::class, $ordre), 'natures' => $this->ids(NatureTechnique::class, $natures),
            'type_enseignement' => null === $type ? null : $this->idDe(TypeEnseignement::class, $type), 'branche' => null === $branche ? null : $this->idDe(Branche::class, $branche),
        ]);
        $this->reussir();
        $id = $this->idRecu();
        $adresse = self::ADRESSE."/$id";
        $pieces = [];
        foreach (['ARRETE_CREATION', 'ARRETE_OUVERTURE'] as $piece) {
            $this->televerserPiece("$adresse/pieces", ['type_piece' => (string) $this->idDe(TypePiece::class, $piece)]);
            $this->reussir();
            $this->client->request('GET', $adresse);
            $pieces[] = $this->dernierePiece();
        }
        foreach ([
            'localisation' => ['arrondissement' => $this->idDe(Arrondissement::class, $arrondissement), 'ville' => 'Ville'],
            'profil' => [
                'sous_systeme' => $this->idDe(SousSysteme::class, $sousSysteme), 'cycle' => $this->idDe(Cycle::class, $cycle),
                'mode_fonctionnement' => $this->idDe(ModeFonctionnement::class, 'JOUR'), 'regime' => $this->idDe(Regime::class, 'EXTERNAT'),
            ],
            'actes' => ['creation' => ['reference' => "C $nom", 'date' => '2025-05-04', 'piece' => $pieces[0]], 'ouverture' => ['reference' => "O $nom", 'date' => '2026-09-01', 'piece' => $pieces[1]]],
            ...('PUBLIC' === $ordre ? [] : ['fondateur' => ['type_personne' => 'MORALE', 'raison_sociale' => 'Fondation Essai']]),
        ] as $rubrique => $saisie) {
            $this->envoyer('PUT', "$adresse/$rubrique", $saisie);
            $this->reussir($rubrique);
        }
        if ($soumettre) {
            $this->envoyer('POST', "$adresse/dossier/soumission");
            $this->reussir('soumission');
        }

        return $id;
    }

    /** Sur la fiche qui vient d'être lue. */
    protected function dernierePiece(): int
    {
        $ids = array_filter($this->colonne('pieces', 'id'), is_int(...));

        return [] === $ids ? self::fail('Aucune pièce.') : max($ids);
    }

    /** Par le compte connecté ; donne le matricule. */
    protected function validerDossier(int $id): string
    {
        $this->envoyer('POST', self::ADRESSE."/$id/dossier/validation");
        $this->reussir('validation');
        $matricule = $this->lu('matricule');

        return \is_string($matricule) ? $matricule : self::fail('Sans matricule.');
    }

    /**
     * @param class-string<Referentiel> $classe
     * @param list<string>              $codes
     *
     * @return list<int>
     */
    protected function ids(string $classe, array $codes): array
    {
        return array_map(fn (string $code): int => $this->idDe($classe, $code), $codes);
    }

    protected function etablissement(int $id): Etablissement
    {
        $this->em()->clear();

        return $this->em()->find(Etablissement::class, $id) ?? self::fail('Fiche absente.');
    }

    protected function lire(string $adresse): void
    {
        $this->client->request('GET', $adresse);
        $this->reussir($adresse);
    }

    protected function reussir(string $quoi = ''): void
    {
        self::assertResponseIsSuccessful("$quoi ".$this->client->getResponse()->getContent());
    }

    protected function refuser(int $statut, string $cle): void
    {
        self::assertSame([$statut, $cle], [$this->client->getResponse()->getStatusCode(), $this->lu('cle')]);
    }
}
