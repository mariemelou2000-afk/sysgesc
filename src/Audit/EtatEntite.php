<?php

declare(strict_types=1);

namespace App\Audit;

use App\Audit\Attribut\DonneeSensible;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;

/** Traduit une entité en valeurs simples pour le journal, avec les noms de colonnes de la base. */
final readonly class EtatEntite
{
    public const string MASQUE = '[masqué]';

    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function identifiant(object $entite): string
    {
        return implode('-', array_map(
            fn (mixed $valeur): string => \is_scalar($valeur = $this->valeur($valeur)) ? (string) $valeur : '',
            $this->em->getClassMetadata($entite::class)->getIdentifierValues($entite),
        ));
    }

    /** @return array<string, mixed> */
    public function complet(object $entite): array
    {
        // Une entité obtenue par référence n'est pas encore lue : ses champs seraient vides.
        $this->em->initializeObject($entite);
        $meta = $this->em->getClassMetadata($entite::class);
        $etat = [];
        foreach ($meta->getFieldNames() as $champ) {
            $etat[$this->colonne($meta, $champ)] = $this->valeurDuChamp($meta, $champ, $meta->getFieldValue($entite, $champ));
        }
        foreach ($meta->getAssociationNames() as $champ) {
            $association = $meta->getAssociationMapping($champ);
            // Les autres associations sont portées, donc auditées, par l'entité d'en face.
            if ($association->isToOneOwningSide() || $association->isManyToManyOwningSide()) {
                $etat[$this->colonne($meta, $champ)] = $this->valeurDuChamp($meta, $champ, $meta->getFieldValue($entite, $champ));
            }
        }

        return $etat;
    }

    /** @param ClassMetadata<object> $meta */
    public function colonne(ClassMetadata $meta, string $champ): string
    {
        if (!$meta->hasAssociation($champ)) {
            return $meta->getColumnName($champ);
        }

        $association = $meta->getAssociationMapping($champ);

        return $association->isToOneOwningSide() ? $association->joinColumns[0]->name : $champ;
    }

    /** @param ClassMetadata<object> $meta */
    public function valeurDuChamp(ClassMetadata $meta, string $champ, mixed $valeur): mixed
    {
        return null !== $valeur && $this->estSensible($meta, $champ) ? self::MASQUE : $this->valeur($valeur);
    }

    /**
     * @param iterable<mixed> $entites
     *
     * @return list<string>
     */
    public function identifiants(iterable $entites): array
    {
        $identifiants = [];
        foreach ($entites as $entite) {
            if (\is_object($entite)) {
                $identifiants[] = $this->identifiant($entite);
            }
        }
        sort($identifiants, \SORT_NATURAL);

        return $identifiants;
    }

    private function valeur(mixed $valeur): mixed
    {
        return match (true) {
            null === $valeur, \is_scalar($valeur) => $valeur,
            $valeur instanceof \DateTimeInterface => $valeur->format(\DATE_ATOM),
            $valeur instanceof \BackedEnum => $valeur->value,
            \is_array($valeur) => array_map($this->valeur(...), $valeur),
            is_iterable($valeur) => $this->identifiants($valeur),
            \is_object($valeur) && !$this->em->getMetadataFactory()->isTransient($valeur::class) => $this->identifiant($valeur),
            $valeur instanceof \Stringable => (string) $valeur,
            default => '['.get_debug_type($valeur).']',
        };
    }

    /** @param ClassMetadata<object> $meta */
    private function estSensible(ClassMetadata $meta, string $champ): bool
    {
        $propriete = explode('.', $champ)[0];
        for ($classe = $meta->getReflectionClass(); $classe; $classe = $classe->getParentClass()) {
            if ($classe->hasProperty($propriete)) {
                return [] !== $classe->getProperty($propriete)->getAttributes(DonneeSensible::class);
            }
        }

        return false;
    }
}
