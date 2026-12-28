<?php

declare(strict_types=1);

namespace App\Recherche;

use App\Acces\Droits;
use App\Acces\Permission;
use App\Commun\Calendrier;
use App\Commun\Erreur\ErreurMetier;
use App\Commun\Saisie\Controles;
use App\Recherche\Dto\DemandeRecherche;
use App\Recherche\Dto\SaisieFiltre;
use App\Recherche\Entity\FiltreEnregistre;
use App\Utilisateur\Entity\PerimetreUtilisateur;
use App\Utilisateur\Entity\Utilisateur;
use App\Utilisateur\Role;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Filtres enregistrés et partagés (US-093). Un filtre n'est qu'une définition : la recherche applique toujours
 * le périmètre et les droits de celui qui l'ouvre.
 */
final readonly class FiltresEnregistres
{
    public function __construct(
        private EntityManagerInterface $em,
        private Droits $droits,
        private RechercheEtablissements $recherche,
        private Controles $controles,
        private Calendrier $calendrier,
    ) {
    }

    /** @return list<array<string, mixed>> les siens, puis ceux qu'on lui partage */
    public function pour(Utilisateur $compte): array
    {
        $this->droits->exiger($compte, Permission::FiltreEnregistrer);
        /** @var list<FiltreEnregistre> $filtres */
        $filtres = $this->em->createQueryBuilder()->select('f', 'u', 'p')->from(FiltreEnregistre::class, 'f')
            ->join('f.utilisateur', 'u')->leftJoin('u.perimetres', 'p')
            ->where('u = :compte OR f.portee <> :prive')->setParameter('compte', $compte)->setParameter('prive', PorteeFiltre::Prive->value)
            ->orderBy('f.nom')->addOrderBy('f.id')->getQuery()->getResult();
        $presentes = [];
        foreach ($filtres as $filtre) {
            $sien = $filtre->getUtilisateur() === $compte;
            if (!$sien && !$this->partage($filtre, $compte)) {
                continue;
            }
            $utilisable = $this->utilisable($filtre, $compte);
            // Les critères d'un autre peuvent porter sur des données que ce compte ne lit pas.
            if ($sien || $utilisable) {
                $presentes[] = $this->presenter($filtre, $sien, $utilisable);
            }
        }
        usort($presentes, static fn (array $a, array $b): int => $b['sien'] <=> $a['sien']);

        return $presentes;
    }

    public function creer(SaisieFiltre $saisie, Utilisateur $compte): void
    {
        $this->controler($saisie, $compte, null);
        $this->em->persist(new FiltreEnregistre($compte, trim($saisie->nom), ['recherche' => trim($saisie->recherche), 'filtre' => $saisie->filtre], $saisie->portee, $this->calendrier->maintenant()));
        $this->em->flush();
    }

    public function modifier(int $id, SaisieFiltre $saisie, Utilisateur $compte): void
    {
        $filtre = $this->sien($id, $compte);
        $this->controler($saisie, $compte, $filtre);
        $filtre->nom = trim($saisie->nom);
        $filtre->definition = ['recherche' => trim($saisie->recherche), 'filtre' => $saisie->filtre];
        $filtre->portee = $saisie->portee;
        $this->em->flush();
    }

    public function supprimer(int $id, Utilisateur $compte): void
    {
        $this->em->remove($this->sien($id, $compte));
        $this->em->flush();
    }

    private function controler(SaisieFiltre $saisie, Utilisateur $compte, ?FiltreEnregistre $actuel): void
    {
        $this->droits->exiger($compte, Permission::FiltreEnregistrer);
        if (PorteeFiltre::Prive !== $saisie->portee) {
            $this->droits->exiger($compte, Permission::FiltrePartager);
        }
        if (PorteeFiltre::Direction === $saisie->portee && [] === self::directions($compte)) {
            throw new ErreurMetier('filtre_enregistre.sans_direction');
        }
        if ('' === trim($saisie->recherche) && null === $saisie->filtre) {
            throw new ErreurMetier('filtre_enregistre.vide');
        }
        // Mêmes contrôles qu'à la recherche : rien d'inconnu ni d'interdit n'est gardé.
        $this->recherche->requete(new DemandeRecherche($saisie->recherche, $saisie->filtre), $compte, Permission::EtablissementVoir);
        $homonyme = $this->em->getRepository(FiltreEnregistre::class)->findOneBy(['utilisateur' => $compte, 'nom' => trim($saisie->nom)]);
        if (null !== $homonyme && $homonyme !== $actuel) {
            $controle = $this->controles->ouvrir();
            $controle->refuser('nom', 'filtre_enregistre.nom_pris');
            $controle->terminer($saisie);
        }
    }

    /** Celui d'un autre n'existe pas pour ce compte, même partagé : il l'ouvre, sans le modifier. */
    private function sien(int $id, Utilisateur $compte): FiltreEnregistre
    {
        $this->droits->exiger($compte, Permission::FiltreEnregistrer);

        return $this->em->getRepository(FiltreEnregistre::class)->findOneBy(['id' => $id, 'utilisateur' => $compte])
            ?? throw new ErreurMetier('erreur.introuvable', statut: 404);
    }

    private function partage(FiltreEnregistre $filtre, Utilisateur $compte): bool
    {
        $auteur = $filtre->getUtilisateur();
        // Un auteur qui n'a plus le droit de partager ne partage plus.
        if (!$this->droits->possede($auteur, Permission::FiltrePartager)) {
            return false;
        }

        return match ($filtre->portee) {
            PorteeFiltre::Prive => false,
            PorteeFiltre::Direction => [] !== array_intersect(self::directions($auteur), self::directions($compte)),
            PorteeFiltre::Perimetre => self::inclus($compte, $auteur),
        };
    }

    private static function inclus(Utilisateur $compte, Utilisateur $auteur): bool
    {
        if (Role::SuperAdmin === $auteur->getRole()) {
            return true;
        }
        $lignes = $compte->getPerimetres();

        return Role::SuperAdmin !== $compte->getRole() && [] !== $lignes && array_all(
            $lignes,
            static fn (PerimetreUtilisateur $l): bool => array_any($auteur->getPerimetres(), static fn (PerimetreUtilisateur $a): bool => $a->estGlobalLecture() || $a->contient($l)),
        );
    }

    /** @return list<int> */
    private static function directions(Utilisateur $compte): array
    {
        return array_values(array_unique(array_filter(array_map(static fn (PerimetreUtilisateur $l): ?int => $l->getDirection()?->getId(), $compte->getPerimetres()))));
    }

    private function utilisable(FiltreEnregistre $filtre, Utilisateur $compte): bool
    {
        try {
            $this->recherche->requete(new DemandeRecherche($filtre->definition['recherche'], $filtre->definition['filtre']), $compte, Permission::EtablissementVoir);

            return true;
        } catch (ErreurMetier) {
            return false;
        }
    }

    /** @return array{id: int|null, nom: string, recherche: string, filtre: array<array-key, mixed>|null, portee: string, sien: bool, auteur: string|null, utilisable: bool} */
    private function presenter(FiltreEnregistre $filtre, bool $sien, bool $utilisable): array
    {
        return [
            'id' => $filtre->getId(), 'nom' => $filtre->nom, ...$filtre->definition, 'portee' => $filtre->portee->value,
            'sien' => $sien, 'auteur' => $sien ? null : trim($filtre->getUtilisateur()->getPrenom().' '.$filtre->getUtilisateur()->getNom()),
            // Faux : un critère a disparu, ou n'est plus ouvert à ce compte.
            'utilisable' => $utilisable,
        ];
    }
}
