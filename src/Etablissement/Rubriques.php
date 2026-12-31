<?php

declare(strict_types=1);

namespace App\Etablissement;

use App\Acces\Droits;
use App\Acces\Permission;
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
    /** Transitions du dossier : la seule rubrique qui change une fiche verrouillée. */
    public const string DOSSIER = 'dossier';

    public function __construct(
        private EntityManagerInterface $em,
        private LectureEtablissements $lecture,
        private RequestStack $requetes,
        private DonneesValidees $donneesValidees,
        private Droits $droits,
    ) {
    }

    /**
     * @param Permission       $permission droit déjà vérifié par l'appelant, vérifié de nouveau sous verrou
     * @param \Closure(): void $ecrire
     */
    public function enregistrer(string $rubrique, Etablissement $etablissement, Utilisateur $compte, Permission $permission, \Closure $ecrire): void
    {
        $lue = $this->requetes->getCurrentRequest()?->headers->get(self::ENTETE);
        // Par la connexion : une saisie refusée annule la transaction sans fermer Doctrine.
        $this->em->getConnection()->transactional(function () use ($rubrique, $etablissement, $compte, $permission, $ecrire, $lue): void {
            $this->em->refresh($etablissement, LockMode::PESSIMISTIC_WRITE);
            $this->droits->exigerSur($compte, $permission, $etablissement);
            if (null !== $lue && $lue !== self::empreintes($this->lecture->presenter($etablissement, $compte))[$rubrique]) {
                throw new ErreurMetier('etablissement.modifie_ailleurs', statut: 409);
            }
            if (self::DOSSIER !== $rubrique) {
                self::exigerModifiable($etablissement);
            }
            if (\in_array($rubrique, DonneesValidees::RUBRIQUES, true)) {
                $this->donneesValidees->exiger($etablissement, $compte);
            }
            $ecrire();
        });
    }

    /** À appeler une fois la fiche verrouillée en base et relue. */
    public static function exigerModifiable(Etablissement $etablissement): void
    {
        if ($etablissement->estVerrouille()) {
            throw new ErreurMetier('dossier.verrouille', statut: 409);
        }
    }

    /**
     * @param array<string, mixed> $fiche présentation, telle que le compte la reçoit
     *
     * @return array<string, string>
     */
    public static function empreintes(array $fiche): array
    {
        $identite = array_intersect_key($fiche, array_flip(['nom', 'type_enseignement', 'ordre', 'branche', 'natures']));
        $rubriques = ['identite' => $identite, self::DOSSIER => [$fiche['statut_dossier'], \is_array($fiche['dossier']) ? $fiche['dossier']['soumis_le'] : null]];
        foreach (['devise', 'statut', 'actes', 'localisation', 'contacts', 'profil', 'fondateur', 'chefs', 'classes', 'equipements'] as $cle) {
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
