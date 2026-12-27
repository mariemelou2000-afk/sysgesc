<?php

declare(strict_types=1);

namespace App\Commun\Saisie;

use App\Commun\Calendrier;
use App\Referentiel\Entity\Referentiel;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\Exception\ValidationFailedException;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Relève tous les refus d'une saisie, champ par champ, pour les afficher ensemble.
 * Appeler terminer() avant de modifier quoi que ce soit.
 */
final class Controle
{
    private readonly ConstraintViolationList $refus;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly TranslatorInterface $traducteur,
        private readonly Calendrier $calendrier,
    ) {
        $this->refus = new ConstraintViolationList();
    }

    /** @param array<string, string> $parametres noms écrits comme dans le texte, « {{ nom }} » */
    public function refuser(string $champ, string $cle, array $parametres = []): void
    {
        $this->refus->add(new ConstraintViolation($this->traducteur->trans($cle, $parametres, 'validators'), $cle, [], null, $champ, null));
    }

    /**
     * Élément de liste actif, ou désactivé mais déjà choisi. Une saisie vide n'est refusée que si $requis.
     *
     * @template T of Referentiel
     *
     * @param class-string<T>                    $classe
     * @param Referentiel|list<Referentiel>|null $actuels
     *
     * @return T|null
     */
    public function choisir(string $classe, ?int $id, string $champ, Referentiel|array|null $actuels = null, bool $requis = false): ?Referentiel
    {
        if (null === $id) {
            if ($requis) {
                $this->refuser($champ, 'referentiel.requis');
            }

            return null;
        }
        $element = $this->em->find($classe, $id);
        if (null === $element || !($element->estActif() || \in_array($element, \is_array($actuels) ? $actuels : [$actuels], true))) {
            $this->refuser($champ, 'referentiel.valeur_inconnue');

            return null;
        }

        return $element;
    }

    /** Date AAAA-MM-JJ, jamais future (RG-06, RG-22). */
    public function datePassee(?string $valeur, string $champ, bool $requis = true): ?\DateTimeImmutable
    {
        $date = $this->date($valeur, $champ, $requis);
        if (null !== $date && $date > $this->calendrier->aujourdhui()) {
            $this->refuser($champ, 'date.future');

            return null;
        }

        return $date;
    }

    public function date(?string $valeur, string $champ, bool $requis = true): ?\DateTimeImmutable
    {
        if (null === $valeur || '' === $valeur) {
            if ($requis) {
                $this->refuser($champ, 'referentiel.requis');
            }

            return null;
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $valeur, new \DateTimeZone('UTC'));
        // « 31/02 » deviendrait le 3 mars ; avant 1800, c'est une faute de frappe.
        if (false === $date || $date->format('Y-m-d') !== $valeur || $valeur < '1800') {
            $this->refuser($champ, 'date.invalide');

            return null;
        }

        return $date;
    }

    public function terminer(mixed $saisie): void
    {
        if ($this->refus->count() > 0) {
            throw new ValidationFailedException($saisie, $this->refus);
        }
    }

    /** Espaces superflus retirés ; un texte vide devient null. */
    public static function texte(?string $texte): ?string
    {
        $texte = trim((string) preg_replace('/[^\S\n]+/u', ' ', (string) $texte));

        return '' === $texte ? null : $texte;
    }
}
