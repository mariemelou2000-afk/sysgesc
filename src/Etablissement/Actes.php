<?php

declare(strict_types=1);

namespace App\Etablissement;

use App\Attestation\Attestations;
use App\Commun\Calendrier;
use App\Commun\Erreur\ErreurMetier;
use App\Commun\Langue\Langue;
use App\Commun\Saisie\Controle;
use App\Commun\Saisie\Controles;
use App\Etablissement\Dto\SaisieActe;
use App\Etablissement\Dto\SaisieActes;
use App\Etablissement\Entity\Acte;
use App\Etablissement\Entity\Etablissement;
use App\Etablissement\Entity\PieceJointe;
use App\Extension\Applications;
use App\Extension\Avis;
use App\Extension\EtatEtablissement;
use App\Extension\PassagesPolyvalents;
use App\Referentiel\EffetExtension;
use App\Referentiel\Entity\Cycle;
use App\Referentiel\Entity\NatureTechnique;
use App\Referentiel\Entity\SousSysteme;
use App\Referentiel\Entity\TypeActe;
use App\Referentiel\Entity\TypeExtension;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Arrêtés de création, d'ouverture et d'extension (US-032). Le droit est vérifié par le contrôleur. */
final readonly class Actes
{
    /** Uniques par établissement : champ de la saisie => code du type. */
    private const array UNIQUES = ['creation' => Acte::CREATION, 'ouverture' => Acte::OUVERTURE];

    public function __construct(
        private EntityManagerInterface $em,
        private Controles $controles,
        private Calendrier $calendrier,
        private Liens $liens,
        private DonneesValidees $donneesValidees,
        private Avis $avis,
        private TranslatorInterface $traducteur,
    ) {
    }

    public function enregistrer(Etablissement $etablissement, SaisieActes $saisie, Utilisateur $auteur): void
    {
        $actes = $this->de($etablissement);
        $controle = $this->controles->ouvrir();
        /** @var list<\Closure(): ?Acte> $ecritures */
        $ecritures = [];
        $dates = [];
        foreach (self::UNIQUES as $champ => $code) {
            $acte = array_find($actes, static fn (Acte $a): bool => $a->getTypeActe()->getCode() === $code);
            $recu = $saisie->{$champ};
            // Après la validation, un agent ajoute des extensions sans renvoyer ces deux arrêtés.
            if (!$this->donneesValidees->modifiables($etablissement, $auteur)) {
                if (!$recu->estVide() || null !== $recu->piece) {
                    throw new AccessDeniedException();
                }
                continue;
            }
            // Rien de saisi : le dossier est simplement incomplet. Un acte enregistré, lui, ne s'efface pas.
            if (null === $acte && $recu->estVide()) {
                continue;
            }
            $ecritures[] = $this->lire($controle, $etablissement, $recu, $champ, $code, $acte, $dates, $auteur);
        }
        // RG-06, une fois les deux dates connues.
        if (isset($dates['creation'], $dates['ouverture']) && $dates['ouverture'] < $dates['creation']) {
            $controle->refuser('ouverture.date', 'acte.ouverture_avant_creation');
        }
        foreach ($saisie->extensions as $rang => $recu) {
            $champ = "extensions[$rang]";
            $acte = null;
            if (null !== $recu->id) {
                $acte = array_find($actes, static fn (Acte $a): bool => $a->getId() === $recu->id && null !== $a->getTypeExtension());
                // Saisi par la DESTP, modifié et retiré par elle seule (RG-45).
                if (null !== $acte && !$acte->estApplique() && PassagesPolyvalents::estPassage($acte)) {
                    $controle->refuser("$champ.type_extension", 'acte.passage_polyvalent');
                    continue;
                }
                if (null === $acte || $acte->estApplique()) {
                    $controle->refuser($champ, null === $acte ? 'referentiel.valeur_inconnue' : 'acte.applique');
                    continue;
                }
            }
            $ecritures[] = $this->lire($controle, $etablissement, $recu, $champ, Acte::EXTENSION, $acte, $dates, $auteur);
        }
        $controle->terminer($saisie);

        $changes = array_values(array_filter(array_map(static fn (\Closure $ecrire): ?Acte => $ecrire(), $ecritures)));
        $etablissement->marquerModifie($auteur, $this->calendrier->maintenant());
        try {
            $this->em->flush();
        } catch (UniqueConstraintViolationException $erreur) {
            // Le même acte vient d'être enregistré par quelqu'un d'autre.
            throw new ErreurMetier('erreur.conflit', statut: 409);
        }
        if (Attestations::estImmatricule($etablissement) && array_any($changes, static fn (Acte $a): bool => self::attendApplication($a) && [] === Applications::manques($a))) {
            $this->avis->aAppliquer($etablissement, $auteur);
        }
    }

    /** @return list<array<string, mixed>> par date, la création et l'ouverture avant les extensions du même jour */
    public function lister(Etablissement $etablissement): array
    {
        return array_map(fn (Acte $a): array => [
            'id' => $a->getId(),
            'type' => $this->liens->lien($a->getTypeActe()),
            'type_extension' => $this->liens->lien($a->getTypeExtension()),
            'reference' => $a->getReference(),
            'date' => $a->getDateActe()->format('Y-m-d'),
            'objet' => $a->getObjet(),
            'piece' => $a->getPieceJointe()?->getId(),
            'applique' => $a->estApplique(),
            'applique_le' => $a->getAppliqueLe()?->format(\DATE_ATOM),
            'a_appliquer' => self::attendApplication($a),
            // Passage au polyvalent : saisi et appliqué par la DESTP, en lecture seule ici.
            'passage' => PassagesPolyvalents::estPassage($a),
            'direction_saisie' => $this->liens->lien($a->getDirectionSaisie()),
            // Ce que l'extension apporte, puis ce que son application a changé.
            'cible' => ['cycle' => $this->liens->lien($a->getCycle()), 'sous_systeme' => $this->liens->lien($a->getSousSysteme()), 'natures' => array_map(fn (NatureTechnique $n): array => $this->liens->lien($n), $a->getNatures())],
            'changements' => EtatEtablissement::changements($a, Langue::tryFrom($this->traducteur->getLocale()) ?? Langue::PAR_DEFAUT),
        ], $this->de($etablissement));
    }

    private static function attendApplication(Acte $acte): bool
    {
        return !$acte->estApplique() && EffetExtension::Aucun !== ($acte->getTypeExtension()->effet ?? EffetExtension::Aucun);
    }

    /** @return list<Acte> */
    private function de(Etablissement $etablissement): array
    {
        /** @var list<Acte> $actes */
        $actes = $this->em->createQuery('SELECT a, t, x FROM '.Acte::class.' a JOIN a.typeActe t LEFT JOIN a.typeExtension x WHERE a.etablissement = :fiche ORDER BY a.dateActe, t.rang, a.id')
            ->setParameter('fiche', $etablissement)->getResult();

        return $actes;
    }

    /**
     * @param array<string, \DateTimeImmutable|null> $dates reçoit la date lue
     *
     * @return \Closure(): ?Acte écriture à lancer une fois toute la saisie acceptée ; rend l'acte s'il change
     */
    private function lire(Controle $controle, Etablissement $etablissement, SaisieActe $recu, string $champ, string $code, ?Acte $acte, array &$dates, Utilisateur $auteur): \Closure
    {
        // RG-02 : référence et date vont ensemble.
        $reference = Controle::texte($recu->reference);
        if (null === $reference) {
            $controle->refuser("$champ.reference", 'referentiel.requis');
        }
        $date = $dates[$champ] = $controle->datePassee($recu->date, "$champ.date");
        $typeExtension = null;
        if (Acte::EXTENSION === $code) {
            $typeExtension = $controle->choisir(TypeExtension::class, $recu->typeExtension, "$champ.type_extension", $acte?->getTypeExtension(), requis: true);
            // RG-45 : ce passage a son propre parcours, avec les natures et le transfert (US-071, jalon 8).
            if (EffetExtension::PassagePolyvalent === $typeExtension?->effet) {
                $controle->refuser("$champ.type_extension", 'acte.passage_polyvalent');
            }
        }
        $cible = $this->lireCible($controle, $etablissement, $recu, $champ, $typeExtension?->effet, $acte);
        $piece = null === $recu->piece ? null : $this->em->getRepository(PieceJointe::class)->findOneBy(['id' => $recu->piece, 'etablissement' => $etablissement]);
        if (null !== $recu->piece && null === $piece) {
            $controle->refuser("$champ.piece", 'referentiel.valeur_inconnue');
        }

        return function () use ($etablissement, $recu, $code, $acte, $reference, $date, $typeExtension, $piece, $cible, $auteur): ?Acte {
            \assert(null !== $reference && null !== $date);
            $objet = Controle::texte($recu->objet);
            $avant = $acte?->contenu();
            if (null !== $acte) {
                $acte->modifier($typeExtension, $reference, $date, $objet, $piece);
                $acte->cibler(...$cible);
                if ($avant === $acte->contenu()) {
                    return null;
                }
                $acte->saisir($auteur);

                return $acte;
            }
            $type = $this->em->getRepository(TypeActe::class)->findOneBy(['code' => $code]) ?? throw new \LogicException("Type d'acte absent : $code.");
            $acte = new Acte($etablissement, $type, $typeExtension, $etablissement->getDirectionCourante(), $reference, $date, $objet, $piece);
            $acte->cibler(...$cible);
            $acte->saisir($auteur);
            $this->em->persist($acte);

            return $acte;
        };
    }

    /**
     * Facultative à la saisie, exigée pour appliquer (docs/12, 29/12/2026).
     *
     * @return array{Cycle|null, SousSysteme|null, list<NatureTechnique>}
     */
    private function lireCible(Controle $controle, Etablissement $etablissement, SaisieActe $recu, string $champ, ?EffetExtension $effet, ?Acte $acte): array
    {
        $natures = [];
        foreach (EffetExtension::Natures === $effet ? array_unique($recu->natures) : [] as $id) {
            $nature = $controle->choisir(NatureTechnique::class, $id, "$champ.natures", $acte?->getNatures());
            if (null !== $nature) {
                $natures[] = $nature;
            }
        }
        if ([] !== $natures && !$etablissement->getTypeEnseignement()->necessiteNatures) {
            $controle->refuser("$champ.natures", 'etablissement.natures_inutiles');
        }

        return [
            EffetExtension::Cycles === $effet ? $controle->choisir(Cycle::class, $recu->cycle, "$champ.cycle", $acte?->getCycle()) : null,
            EffetExtension::SousSysteme === $effet ? $controle->choisir(SousSysteme::class, $recu->sousSysteme, "$champ.sous_systeme", $acte?->getSousSysteme()) : null,
            $natures,
        ];
    }
}
