<?php

declare(strict_types=1);

namespace App\Tests;

use App\Etablissement\Entity\ClasseOuverte;
use App\Etablissement\Entity\Etablissement;
use App\Referentiel\Entity\FamilleNiveau;
use App\Referentiel\Entity\NatureTechnique;
use App\Referentiel\Entity\Niveau;
use App\Referentiel\Entity\OptionNiveau;
use App\Referentiel\Entity\SousSysteme;
use App\Referentiel\Entity\Specialite;
use App\Referentiel\Entity\TypeEnseignement;

/** Quelques niveaux, options et spécialités de chaque famille. */
trait JeuClasses
{
    use JeuEtablissements;

    protected function creerNiveaux(): void
    {
        $familles = [];
        foreach (['GENERAL', 'TECHNIQUE', 'NORMAL'] as $rang => $code) {
            $familles[$code] = new FamilleNiveau($code, $code, $code);
            $familles[$code]->setRang($rang);
            $this->em()->persist($familles[$code]);
        }
        foreach (['GENERAL' => ['GENERAL'], 'TECHNIQUE' => ['TECHNIQUE'], 'POLYVALENT' => ['GENERAL', 'TECHNIQUE'], 'NORMAL' => ['NORMAL']] as $type => $codes) {
            foreach ($codes as $code) {
                $this->element(TypeEnseignement::class, $type)->familles->add($familles[$code]);
            }
        }
        $this->em()->persist(new SousSysteme('BILINGUE', 'Bilingue', 'Bilingual', 'B'));

        $niveaux = [];
        foreach (['6EME' => 'GENERAL/FRANCOPHONE', '4EME' => 'GENERAL/FRANCOPHONE', 'FORM1' => 'GENERAL/ANGLOPHONE', 'T_FR_AN1' => 'TECHNIQUE/FRANCOPHONE', 'T_EN_Y1' => 'TECHNIQUE/ANGLOPHONE', 'N_AN1' => 'NORMAL', 'N_AN2' => 'NORMAL'] as $code => $place) {
            [$famille, $sousSysteme] = [...explode('/', $place), ''];
            $niveaux[$code] = new Niveau($code, $code, $code, $familles[$famille]);
            $niveaux[$code]->sousSysteme = '' === $sousSysteme ? null : $this->element(SousSysteme::class, $sousSysteme);
            $niveaux[$code]->setRang(\count($niveaux));
            $this->em()->persist($niveaux[$code]);
        }
        $this->em()->persist(new OptionNiveau('4EME_ESP', 'Espagnol', 'Spanish', $niveaux['4EME']));
        foreach (['COMPTA' => ['COMMERCIAL'], 'MACON' => ['INDUSTRIEL'], 'BUREAU' => ['COMMERCIAL', 'INDUSTRIEL'], 'SANS_NATURE' => []] as $code => $natures) {
            $specialite = new Specialite($code, $code, $code, $code);
            foreach ($natures as $nature) {
                $specialite->natures->add($this->element(NatureTechnique::class, $nature));
            }
            $this->em()->persist($specialite);
        }
        $this->em()->flush();
    }

    /**
     * Écrite « 4EME/4EME_ESP », « T_FR_AN1//COMPTA » ou « 6EME ».
     *
     * @return array{niveau: int, option: int|null, specialite: int|null}
     */
    protected function classe(string $ecrite): array
    {
        [$niveau, $option, $specialite] = [...explode('/', $ecrite), '', ''];

        return [
            'niveau' => $this->idDe(Niveau::class, $niveau),
            'option' => '' === $option ? null : $this->idDe(OptionNiveau::class, $option),
            'specialite' => '' === $specialite ? null : $this->idDe(Specialite::class, $specialite),
        ];
    }

    protected function ouvrirClasses(Etablissement $fiche, string ...$ecrites): void
    {
        $fiche = $this->em()->find(Etablissement::class, $fiche->getId()) ?? self::fail();
        foreach ($ecrites as $ecrite) {
            ['niveau' => $niveau, 'option' => $option, 'specialite' => $specialite] = $this->classe($ecrite);
            $this->em()->persist(new ClasseOuverte(
                $fiche, $this->em()->find(Niveau::class, $niveau) ?? self::fail(),
                null === $option ? null : $this->em()->find(OptionNiveau::class, $option),
                null === $specialite ? null : $this->em()->find(Specialite::class, $specialite),
            ));
        }
        $this->em()->flush();
    }
}
