<?php

declare(strict_types=1);

namespace App\Referentiel;

use App\Codification\Entity\RegleCodeType;
use App\Codification\ValidateurCode;
use App\Codification\Versions;
use App\Commun\Erreur\ErreurMetier;
use App\Referentiel\Catalogue\Champ;
use App\Referentiel\Catalogue\Definition;
use App\Referentiel\Catalogue\TypeChamp;
use App\Referentiel\Dto\SaisieElement;
use App\Referentiel\Entity\Commodite;
use App\Referentiel\Entity\ListeDiverse;
use App\Referentiel\Entity\Niveau;
use App\Referentiel\Entity\OptionNiveau;
use App\Referentiel\Entity\Ordre;
use App\Referentiel\Entity\Referentiel;
use App\Referentiel\Entity\Specialite;
use App\Referentiel\Entity\StatutEtablissement;
use App\Referentiel\Entity\TypeEnseignement;
use App\Referentiel\Entity\UniteOrganisationnelle;
use App\Referentiel\Usage\ClassesDeclarees;
use App\Referentiel\Usage\Usages;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\Exception\ValidationFailedException;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Ajout, modification, suppression et ordre des éléments de liste (RG-70, RG-71). */
final readonly class GestionReferentiels
{
    public function __construct(
        private EntityManagerInterface $em,
        private Usages $usages,
        private ValidateurCode $codes,
        private Versions $versions,
        private TranslatorInterface $traducteur,
        private ClassesDeclarees $classes,
    ) {
    }

    public function creer(Definition $liste, SaisieElement $saisie): Referentiel
    {
        if ($liste->fermee) {
            throw new ErreurMetier('referentiel.liste_fermee', statut: 409);
        }
        $valeurs = $this->controler($liste, $saisie, null);

        $arguments = ['code' => $saisie->code, 'libelleFr' => trim($saisie->libelleFr), 'libelleEn' => $this->vide($saisie->libelleEn)];
        $classe = new \ReflectionClass($liste->classe);
        foreach ($classe->getConstructor()?->getParameters() ?? [] as $parametre) {
            $nom = $parametre->getName();
            if ('portee' === $nom) { // OptionNiveau : un niveau ou une famille.
                $arguments[$nom] = $valeurs['niveau'] ?? $valeurs['familleNiveau'];
            } elseif (\array_key_exists($nom, $valeurs)) {
                $arguments[$nom] = $this->convertir($liste->champ($nom), $valeurs[$nom]);
            }
        }
        $element = $classe->newInstanceArgs($arguments);

        $this->enregistrer(function () use ($liste, $element, $saisie, $valeurs): void {
            $this->verrouillerCodes($liste, null, $valeurs);
            $this->remplir($liste, $element, $saisie, $valeurs);
            $element->setRang($this->dernierRang($liste, $element) + 1);
            $this->em->persist($element);
            if (null !== ($valeurs['codeMatricule'] ?? null)) {
                $this->versions->creer($liste->nom.' : '.$element->getCode());
            }
        });

        return $element;
    }

    public function modifier(Definition $liste, Referentiel $element, SaisieElement $saisie): void
    {
        $valeurs = $this->controler($liste, $saisie, $element);

        $this->enregistrer(function () use ($liste, $element, $saisie, $valeurs): void {
            $this->verrouillerCodes($liste, $element, $valeurs);
            $portee = $this->portee($liste, $element);
            $this->remplir($liste, $element, $saisie, $valeurs);
            if ($portee !== $this->portee($liste, $element)) {
                $element->setRang($this->dernierRang($liste, $element) + 1);
            }
            // Famille, sous-système, portée ou natures d'un élément déjà déclaré par des établissements.
            if (\in_array($liste->classe, [Niveau::class, OptionNiveau::class, Specialite::class, TypeEnseignement::class], true)) {
                $this->em->flush();
                $this->classes->exigerCoherentes();
            }
        });
    }

    public function supprimer(Definition $liste, Referentiel $element): void
    {
        if ($element->estInitial()) {
            throw new ErreurMetier('referentiel.element.initial', statut: 409);
        }
        if ($element instanceof StatutEtablissement && $element->defautCreation) {
            throw new ErreurMetier('referentiel.element.statut_defaut', statut: 409);
        }
        $utilisations = $this->utilisations($liste, $element);
        if ($utilisations > 0) {
            throw new ErreurMetier('referentiel.element.utilise', ['nombre' => $utilisations], 409);
        }

        $this->enregistrer(fn () => $this->em->remove($element));
    }

    /** Échange l'élément avec son voisin dans sa portée ; sans effet au bout de la liste. */
    public function deplacer(Definition $liste, Referentiel $element, bool $versLeHaut): void
    {
        $this->enregistrer(function () use ($liste, $element, $versLeHaut): void {
            $voisins = $this->em->getRepository($liste->classe)->findBy($this->portee($liste, $element), ['rang' => 'ASC', 'id' => 'ASC']);
            $position = array_search($element, $voisins, true);
            \assert(\is_int($position));
            $cible = $position + ($versLeHaut ? -1 : 1);
            if (!isset($voisins[$cible])) {
                return;
            }

            // Les rangs déjà distincts sont conservés : seuls deux éléments changent.
            $rangs = array_map(static fn (Referentiel $e): int => $e->getRang(), $voisins);
            if (\count(array_unique($rangs)) !== \count($rangs)) {
                $rangs = range(1, \count($voisins));
            }
            [$voisins[$position], $voisins[$cible]] = [$voisins[$cible], $voisins[$position]];
            foreach ($voisins as $i => $voisin) {
                $voisin->setRang($rangs[$i]);
            }
        });
    }

    /**
     * Attend la fin de tout autre changement de code. La base ne garantit pas qu'un code d'ordre
     * reste dans un seul secteur : ce contrôle est refait ici, sur les valeurs à jour.
     *
     * @param array<string, mixed> $valeurs
     */
    private function verrouillerCodes(Definition $liste, ?Referentiel $element, array $valeurs): void
    {
        $ordre = Ordre::class === $liste->classe;
        // Une modification ne touche au code que par le secteur d'un ordre.
        if (!isset($liste->champs[Champ::CODE_MATRICULE]) || (null !== $element && !$ordre)) {
            return;
        }
        $this->versions->verrouiller();
        if (!$ordre) {
            return; // La base garantit l'unicité des autres codes.
        }
        if (null !== $element) {
            $this->em->refresh($element);
        }
        $refus = new ConstraintViolationList();
        $this->controlerCodeMatricule($liste, $element, $valeurs, $refus);
        if ($refus->count() > 0) {
            throw new ErreurMetier('erreur.conflit', statut: 409);
        }
    }

    /** @param \Closure(): mixed $ecriture */
    private function enregistrer(\Closure $ecriture): void
    {
        try {
            $this->em->wrapInTransaction($ecriture);
        } catch (UniqueConstraintViolationException) {
            // Contrôlé avant l'écriture : un autre administrateur vient de prendre ce code.
            throw new ErreurMetier('erreur.conflit', statut: 409);
        } catch (ForeignKeyConstraintViolationException) {
            throw new ErreurMetier('referentiel.element.utilise', ['nombre' => 1], 409);
        }
    }

    /** @param array<string, mixed> $valeurs par propriété */
    private function remplir(Definition $liste, Referentiel $element, SaisieElement $saisie, array $valeurs): void
    {
        $meta = $this->em->getClassMetadata($liste->classe);
        if ($saisie->code !== $element->getCode()) {
            $meta->setFieldValue($element, 'code', $saisie->code);
        }
        $element->definirLibelles(trim($saisie->libelleFr), $this->vide($saisie->libelleEn));
        $element->setActif($saisie->actif);
        $element->setAVerifier($saisie->aVerifier);
        $element->setNote($this->vide($saisie->note));

        foreach ($valeurs as $propriete => $valeur) {
            $champ = $liste->champ($propriete);
            if (TypeChamp::Liens !== $champ->type) {
                $meta->setFieldValue($element, $propriete, $this->convertir($champ, $valeur));
                continue;
            }
            // Modifier la collection existante : le journal compare son état avant et après.
            $collection = $meta->getFieldValue($element, $propriete);
            \assert($collection instanceof Collection && \is_array($valeur));
            foreach ($collection->toArray() as $lie) {
                if (!\in_array($lie, $valeur, true)) {
                    $collection->removeElement($lie);
                }
            }
            foreach ($valeur as $lie) {
                if (!$collection->contains($lie)) {
                    $collection->add($lie);
                }
            }
        }
        $this->garderUnSeulStatutParDefaut($element);
    }

    /** Un seul statut par défaut à la création (RG-20) : le nouveau remplace l'ancien. */
    private function garderUnSeulStatutParDefaut(Referentiel $element): void
    {
        if (!$element instanceof StatutEtablissement || !$element->defautCreation) {
            return;
        }
        foreach ($this->em->getRepository(StatutEtablissement::class)->findBy(['defautCreation' => true]) as $autre) {
            if ($autre !== $element) {
                $autre->defautCreation = false;
            }
        }
    }

    private function convertir(Champ $champ, mixed $valeur): mixed
    {
        return null !== $champ->enumeration && \is_string($valeur) ? $champ->enumeration::from($valeur) : $valeur;
    }

    /**
     * Contrôle toute la saisie avant de signaler les refus, champ par champ.
     *
     * @return array<string, mixed> valeurs des colonnes propres à la liste, par propriété
     */
    private function controler(Definition $liste, SaisieElement $saisie, ?Referentiel $element): array
    {
        $refus = new ConstraintViolationList();
        $meta = $this->em->getClassMetadata($liste->classe);
        $verrouille = null !== $element && ($element->estInitial() || $this->utilisations($liste, $element) > 0);

        $valeurs = [];
        foreach ($liste->champs as $champ) {
            $actuelle = null === $element ? null : $meta->getFieldValue($element, $champ->propriete);
            $recue = $saisie->champs[$champ->nom] ?? null;
            if (null !== $element && $champ->estCodeMatricule()) {
                // Modifiable seulement dans l'écran des codes, qui crée une version (US-013).
                if (\array_key_exists($champ->nom, $saisie->champs) && $recue !== $actuelle) {
                    $this->refuser($refus, "champs.$champ->nom", 'referentiel.code_matricule_verrouille');
                }
                continue;
            }
            [$valeur, $cle] = $this->lire($champ, $recue);
            if (null !== $cle) {
                $this->refuser($refus, "champs.$champ->nom", $cle, ['{{ limit }}' => (string) $champ->longueur]);
                continue;
            }
            // Sa règle simple deviendrait une règle générale, valable pour toutes les natures (RG-14).
            if ($element instanceof TypeEnseignement && 'necessite_natures' === $champ->nom && $valeur !== $actuelle
                && null !== $this->em->getRepository(RegleCodeType::class)->findOneBy(['typeEnseignement' => $element])
            ) {
                $this->refuser($refus, "champs.$champ->nom", 'regle_code_type.type_avec_regles');
            }
            // Le nom de la liste fait partie de la clé d'un choix, comme son code.
            if ($verrouille && $element instanceof ListeDiverse && 'liste' === $champ->nom && $valeur !== $actuelle) {
                $this->refuser($refus, "champs.$champ->nom", 'referentiel.code_verrouille');
            }
            $valeurs[$champ->propriete] = $valeur;
        }
        if ($refus->count() > 0) {
            throw new ValidationFailedException($saisie, $refus);
        }

        if ($verrouille && $saisie->code !== $element->getCode()) {
            $this->refuser($refus, 'code', 'referentiel.code_verrouille');
        }
        $homonymes = $this->em->createQueryBuilder()->select('e')->from($liste->classe, 'e')
            ->where('e.code = :code')->setParameter('code', $saisie->code);
        if (ListeDiverse::class === $liste->classe) {
            $homonymes->andWhere('e.liste = :liste')->setParameter('liste', $valeurs['liste']);
        }
        if (!\in_array($homonymes->getQuery()->getOneOrNullResult(), [null, $element], true)) {
            $this->refuser($refus, 'code', 'referentiel.code_pris');
        }
        if (OptionNiveau::class === $liste->classe && (null === $valeurs['niveau']) === (null === $valeurs['familleNiveau'])) {
            $this->refuser($refus, 'champs.niveau', 'referentiel.option_portee');
        }
        $this->controlerFamille($liste, $valeurs, $refus);
        if (Commodite::class === $liste->classe && \in_array($valeurs['typeValeur'], [TypeValeur::Choix->value, TypeValeur::Multiple->value], true) !== (null !== $valeurs['liste'])) {
            $this->refuser($refus, 'champs.liste', 'referentiel.commodite_liste');
        }
        if (Commodite::class === $liste->classe) {
            \assert(null === $element || $element instanceof Commodite);
            $this->controlerCommodite($element, $valeurs, $refus);
        }
        if (UniteOrganisationnelle::class === $liste->classe) {
            $this->controlerUnite($element, $valeurs, $refus);
        }
        if (StatutEtablissement::class === $liste->classe) {
            $etaitDefaut = $element instanceof StatutEtablissement && $element->defautCreation;
            if ($etaitDefaut && true !== $valeurs['defautCreation']) {
                $this->refuser($refus, 'champs.defaut_creation', 'referentiel.statut_defaut_requis');
            } elseif (true === $valeurs['defautCreation'] && !$saisie->actif) {
                $this->refuser($refus, 'champs.defaut_creation', 'referentiel.statut_defaut_actif');
            }
        }
        $this->controlerCodeMatricule($liste, $element, $valeurs, $refus);
        if ($refus->count() > 0) {
            throw new ValidationFailedException($saisie, $refus);
        }

        return $valeurs;
    }

    /**
     * Une gestion déléguée n'envoie rien dans une autre famille (RG-111).
     *
     * @param array<string, mixed> $valeurs
     */
    private function controlerFamille(Definition $liste, array $valeurs, ConstraintViolationList $refus): void
    {
        if (null === $liste->limite) {
            return;
        }
        foreach (['niveau', 'familleNiveau'] as $propriete) {
            $lie = $valeurs[$propriete] ?? null;
            if ($lie instanceof Referentiel && !$liste->limite->contient($lie)) {
                $this->refuser($refus, 'champs.'.$liste->champ($propriete)->nom, 'referentiel.famille_non_deleguee');
            }
        }
    }

    /**
     * La condition est une question « oui ou non » posée à tous ; le type et la liste d'une question à laquelle on a répondu ne changent plus,
     * sauf d'un choix à plusieurs : les réponses déjà données restent vraies.
     *
     * @param array<string, mixed> $valeurs
     */
    private function controlerCommodite(?Commodite $element, array $valeurs, ConstraintViolationList $refus): void
    {
        $condition = $valeurs['siCommodite'] ?? null;
        $depend = null !== $element && null !== $this->em->getRepository(Commodite::class)->findOneBy(['siCommodite' => $element]);
        if ($condition instanceof Commodite && ($condition === $element || $depend || TypeValeur::Booleen !== $condition->typeValeur || null !== $condition->siCommodite)) {
            $this->refuser($refus, 'champs.si_commodite', 'referentiel.commodite_condition');
        }
        if (null === $element) {
            return;
        }
        $utilisee = ($this->usages->compter(Commodite::class, [$element])[(int) $element->getId()] ?? 0) > 0;
        foreach (['typeValeur' => ['type_valeur', $element->typeValeur->value], 'liste' => ['liste', $element->liste]] as $propriete => [$champ, $actuelle]) {
            $elargie = TypeValeur::Choix->value === $actuelle && TypeValeur::Multiple->value === $valeurs[$propriete];
            if ($utilisee && !$elargie && $valeurs[$propriete] !== $actuelle) {
                $this->refuser($refus, "champs.$champ", 'referentiel.commodite_utilisee');
            }
        }
    }

    /**
     * Une unité et ses subdivisions sont dans la même direction, sans boucle.
     *
     * @param array<string, mixed> $valeurs
     */
    private function controlerUnite(?Referentiel $unite, array $valeurs, ConstraintViolationList $refus): void
    {
        $parent = $valeurs['parent'];
        if ($parent instanceof UniteOrganisationnelle && $parent->direction !== $valeurs['direction']) {
            $this->refuser($refus, 'champs.parent', 'referentiel.unite_autre_direction');
        }
        if (null === $unite) {
            return;
        }
        for ($ancetre = $parent; $ancetre instanceof UniteOrganisationnelle; $ancetre = $ancetre->parent) {
            if ($ancetre === $unite) {
                $this->refuser($refus, 'champs.parent', 'referentiel.unite_boucle');
                break;
            }
        }
        foreach ($this->em->getRepository(UniteOrganisationnelle::class)->findBy(['parent' => $unite]) as $subdivision) {
            if ($subdivision->direction !== $valeurs['direction']) {
                $this->refuser($refus, 'champs.direction', 'referentiel.unite_subdivisions');
                break;
            }
        }
    }

    /** @param array<string, mixed> $valeurs */
    private function controlerCodeMatricule(Definition $liste, ?Referentiel $element, array $valeurs, ConstraintViolationList $refus): void
    {
        $champ = $liste->champs[Champ::CODE_MATRICULE] ?? null;
        if (null === $champ) {
            return;
        }
        $code = null === $element
            ? $valeurs[$champ->propriete]
            : $this->em->getClassMetadata($liste->classe)->getFieldValue($element, $champ->propriete);
        if (!\is_string($code)) {
            return;
        }

        // Sur un ordre existant, c'est le secteur qui peut avoir changé.
        $secteur = Ordre::class === $liste->classe && \is_string($valeurs['secteur']) ? Secteur::from($valeurs['secteur']) : null;
        $cle = $this->codes->refus($liste->classe, $code, (int) $champ->longueur, (int) $champ->longueur, $element?->getId(), $secteur);
        if (null !== $cle) {
            $this->refuser($refus, null === $element ? "champs.$champ->nom" : 'champs.secteur', $cle, ['{{ limit }}' => (string) $champ->longueur]);
        }
    }

    /** @return array{mixed, string|null} valeur et clé du refus */
    private function lire(Champ $champ, mixed $recue): array
    {
        if (TypeChamp::Texte === $champ->type && \is_string($recue)) {
            $recue = trim($recue);
        }
        if (null === $recue || '' === $recue) {
            return match (true) {
                $champ->requis => [null, 'referentiel.requis'],
                TypeChamp::Booleen === $champ->type => [false, null],
                TypeChamp::Liens === $champ->type => [[], null],
                default => [null, null],
            };
        }

        $inconnue = [null, 'referentiel.valeur_inconnue'];

        return match ($champ->type) {
            TypeChamp::Texte => match (true) {
                !\is_string($recue) => $inconnue,
                null !== $champ->longueur && mb_strlen($recue) > $champ->longueur => [null, 'referentiel.trop_long'],
                default => [$recue, null],
            },
            TypeChamp::Nombre => \is_int($recue) && $recue >= 1 && $recue <= 99 ? [$recue, null] : $inconnue,
            TypeChamp::Booleen => \is_bool($recue) ? [$recue, null] : $inconnue,
            TypeChamp::Choix => \is_string($recue) && null !== $champ->enumeration && null !== $champ->enumeration::tryFrom($recue) ? [$recue, null] : $inconnue,
            TypeChamp::Lien => null === ($lie = $this->lie($champ, $recue)) ? $inconnue : [$lie, null],
            TypeChamp::Liens => $this->lireLiens($champ, $recue) ?? $inconnue,
        };
    }

    /** @return array{list<Referentiel>, null}|null */
    private function lireLiens(Champ $champ, mixed $recue): ?array
    {
        if (!\is_array($recue)) {
            return null;
        }
        $lies = [];
        foreach ($recue as $id) {
            $lie = $this->lie($champ, $id);
            if (null === $lie) {
                return null;
            }
            $lies[(int) $lie->getId()] = $lie;
        }

        return [array_values($lies), null];
    }

    private function lie(Champ $champ, mixed $id): ?Referentiel
    {
        return null !== $champ->classeLiee && \is_int($id) ? $this->em->find($champ->classeLiee, $id) : null;
    }

    /** @param array<string, string> $parametres */
    private function refuser(ConstraintViolationList $refus, string $champ, string $cle, array $parametres = []): void
    {
        $message = $this->traducteur->trans($cle, $parametres, 'validators');
        $refus->add(new ConstraintViolation($message, $cle, $parametres, null, $champ, null));
    }

    private function utilisations(Definition $liste, Referentiel $element): int
    {
        return $this->usages->compter($liste->classe, [$element])[(int) $element->getId()] ?? 0;
    }

    /** @return array<string, mixed> */
    private function portee(Definition $liste, Referentiel $element): array
    {
        $meta = $this->em->getClassMetadata($liste->classe);
        $portee = [];
        foreach ($liste->portee as $propriete) {
            $portee[$propriete] = $meta->getFieldValue($element, $propriete);
        }

        return $portee;
    }

    private function dernierRang(Definition $liste, Referentiel $element): int
    {
        $dernier = $this->em->getRepository($liste->classe)->findOneBy($this->portee($liste, $element), ['rang' => 'DESC']);

        return $dernier?->getRang() ?? 0;
    }

    private function vide(?string $texte): ?string
    {
        $texte = trim((string) $texte);

        return '' === $texte ? null : $texte;
    }
}
