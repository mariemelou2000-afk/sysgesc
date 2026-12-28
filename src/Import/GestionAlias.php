<?php

declare(strict_types=1);

namespace App\Import;

use App\Commun\Erreur\ErreurMetier;
use App\Commun\Langue\Libelleur;
use App\Commun\Normalisation;
use App\Commun\Saisie\Controle;
use App\Commun\Saisie\Controles;
use App\Import\Dto\SaisieAlias;
use App\Import\Entity\AliasImport;
use App\Import\Rapprochement\Listes;
use App\Referentiel\Entity\Referentiel;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Graphies reconnues à l'import, tenues par le super-administrateur (US-052). */
final readonly class GestionAlias
{
    public function __construct(
        private EntityManagerInterface $em,
        private Controles $controles,
        private Listes $listes,
        private Libelleur $libelleur,
        private TranslatorInterface $traducteur,
    ) {
    }

    /** @return array<string, mixed> */
    public function lister(): array
    {
        $parListe = [];
        foreach ($this->em->getRepository(AliasImport::class)->findBy([], ['aliasNormalise' => 'ASC']) as $alias) {
            $parListe[$alias->getListe()][] = $alias;
        }
        $lignes = [];
        foreach (Listes::CLASSES as $liste => $classe) {
            $cibles = [];
            foreach ($this->em->getRepository($classe)->findBy(['code' => array_map(static fn (AliasImport $a): string => $a->getCibleCode(), $parListe[$liste] ?? [])]) as $element) {
                $cibles[$element->getCode()] = $this->libelleur->libelle($element);
            }
            foreach ($parListe[$liste] ?? [] as $a) {
                $lignes[] = [
                    'id' => $a->getId(), 'liste' => $liste, 'alias' => $a->getAliasNormalise(),
                    'cible' => $cibles[$a->getCibleCode()] ?? $a->getCibleCode(), 'note' => $a->getNote(),
                ];
            }
        }

        return [
            'listes' => array_map(fn (string $l): array => ['nom' => $l, 'libelle' => $this->traducteur->trans("referentiel.liste.$l")], array_keys(Listes::CLASSES)),
            'alias' => $lignes,
        ];
    }

    public function ajouter(SaisieAlias $saisie): void
    {
        $controle = $this->controles->ouvrir();
        $cible = $controle->choisir(Listes::CLASSES[$saisie->liste], $saisie->cible, 'cible', requis: true);
        $cle = Normalisation::cle($saisie->alias);
        if ('' === $cle || str_contains($cle, Normalisation::JOKER)) {
            $controle->refuser('alias', 'alias.illisible');
        } elseif (null !== $this->listes->index()->trouver($saisie->liste, $saisie->alias)->element) {
            $controle->refuser('alias', 'alias.deja_reconnu');
        }
        $controle->terminer($saisie);
        \assert($cible instanceof Referentiel);

        $this->em->persist(new AliasImport($saisie->liste, $cle, $cible->getCode(), Controle::texte($saisie->note)));
        try {
            $this->em->flush();
        } catch (UniqueConstraintViolationException) {
            throw new ErreurMetier('erreur.conflit', statut: 409);
        }
    }

    public function supprimer(int $id): void
    {
        $this->em->remove($this->em->find(AliasImport::class, $id) ?? throw new NotFoundHttpException());
        $this->em->flush();
    }
}
