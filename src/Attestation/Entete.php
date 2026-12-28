<?php

declare(strict_types=1);

namespace App\Attestation;

use App\Commun\Langue\Langue;
use App\Commun\Langue\Libelleur;
use App\Etablissement\Entity\Etablissement;
use App\Referentiel\Entity\UniteOrganisationnelle;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Translation\TranslatorInterface;

/** En-tête et numéro proposé, d'après les unités de la direction (docs/09 §2 et §3). */
final readonly class Entete
{
    /** Laissé à compléter à la main ou à l'écran. */
    private const string BLANC = '____';

    public function __construct(
        private EntityManagerInterface $em,
        private Libelleur $libelleur,
        private TranslatorInterface $traducteur,
        #[Autowire(param: 'app.attestation.prefixe_numero')]
        private string $prefixe,
    ) {
    }

    /** @return list<UniteOrganisationnelle> unités de la direction, sans celles de l'autre secteur */
    public function unites(Etablissement $e): array
    {
        $unites = $this->em->getRepository(UniteOrganisationnelle::class)->findBy(['direction' => $e->getDirectionCourante(), 'actif' => true], ['rang' => 'ASC', 'id' => 'ASC']);

        return array_values(array_filter($unites, static function (UniteOrganisationnelle $unite) use ($e): bool {
            foreach (self::chaine($unite) as $niveau) {
                if (null !== $niveau->secteur && $niveau->secteur !== $e->getSecteur()) {
                    return false;
                }
            }

            return true;
        }));
    }

    /** @return array<string, string> balises ENTETE_* ; vides quand l'unité manque */
    public function balises(Etablissement $e, ?UniteOrganisationnelle $unite): array
    {
        $balises = [];
        foreach (['DIRECTION' => $e->getDirectionCourante(), 'SOUS_DIRECTION' => self::sousDirection($unite), 'SERVICE' => self::service($unite)] as $nom => $element) {
            $balises["ENTETE_{$nom}_FR"] = null === $element ? '' : mb_strtoupper($element->getLibelleFr());
            $balises["ENTETE_{$nom}_EN"] = null === $element ? '' : mb_strtoupper($this->libelleur->libelle($element, Langue::Anglais));
        }

        return $balises;
    }

    /** N°____/{préfixe}/{DIRECTION}/{SOUS_DIRECTION}/{SERVICE} */
    public function numero(Etablissement $e, ?UniteOrganisationnelle $unite): string
    {
        $blocs = ['N°'.self::BLANC, trim($this->prefixe, '/ '), $e->getDirectionCourante()->getCode(), self::sousDirection($unite)?->sigle, self::service($unite)?->sigle];

        return implode('/', array_filter($blocs, static fn (?string $bloc): bool => null !== $bloc && '' !== $bloc));
    }

    /** @return list<string> ce qui restera vide, ou en français, dans l'en-tête : à compléter dans les listes */
    public function alertes(Etablissement $e, ?UniteOrganisationnelle $unite): array
    {
        $alertes = [];
        foreach (['direction' => $e->getDirectionCourante(), 'sous_direction' => self::sousDirection($unite), 'service' => self::service($unite)] as $nom => $element) {
            if (null === $element) {
                $alertes[] = $this->traducteur->trans("attestation.entete.sans_$nom");
            } elseif ($this->libelleur->traductionManquante($element)) {
                $alertes[] = $this->traducteur->trans('attestation.entete.sans_anglais', ['%unite%' => $element->getLibelleFr()]);
            }
        }

        return $alertes;
    }

    private static function sousDirection(?UniteOrganisationnelle $unite): ?UniteOrganisationnelle
    {
        return null === $unite ? null : self::chaine($unite)[0];
    }

    private static function service(?UniteOrganisationnelle $unite): ?UniteOrganisationnelle
    {
        return null === $unite?->parent ? null : $unite;
    }

    /** @return non-empty-list<UniteOrganisationnelle> de la sous-direction à l'unité */
    private static function chaine(UniteOrganisationnelle $unite): array
    {
        $chaine = [$unite];
        while (null !== $chaine[0]->parent) {
            array_unshift($chaine, $chaine[0]->parent);
        }

        return $chaine;
    }
}
