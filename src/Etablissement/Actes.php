<?php

declare(strict_types=1);

namespace App\Etablissement;

use App\Commun\Calendrier;
use App\Commun\Erreur\ErreurMetier;
use App\Commun\Saisie\Controle;
use App\Commun\Saisie\Controles;
use App\Etablissement\Dto\SaisieActe;
use App\Etablissement\Dto\SaisieActes;
use App\Etablissement\Entity\Acte;
use App\Etablissement\Entity\Etablissement;
use App\Etablissement\Entity\PieceJointe;
use App\Referentiel\EffetExtension;
use App\Referentiel\Entity\TypeActe;
use App\Referentiel\Entity\TypeExtension;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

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
    ) {
    }

    public function enregistrer(Etablissement $etablissement, SaisieActes $saisie, Utilisateur $auteur): void
    {
        $actes = $this->de($etablissement);
        $controle = $this->controles->ouvrir();
        /** @var list<\Closure(): void> $ecritures */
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
            $ecritures[] = $this->lire($controle, $etablissement, $recu, $champ, $code, $acte, $dates);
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
                if (null === $acte || $acte->estApplique()) {
                    $controle->refuser($champ, null === $acte ? 'referentiel.valeur_inconnue' : 'acte.applique');
                    continue;
                }
            }
            $ecritures[] = $this->lire($controle, $etablissement, $recu, $champ, Acte::EXTENSION, $acte, $dates);
        }
        $controle->terminer($saisie);

        foreach ($ecritures as $ecrire) {
            $ecrire();
        }
        $etablissement->marquerModifie($auteur, $this->calendrier->maintenant());
        try {
            $this->em->flush();
        } catch (UniqueConstraintViolationException $erreur) {
            // Le même acte vient d'être enregistré par quelqu'un d'autre.
            throw new ErreurMetier('erreur.conflit', statut: 409);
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
            'a_appliquer' => !$a->estApplique() && EffetExtension::Aucun !== ($a->getTypeExtension()->effet ?? EffetExtension::Aucun),
        ], $this->de($etablissement));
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
     * @return \Closure(): void écriture à lancer une fois toute la saisie acceptée
     */
    private function lire(Controle $controle, Etablissement $etablissement, SaisieActe $recu, string $champ, string $code, ?Acte $acte, array &$dates): \Closure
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
        $piece = null === $recu->piece ? null : $this->em->getRepository(PieceJointe::class)->findOneBy(['id' => $recu->piece, 'etablissement' => $etablissement]);
        if (null !== $recu->piece && null === $piece) {
            $controle->refuser("$champ.piece", 'referentiel.valeur_inconnue');
        }

        return function () use ($etablissement, $recu, $code, $acte, $reference, $date, $typeExtension, $piece): void {
            \assert(null !== $reference && null !== $date);
            $objet = Controle::texte($recu->objet);
            if (null !== $acte) {
                $acte->modifier($typeExtension, $reference, $date, $objet, $piece);

                return;
            }
            $type = $this->em->getRepository(TypeActe::class)->findOneBy(['code' => $code]) ?? throw new \LogicException("Type d'acte absent : $code.");
            $this->em->persist(new Acte($etablissement, $type, $typeExtension, $etablissement->getDirectionCourante(), $reference, $date, $objet, $piece));
        };
    }
}
