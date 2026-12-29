<?php

declare(strict_types=1);

namespace App\Import;

use App\Acces\Droits;
use App\Acces\Permission;
use App\Import\Entity\ImportLot;
use App\Import\Modele\Colonne;
use App\Import\Traitement\Traitement;
use App\Utilisateur\Entity\Utilisateur;
use App\Utilisateur\Role;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Accès aux imports et présentation. Le fichier contient des données personnelles : l'auteur et le super-administrateur seulement. */
final readonly class LectureImports
{
    private const int DERNIERS = 30;

    public function __construct(private EntityManagerInterface $em, private Droits $droits, private TranslatorInterface $traducteur)
    {
    }

    public function trouver(int $id, Utilisateur $compte): ImportLot
    {
        $this->droits->exiger($compte, Permission::ImportLancer);
        $lot = $this->em->find(ImportLot::class, $id);
        if (null === $lot || (Role::SuperAdmin !== $compte->getRole() && $lot->getCreePar() !== $compte)) {
            throw new NotFoundHttpException();
        }

        return $lot;
    }

    /** @return list<array<string, mixed>> les plus récents d'abord */
    public function lister(Utilisateur $compte): array
    {
        $this->droits->exiger($compte, Permission::ImportLancer);
        $lots = $this->em->getRepository(ImportLot::class)->findBy(Role::SuperAdmin === $compte->getRole() ? [] : ['creePar' => $compte], ['id' => 'DESC'], self::DERNIERS);

        return array_map($this->resumer(...), $lots);
    }

    /** @return array<string, mixed> */
    public function presenter(ImportLot $lot): array
    {
        return [
            ...$this->resumer($lot),
            'avertissements' => array_map(fn (Message $m): string => $m->traduire($this->traducteur), $lot->getAvertissements()),
            'colonnes' => $lot->getCorrespondance(),
            'champs' => array_map(fn (Colonne $c): array => ['code' => $c->value, 'libelle' => $this->libelle($c), 'indispensable' => \in_array($c, Colonne::INDISPENSABLES, true)], Colonne::cases()),
            'manquantes' => array_map($this->libelle(...), $lot->getManquantes()),
            // Pour l'affichage des boutons ; chaque adresse vérifie de nouveau.
            'actions' => array_keys(array_filter([
                'correspondre' => !$lot->estEfface() && StatutLot::EnCours !== $lot->getStatut() && $lot->estSimulation(),
                'simuler' => Traitement::peutSimuler($lot),
                'executer' => $lot->estSimule(),
                'reprendre' => $lot->estInterrompu(),
            ])),
        ];
    }

    private function libelle(Colonne $colonne): string
    {
        return $this->traducteur->trans("colonne.$colonne->value", domain: 'import');
    }

    /** @return array<string, mixed> */
    private function resumer(ImportLot $lot): array
    {
        return [
            'id' => $lot->getId(),
            'nom' => $lot->getNomOriginal(),
            'statut' => $lot->getStatut()->value,
            'simulation' => $lot->estSimulation(),
            'nombre_lignes' => $lot->getNombreLignes(),
            'position' => $lot->getPosition(),
            'compteurs' => (object) $lot->getCompteurs(),
            'auteur' => $lot->getCreePar()->getEmail(),
            'cree_le' => $lot->getCreeLe()->format(\DATE_ATOM),
            'termine_le' => $lot->getTermineLe()?->format(\DATE_ATOM),
            // Vrai : ni lignes ni rapport, la durée de conservation est passée.
            'efface' => $lot->estEfface(),
        ];
    }
}
