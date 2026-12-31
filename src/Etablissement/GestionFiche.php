<?php

declare(strict_types=1);

namespace App\Etablissement;

use App\Commun\Calendrier;
use App\Commun\Saisie\Controle;
use App\Commun\Saisie\Controles;
use App\Etablissement\Dto\SaisieContacts;
use App\Etablissement\Dto\SaisieDevise;
use App\Etablissement\Dto\SaisieLocalisation;
use App\Etablissement\Dto\SaisieProfil;
use App\Etablissement\Entity\Etablissement;
use App\Referentiel\Entity\Arrondissement;
use App\Referentiel\Entity\Cycle;
use App\Referentiel\Entity\ModeFonctionnement;
use App\Referentiel\Entity\Regime;
use App\Referentiel\Entity\SousSysteme;
use App\Referentiel\Entity\Zone;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;

/** Rubriques simples de la fiche, enregistrées une à une. Le droit est vérifié par le contrôleur. */
final readonly class GestionFiche
{
    public function __construct(
        private EntityManagerInterface $em,
        private Controles $controles,
        private Calendrier $calendrier,
        private ClassesOuvertes $classes,
        private Equipements $equipements,
    ) {
    }

    public function contacts(Etablissement $etablissement, SaisieContacts $saisie, Utilisateur $auteur): void
    {
        $etablissement->adresse = Controle::texte($saisie->adresse);
        $etablissement->telephone = Controle::texte($saisie->telephone);
        $etablissement->email = null === $saisie->email ? null : Controle::texte(mb_strtolower($saisie->email));
        $etablissement->siteWeb = Controle::texte($saisie->siteWeb);
        $this->enregistrer($etablissement, $auteur);
    }

    public function devise(Etablissement $etablissement, SaisieDevise $saisie, Utilisateur $auteur): void
    {
        $etablissement->devise = Controle::texte($saisie->devise);
        $this->enregistrer($etablissement, $auteur);
    }

    public function localisation(Etablissement $etablissement, SaisieLocalisation $saisie, Utilisateur $auteur): void
    {
        $controle = $this->controles->ouvrir();
        $arrondissement = $controle->choisir(Arrondissement::class, $saisie->arrondissement, 'arrondissement', $etablissement->arrondissement);
        $zone = $controle->choisir(Zone::class, $saisie->zone, 'zone', $etablissement->zone);
        $controle->terminer($saisie);

        $etablissement->arrondissement = $arrondissement;
        $etablissement->zone = $zone;
        $etablissement->ville = Controle::texte($saisie->ville);
        $etablissement->chefferie = Controle::texte($saisie->chefferie);
        $this->enregistrer($etablissement, $auteur);
    }

    public function profil(Etablissement $etablissement, SaisieProfil $saisie, Utilisateur $auteur): void
    {
        $controle = $this->controles->ouvrir();
        $sousSysteme = $controle->choisir(SousSysteme::class, $saisie->sousSysteme, 'sous_systeme', $etablissement->sousSysteme);
        $this->classes->controlerSousSysteme($controle, $etablissement, $sousSysteme);
        $cycle = $controle->choisir(Cycle::class, $saisie->cycle, 'cycle', $etablissement->cycle);
        $mode = $controle->choisir(ModeFonctionnement::class, $saisie->modeFonctionnement, 'mode_fonctionnement', $etablissement->modeFonctionnement);
        $regime = $controle->choisir(Regime::class, $saisie->regime, 'regime', $etablissement->regime);
        $controle->terminer($saisie);

        $etablissement->sousSysteme = $sousSysteme;
        $etablissement->cycle = $cycle;
        $etablissement->modeFonctionnement = $mode;
        $etablissement->regime = $regime;
        $this->equipements->regimeChange($etablissement);
        $etablissement->titrePropriete = Controle::texte($saisie->titrePropriete);
        $etablissement->superficieM2 = $saisie->superficieM2;
        $this->enregistrer($etablissement, $auteur);
    }

    private function enregistrer(Etablissement $etablissement, Utilisateur $auteur): void
    {
        $etablissement->marquerModifie($auteur, $this->calendrier->maintenant());
        $this->em->flush();
    }
}
