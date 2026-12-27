<?php

declare(strict_types=1);

namespace App\Tests;

use App\Referentiel\Entity\Branche;
use App\Referentiel\Entity\Direction;
use App\Referentiel\Entity\TypeEnseignement;
use App\Referentiel\Secteur;
use App\Utilisateur\Entity\PerimetreUtilisateur;
use App\Utilisateur\Entity\Utilisateur;

/** Directions et branches de docs/01 §1, et comptes au périmètre choisi. */
trait JeuDirections
{
    /** @var array<string, Direction> */
    protected array $directions = [];
    /** @var array<string, Branche> */
    protected array $branches = [];

    protected function creerDirections(): void
    {
        foreach (['DESG', 'DESTP', 'DEN'] as $code) {
            $this->em()->persist($this->directions[$code] = new Direction($code, $code, $code));
        }
        $normal = new TypeEnseignement('NORMAL', 'Normal', 'Teacher training', $this->directions['DEN']);
        $this->em()->persist($normal);
        foreach (['NORMAL_GENERAL', 'NORMAL_TECHNIQUE'] as $code) {
            $this->em()->persist($this->branches[$code] = new Branche($code, $code, $code, $normal));
        }
        $this->em()->flush();
    }

    /** Relue à chaque appel : une requête à l'API change de gestionnaire d'entités. */
    protected function direction(string $code): Direction
    {
        return $this->em()->find(Direction::class, $this->directions[$code]->getId()) ?? self::fail("Direction absente : $code");
    }

    /** Lignes écrites « DESG », « DESG/PRIVE », « DEN/PUBLIC/NORMAL_TECHNIQUE », « DEN//NORMAL_GENERAL » ou « * ». */
    protected function delimiter(Utilisateur $compte, string ...$lignes): Utilisateur
    {
        $compte->definirPerimetres(...array_map(function (string $ligne) use ($compte): PerimetreUtilisateur {
            if ('*' === $ligne) {
                return PerimetreUtilisateur::globalLecture($compte);
            }
            [$direction, $secteur, $branche] = [...explode('/', $ligne), '', ''];

            return PerimetreUtilisateur::direction($compte, $this->direction($direction), Secteur::tryFrom($secteur), '' === $branche ? null : $this->em()->find(Branche::class, $this->branches[$branche]->getId()));
        }, $lignes));
        $this->em()->flush();

        return $compte;
    }
}
