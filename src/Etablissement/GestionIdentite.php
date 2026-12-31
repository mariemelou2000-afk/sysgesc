<?php

declare(strict_types=1);

namespace App\Etablissement;

use App\Acces\Droits;
use App\Acces\Permission;
use App\Commun\Calendrier;
use App\Commun\Erreur\ErreurMetier;
use App\Commun\Saisie\Controle;
use App\Commun\Saisie\Controles;
use App\Etablissement\Dto\SaisieIdentite;
use App\Etablissement\Dto\SaisieStatut;
use App\Etablissement\Entity\Etablissement;
use App\Referentiel\Entity\Branche;
use App\Referentiel\Entity\NatureTechnique;
use App\Referentiel\Entity\Ordre;
use App\Referentiel\Entity\RaisonNonFonctionnel;
use App\Referentiel\Entity\StatutEtablissement;
use App\Referentiel\Entity\TypeEnseignement;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/** Création d'une fiche et modification de son identité (US-030, RG-20, RG-40 à RG-44). */
final readonly class GestionIdentite
{
    public function __construct(
        private EntityManagerInterface $em,
        private Controles $controles,
        private ChoixPermis $choix,
        private ReglesStatut $reglesStatut,
        private Statuts $statuts,
        private Droits $droits,
        private Calendrier $calendrier,
        private ClassesOuvertes $classes,
        private Equipements $equipements,
    ) {
    }

    public function creer(SaisieIdentite $saisie, Utilisateur $auteur): Etablissement
    {
        $this->droits->exiger($auteur, Permission::EtablissementCreer);
        $controle = $this->controles->ouvrir();
        [$type, $ordre, $branche, $natures] = $this->lire($controle, $saisie, $auteur, null);

        [$statut, $depuis, $raison] = $this->lireStatut($controle, $saisie->statut ?? new SaisieStatut(), null);
        $controle->terminer($saisie);
        \assert(null !== $type && null !== $ordre && null !== $statut);

        $etablissement = new Etablissement((string) Controle::texte($saisie->nom), $type, $ordre, $branche, $natures, $statut, $depuis, $auteur, $this->calendrier->maintenant());
        $etablissement->changerStatut($statut, $depuis, ...$raison);
        $this->exiger($auteur, Permission::EtablissementCreer, $etablissement);
        $this->em->persist($etablissement);
        $this->statuts->historiser($etablissement, $auteur);
        $this->em->flush();

        return $etablissement;
    }

    /** Le droit de modifier la fiche est déjà vérifié ; reste à ne pas la faire sortir du périmètre. */
    public function modifier(Etablissement $etablissement, SaisieIdentite $saisie, Utilisateur $auteur): void
    {
        $controle = $this->controles->ouvrir();
        [$type, $ordre, $branche, $natures] = $this->lire($controle, $saisie, $auteur, $etablissement);
        if (null !== $type) {
            $this->classes->controlerIdentite($controle, $etablissement, $type, ...$natures);
        }
        $premier = null === $saisie->statut ? null : $this->lireStatut($controle, $saisie->statut, $etablissement);
        $controle->terminer($saisie);
        \assert(null !== $type && null !== $ordre);

        $etablissement->definirIdentite((string) Controle::texte($saisie->nom), $type, $ordre, $branche, $natures);
        $this->exiger($auteur, Permission::EtablissementModifier, $etablissement);
        $this->equipements->typeChange($etablissement);
        if (null !== $premier) {
            [$statut, $depuis, $raison] = $premier;
            \assert(null !== $statut);
            $this->statuts->corrigerPremier($etablissement, $statut, $depuis, $raison, $auteur);
        }
        $etablissement->marquerModifie($auteur, $this->calendrier->maintenant());
        $this->em->flush();
    }

    /**
     * Premier statut (RG-20) : celui par défaut s'il n'est pas choisi.
     *
     * @return array{StatutEtablissement|null, \DateTimeImmutable, array{RaisonNonFonctionnel|null, string|null}}
     */
    private function lireStatut(Controle $controle, SaisieStatut $saisie, ?Etablissement $actuel): array
    {
        $statut = null === $saisie->statut
            ? $actuel?->getStatut() ?? $this->em->getRepository(StatutEtablissement::class)->findOneBy(['defautCreation' => true])
            : $controle->choisir(StatutEtablissement::class, $saisie->statut, 'statut.statut', $actuel?->getStatut());
        $depuis = $controle->datePassee($saisie->depuis, 'statut.depuis', requis: false) ?? $actuel?->getStatutDepuis() ?? $this->calendrier->aujourdhui();
        $raison = [null, null];
        if (null !== $statut) {
            if (!$statut->selectionnableCreation) {
                $controle->refuser('statut.statut', 'etablissement.statut_creation');
            }
            $raison = $this->reglesStatut->raison($controle, $statut, $saisie, 'statut.');
        } elseif (null === $saisie->statut) {
            $controle->refuser('statut.statut', 'referentiel.requis');
        }

        return [$statut, $depuis, $raison];
    }

    /** Fiche créée par erreur (docs/12, 27/12/2026). Le droit est vérifié par le contrôleur ; rien n'est effacé en base. */
    public function supprimer(Etablissement $etablissement, Utilisateur $auteur): void
    {
        if (!$etablissement->estSupprimable()) {
            throw new ErreurMetier('etablissement.immatricule', statut: 409);
        }
        $etablissement->supprimer($auteur, $this->calendrier->maintenant());
        $this->em->flush();
    }

    /** @return array{TypeEnseignement|null, Ordre|null, Branche|null, list<NatureTechnique>} */
    private function lire(Controle $controle, SaisieIdentite $saisie, Utilisateur $auteur, ?Etablissement $actuel): array
    {
        $type = $this->lireType($controle, $saisie, $auteur, $actuel);
        $ordre = $controle->choisir(Ordre::class, $saisie->ordre, 'ordre', $actuel?->getOrdre(), requis: true);
        if (null === $type) {
            return [null, $ordre, null, []];
        }
        if (null !== $ordre && !$this->choix->couvre($auteur, $type->direction, $ordre->secteur)) {
            $controle->refuser('ordre', 'etablissement.hors_perimetre');
        }

        $branche = $controle->choisir(Branche::class, $saisie->branche, 'branche', $actuel?->getBranche(), requis: $type->necessiteBranche);
        if (null !== $branche) {
            if (!$type->necessiteBranche || $branche->typeEnseignement !== $type) {
                $controle->refuser('branche', 'etablissement.branche_autre_type');
            } elseif (!$this->choix->couvre($auteur, $type->direction, $ordre?->secteur, $branche)) {
                $controle->refuser('branche', 'etablissement.hors_perimetre');
            }
        }

        $natures = [];
        foreach (array_unique($saisie->natures) as $id) {
            $nature = $controle->choisir(NatureTechnique::class, $id, 'natures', $actuel?->getNatures());
            if (null !== $nature) {
                $natures[] = $nature;
            }
        }
        if ($type->necessiteNatures && [] === $saisie->natures) {
            $controle->refuser('natures', 'etablissement.natures_requises');
        } elseif (!$type->necessiteNatures && [] !== $saisie->natures) {
            $controle->refuser('natures', 'etablissement.natures_inutiles');
        }

        return [$type, $ordre, $branche, $natures];
    }

    private function lireType(Controle $controle, SaisieIdentite $saisie, Utilisateur $auteur, ?Etablissement $actuel): ?TypeEnseignement
    {
        if (null === $saisie->typeEnseignement) {
            $possibles = null === $actuel ? $this->choix->types($auteur) : [$actuel->getTypeEnseignement()];
            if (1 !== \count($possibles)) {
                $controle->refuser('type_enseignement', 'referentiel.requis');

                return null;
            }

            return $possibles[0];
        }

        $type = $controle->choisir(TypeEnseignement::class, $saisie->typeEnseignement, 'type_enseignement', $actuel?->getTypeEnseignement());
        if (null !== $type && null !== $actuel && $type->direction !== $actuel->getDirectionCourante()) {
            $controle->refuser('type_enseignement', 'etablissement.type_autre_direction');

            return null;
        }
        if (null !== $type && !$this->choix->couvre($auteur, $type->direction)) {
            $controle->refuser('type_enseignement', 'etablissement.hors_perimetre');

            return null;
        }

        return $type;
    }

    /** Dernier mot aux règles d'accès, sur la fiche telle qu'elle serait enregistrée. */
    private function exiger(Utilisateur $auteur, Permission $permission, Etablissement $etablissement): void
    {
        if (!$this->droits->permet($auteur, $permission, $etablissement)) {
            throw new AccessDeniedException();
        }
    }
}
