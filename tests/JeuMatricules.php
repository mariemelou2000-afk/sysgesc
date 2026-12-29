<?php

declare(strict_types=1);

namespace App\Tests;

use App\Codification\Entity\CodificationVersion;
use App\Codification\Entity\RegleCodeType;
use App\Etablissement\Entity\Etablissement;
use App\Etablissement\StatutDossier;
use App\Immatriculation\Validation;
use App\Referentiel\Entity\TypeEnseignement;
use App\Utilisateur\Entity\Utilisateur;
use App\Utilisateur\Role;

/** Dossiers prêts à recevoir un matricule. */
trait JeuMatricules
{
    use JeuEtablissements;

    private Utilisateur $validateur;

    protected function creerCodes(): void
    {
        $this->creerListes();
        $this->em()->persist(new RegleCodeType($this->element(TypeEnseignement::class, 'GENERAL'), '', 'GS'));
        $this->em()->persist(new CodificationVersion(1, 'Codes livrés', null, new \DateTimeImmutable()));
        $this->validateur = $this->delimiter($this->creerUtilisateur('validateur@minesec.test', role: Role::Directeur), 'DESG', 'DESTP');
    }

    protected function aValider(string $nom = 'Lycée Complet', string $genre = 'GENERAL/PUBLIC', string $ouverture = '2026-09-01', ?int $sequence = 4525): Etablissement
    {
        // Une seule fois par test : la base refuse d'abaisser la valeur.
        if (null !== $sequence) {
            $this->em()->getConnection()->executeStatement('UPDATE sequence_matricule SET initialisee = 1, derniere_valeur = ?', [$sequence]);
        }
        $fiche = $this->creerFicheComplete($genre, $nom, $ouverture);
        $fiche->getDossier()->setStatut(StatutDossier::AValider);
        $this->em()->flush();

        return $fiche;
    }

    protected function valider(Etablissement $fiche, ?int $annee = null): void
    {
        self::getContainer()->get(Validation::class)->valider($fiche, $annee, $this->em()->find(Utilisateur::class, $this->validateur->getId()) ?? self::fail());
    }

    /** Lycée Complet, 2FA1GSFJP14526126. */
    protected function immatriculer(): Etablissement
    {
        $fiche = $this->aValider();
        $this->valider($fiche);

        return $fiche;
    }
}
