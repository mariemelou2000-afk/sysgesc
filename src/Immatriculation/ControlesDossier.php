<?php

declare(strict_types=1);

namespace App\Immatriculation;

use App\Commun\Langue\Libelleur;
use App\Etablissement\Entity\Acte;
use App\Etablissement\Entity\ChefEtablissement;
use App\Etablissement\Entity\Etablissement;
use App\Etablissement\Entity\Fondateur;
use App\Etablissement\Entity\PieceJointe;
use App\Referentiel\Entity\TypePiece;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** Ce qu'il faut pour soumettre puis valider un dossier (RG-01 à RG-03, RG-41, RG-44). */
final readonly class ControlesDossier
{
    /** Rubriques où il peut manquer quelque chose, dans l'ordre de saisie. */
    private const array RUBRIQUES = ['identite', 'actes', 'localisation', 'profil', 'fondateur', 'pieces'];
    /** Sa pièce n'a de sens que si une extension est saisie. */
    private const string PIECE_EXTENSION = 'ARRETE_EXTENSION';

    public function __construct(
        private EntityManagerInterface $em,
        private Libelleur $libelleur,
        private EtatProximite $proximite,
        #[Autowire(param: 'app.proximite.obligatoire_avant_soumission')]
        private bool $proximiteObligatoire,
    ) {
    }

    /** @return list<string> celles qui concernent cet établissement */
    public static function rubriques(Etablissement $e): array
    {
        return array_values(array_filter(self::RUBRIQUES, static fn (string $r): bool => 'fondateur' !== $r || $e->aUnFondateur()));
    }

    /** @return list<Manque> vide : le dossier peut être soumis */
    public function manques(Etablissement $e): array
    {
        $manques = [];
        $exiger = static function (bool $present, string $rubrique, string $champ, string $cle) use (&$manques): void {
            if (!$present) {
                $manques[] = new Manque($rubrique, $champ, $cle);
            }
        };

        $type = $e->getTypeEnseignement();
        $exiger(!$type->necessiteBranche || null !== $e->getBranche(), 'identite', 'branche', 'dossier.branche');
        $exiger(!$type->necessiteNatures || [] !== $e->getNatures(), 'identite', 'natures', 'dossier.natures');

        $actes = $this->actes($e);
        $creation = $actes[Acte::CREATION] ?? null;
        $ouverture = $actes[Acte::OUVERTURE] ?? null;
        $exiger(null !== $creation, 'actes', 'creation', 'dossier.creation');
        $exiger(null !== $ouverture, 'actes', 'ouverture', 'dossier.ouverture');
        $exiger(null === $creation || null === $ouverture || $creation->getDateActe() <= $ouverture->getDateActe(), 'actes', 'ouverture', 'acte.ouverture_avant_creation');

        $exiger(null !== $e->arrondissement, 'localisation', 'arrondissement', 'dossier.arrondissement');
        $exiger(null !== $e->sousSysteme, 'profil', 'sous_systeme', 'dossier.sous_systeme');
        $exiger(null !== $e->cycle, 'profil', 'cycle', 'dossier.cycle');
        $exiger(null !== $e->modeFonctionnement, 'profil', 'mode_fonctionnement', 'dossier.mode_fonctionnement');
        $exiger(null !== $e->regime, 'profil', 'regime', 'dossier.regime');
        $exiger(!$e->aUnFondateur() || $this->existe(Fondateur::class, $e), 'fondateur', 'fondateur', 'dossier.fondateur');

        $presentes = $this->typesPresents($e);
        foreach ($this->em->getRepository(TypePiece::class)->findBy(['obligatoireValidation' => true, 'actif' => true], ['rang' => 'ASC', 'id' => 'ASC']) as $piece) {
            // Le scan de l'attestation n'existe qu'après la validation : il ne peut pas la conditionner.
            $utile = TypePiece::ATTESTATION_SIGNEE !== $piece->getCode() && (self::PIECE_EXTENSION !== $piece->getCode() || isset($actes[Acte::EXTENSION]))
                && ($e->aUnFondateur() || !\in_array($piece->getCode(), TypePiece::PRIVE_SEULEMENT, true));
            if ($utile && !\in_array($piece->getId(), $presentes, true)) {
                $manques[] = new Manque('pieces', 'pieces.'.strtolower($piece->getCode()), 'dossier.piece', ['{{ type }}' => $this->libelleur->libelle($piece)]);
            }
        }

        if ($this->proximiteObligatoire && !$this->proximite->aJour($e)) {
            $manques[] = new Manque('position', 'proximite', 'dossier.proximite');
        }

        return $manques;
    }

    /** @return list<Manque> utiles, jamais bloquants (docs/12, H12) */
    public function conseils(Etablissement $e): array
    {
        $conseils = [];
        if (!$this->existe(ChefEtablissement::class, $e)) {
            $conseils[] = new Manque('chefs', 'chefs', 'dossier.chef');
        }
        if (null === $e->getPosition()) {
            $conseils[] = new Manque('position', 'position', 'dossier.position');
        }

        return $conseils;
    }

    /** @return array<string, Acte> un acte par code de type */
    private function actes(Etablissement $e): array
    {
        $actes = [];
        foreach ($this->em->getRepository(Acte::class)->findBy(['etablissement' => $e]) as $acte) {
            $actes[$acte->getTypeActe()->getCode()] = $acte;
        }

        return $actes;
    }

    /** @return list<int> */
    private function typesPresents(Etablissement $e): array
    {
        /** @var list<int|string> $types */
        $types = $this->em->createQuery('SELECT DISTINCT IDENTITY(p.typePiece) FROM '.PieceJointe::class.' p WHERE p.etablissement = :fiche')
            ->setParameter('fiche', $e)->getSingleColumnResult();

        return array_map(intval(...), $types);
    }

    /** @param class-string $classe */
    private function existe(string $classe, Etablissement $e): bool
    {
        return $this->em->getRepository($classe)->count(['etablissement' => $e]) > 0;
    }
}
