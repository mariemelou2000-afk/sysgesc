<?php

declare(strict_types=1);

namespace App\Notification;

use App\Commun\Erreur\ErreurMetier;
use App\Notification\Entity\PreferenceNotification;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Canaux choisis par chaque utilisateur, type par type. */
final readonly class Preferences
{
    public function __construct(
        private EntityManagerInterface $em,
        private Catalogue $catalogue,
        private TranslatorInterface $traducteur,
    ) {
    }

    /** @return list<array{type: string, libelle: string, application: bool, courriel: bool}> */
    public function presenter(Utilisateur $compte): array
    {
        $refus = [];
        foreach ($this->em->getRepository(PreferenceNotification::class)->findBy(['utilisateur' => $compte, 'actif' => false]) as $preference) {
            $refus[$preference->getType()][$preference->getCanal()->value] = true;
        }

        return array_map(fn (TypeNotification $type): array => [
            'type' => $type->code,
            'libelle' => $this->traducteur->trans($type->libelle(), locale: $compte->getLangue()->value),
            'application' => !isset($refus[$type->code][Canal::Application->value]),
            'courriel' => !isset($refus[$type->code][Canal::Courriel->value]),
        ], $this->catalogue->pour($compte));
    }

    public function regler(Utilisateur $compte, string $type, Canal $canal, bool $actif): void
    {
        if (!array_any($this->catalogue->pour($compte), static fn (TypeNotification $t) => $t->code === $type)) {
            throw new NotFoundHttpException();
        }
        $preference = $this->em->getRepository(PreferenceNotification::class)->findOneBy(['utilisateur' => $compte, 'type' => $type, 'canal' => $canal]);
        if (null === $preference) {
            $this->em->persist(new PreferenceNotification($compte, $type, $canal, $actif));
        } else {
            $preference->setActif($actif);
        }
        try {
            $this->em->flush();
        } catch (UniqueConstraintViolationException) {
            throw new ErreurMetier('erreur.conflit', statut: 409);
        }
    }

    /**
     * @param list<Utilisateur> $comptes
     *
     * @return array<int, array<string, true>> canaux refusés, par compte
     */
    public function refus(string $type, array $comptes): array
    {
        $refus = [];
        foreach ($this->em->getRepository(PreferenceNotification::class)->findBy(['type' => $type, 'utilisateur' => $comptes, 'actif' => false]) as $preference) {
            $refus[(int) $preference->getUtilisateur()->getId()][$preference->getCanal()->value] = true;
        }

        return $refus;
    }
}
