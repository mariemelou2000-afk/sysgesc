<?php

declare(strict_types=1);

namespace App\Etablissement;

use App\Commun\Erreur\ErreurMetier;
use App\Etablissement\Entity\Etablissement;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Deux personnes qui modifient la même rubrique ne s'écrasent pas : l'écran renvoie l'empreinte de ce qu'il a affiché,
 * et l'écriture est refusée si la rubrique a changé depuis. Deux rubriques différentes ne se gênent pas.
 */
final readonly class Rubriques
{
    /** Facultatif : sans lui, l'écriture n'est pas comparée. */
    public const string ENTETE = 'X-Empreinte';

    public function __construct(
        private EntityManagerInterface $em,
        private LectureEtablissements $lecture,
        private RequestStack $requetes,
    ) {
    }

    /** @param \Closure(): void $ecrire */
    public function enregistrer(string $rubrique, Etablissement $etablissement, Utilisateur $compte, \Closure $ecrire): void
    {
        $lue = $this->requetes->getCurrentRequest()?->headers->get(self::ENTETE);
        // Par la connexion : une saisie refusée annule la transaction sans fermer Doctrine.
        $this->em->getConnection()->transactional(function () use ($rubrique, $etablissement, $compte, $ecrire, $lue): void {
            $this->em->refresh($etablissement, LockMode::PESSIMISTIC_WRITE);
            if (null !== $lue && $lue !== self::empreintes($this->lecture->presenter($etablissement, $compte))[$rubrique]) {
                throw new ErreurMetier('etablissement.modifie_ailleurs', statut: 409);
            }
            $ecrire();
        });
    }

    /**
     * @param array<string, mixed> $fiche présentation, telle que le compte la reçoit
     *
     * @return array<string, string>
     */
    public static function empreintes(array $fiche): array
    {
        $identite = array_intersect_key($fiche, array_flip(['nom', 'type_enseignement', 'ordre', 'branche', 'natures']));
        $rubriques = ['identite' => $identite];
        foreach (['statut', 'actes', 'localisation', 'contacts', 'profil', 'fondateur', 'chefs'] as $cle) {
            $rubriques[$cle] = $fiche[$cle];
        }

        return array_map(static fn (mixed $contenu): string => hash('xxh128', json_encode(self::sansLibelles($contenu), \JSON_THROW_ON_ERROR)), $rubriques);
    }

    /** Les libellés dépendent de la langue et se corrigent dans les listes. */
    private static function sansLibelles(mixed $contenu): mixed
    {
        if (!\is_array($contenu)) {
            return $contenu;
        }
        unset($contenu['libelle']);

        return array_map(self::sansLibelles(...), $contenu);
    }
}
