<?php

declare(strict_types=1);

namespace App\Referentiel\Catalogue;

use App\Recherche\Entity\ChampFiltrable;
use App\Referentiel\Entity\Arrondissement;
use App\Referentiel\Entity\Branche;
use App\Referentiel\Entity\CategorieMedia;
use App\Referentiel\Entity\Commodite;
use App\Referentiel\Entity\Cycle;
use App\Referentiel\Entity\Departement;
use App\Referentiel\Entity\Direction;
use App\Referentiel\Entity\FamilleNiveau;
use App\Referentiel\Entity\ListeDiverse;
use App\Referentiel\Entity\ModeFonctionnement;
use App\Referentiel\Entity\NatureTechnique;
use App\Referentiel\Entity\Niveau;
use App\Referentiel\Entity\OptionNiveau;
use App\Referentiel\Entity\Ordre;
use App\Referentiel\Entity\RaisonNonFonctionnel;
use App\Referentiel\Entity\Referentiel;
use App\Referentiel\Entity\Regime;
use App\Referentiel\Entity\Region;
use App\Referentiel\Entity\SousSysteme;
use App\Referentiel\Entity\Specialite;
use App\Referentiel\Entity\StatutEtablissement;
use App\Referentiel\Entity\TypeActe;
use App\Referentiel\Entity\TypeEnseignement;
use App\Referentiel\Entity\TypeExtension;
use App\Referentiel\Entity\TypeLocal;
use App\Referentiel\Entity\TypePiece;
use App\Referentiel\Entity\UniteOrganisationnelle;
use App\Referentiel\Entity\Zone;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Listes administrables. Une liste porte le nom de sa table ; ses colonnes sont déduites du modèle
 * Doctrine : ajouter une colonne à une entité suffit pour qu'elle soit administrable.
 */
final readonly class Catalogue
{
    /** Regroupement dans le menu. */
    private const array GROUPES = [
        'geographie' => [Region::class, Departement::class, Arrondissement::class, Zone::class],
        'enseignement' => [
            Direction::class, TypeEnseignement::class, Branche::class, NatureTechnique::class, FamilleNiveau::class,
            Niveau::class, OptionNiveau::class, Specialite::class, SousSysteme::class, Cycle::class,
        ],
        'etablissement' => [Ordre::class, ModeFonctionnement::class, Regime::class, StatutEtablissement::class, RaisonNonFonctionnel::class],
        'dossier' => [TypeActe::class, TypeExtension::class, TypePiece::class],
        'profil' => [CategorieMedia::class, TypeLocal::class, Commodite::class, ListeDiverse::class],
        'organisation' => [UniteOrganisationnelle::class],
        'consultation' => [ChampFiltrable::class],
    ];
    private const array PORTEES = [
        Departement::class => ['region'],
        Arrondissement::class => ['departement'],
        Branche::class => ['typeEnseignement'],
        Niveau::class => ['familleNiveau', 'sousSysteme'],
        OptionNiveau::class => ['niveau', 'familleNiveau'],
        ListeDiverse::class => ['liste'],
        UniteOrganisationnelle::class => ['direction', 'parent'],
    ];

    /** Éléments créés par la plateforme : seuls le libellé, l'ordre et l'état se changent. */
    private const array FERMEES = [ChampFiltrable::class];

    public function __construct(private EntityManagerInterface $em)
    {
    }

    /** @return list<Definition> */
    public function toutes(): array
    {
        $definitions = [];
        foreach (self::GROUPES as $groupe => $classes) {
            foreach ($classes as $classe) {
                $definitions[] = $this->definir($groupe, $classe);
            }
        }

        return $definitions;
    }

    public function liste(string $nom): Definition
    {
        foreach (self::GROUPES as $groupe => $classes) {
            foreach ($classes as $classe) {
                if ($nom === $this->em->getClassMetadata($classe)->getTableName()) {
                    return $this->definir($groupe, $classe);
                }
            }
        }
        throw new NotFoundHttpException();
    }

    /** @param class-string<Referentiel> $classe */
    private function definir(string $groupe, string $classe): Definition
    {
        $meta = $this->em->getClassMetadata($classe);
        if (\in_array($classe, self::FERMEES, true)) {
            return new Definition($meta->getTableName(), $groupe, $classe, [], [], fermee: true);
        }
        $communs = $this->em->getClassMetadata(Zone::class)->getFieldNames(); // Gabarit R seul.

        $champs = [];
        // Les liens d'abord : ils situent l'élément.
        foreach ($meta->getAssociationNames() as $propriete) {
            $nom = self::nom($propriete);
            $association = $meta->getAssociationMapping($propriete);
            $cible = $association->targetEntity;
            if (!is_subclass_of($cible, Referentiel::class)) {
                throw new \LogicException("Lien vers une classe qui n'est pas une liste : $classe.$propriete");
            }
            $champs[$nom] = new Champ(
                $nom,
                $propriete,
                $association->isManyToManyOwningSide() ? TypeChamp::Liens : TypeChamp::Lien,
                $association->isToOneOwningSide() && false === $association->joinColumns[0]->nullable,
                liste: $this->em->getClassMetadata($cible)->getTableName(),
                classeLiee: $cible,
            );
        }
        foreach (array_diff($meta->getFieldNames(), $communs) as $propriete) {
            $nom = self::nom($propriete);
            $champs[$nom] = $this->colonne($meta, $nom, $propriete);
        }

        return new Definition($meta->getTableName(), $groupe, $classe, $champs, self::PORTEES[$classe] ?? []);
    }

    /** @param ClassMetadata<Referentiel> $meta */
    private function colonne(ClassMetadata $meta, string $nom, string $propriete): Champ
    {
        $colonne = $meta->getFieldMapping($propriete);
        $type = match (true) {
            null !== $colonne->enumType => TypeChamp::Choix,
            Types::BOOLEAN === $colonne->type => TypeChamp::Booleen,
            \in_array($colonne->type, [Types::SMALLINT, Types::INTEGER], true) => TypeChamp::Nombre,
            default => TypeChamp::Texte,
        };

        return new Champ(
            $nom,
            $propriete,
            $type,
            TypeChamp::Booleen !== $type && true !== $colonne->nullable,
            TypeChamp::Texte === $type ? $colonne->length ?? 255 : null,
            enumeration: $colonne->enumType,
        );
    }

    private static function nom(string $propriete): string
    {
        return strtolower((string) preg_replace('/(?<=[a-z0-9])[A-Z]/', '_$0', $propriete));
    }
}
