<?php

declare(strict_types=1);

namespace App\CompteEtablissement;

use App\Commun\Calendrier;
use Symfony\Component\HttpFoundation\RequestStack;

/** Avancement de l'inscription, gardé par le serveur dans la session : le navigateur ne peut pas sauter une étape. */
final readonly class Parcours
{
    private const string CLE = 'inscription';
    /** Au-delà d'une heure, l'identification est à refaire. */
    private const int DUREE = 3600;

    public function __construct(private RequestStack $requetes, private Calendrier $calendrier)
    {
    }

    /** @param int|null $code code à saisir ; vide quand il n'y en a pas à vérifier */
    public function ouvrir(int $etablissement, ?int $code): void
    {
        $this->requetes->getSession()->set(self::CLE, ['etablissement' => $etablissement, 'code' => $code, 'debut' => $this->calendrier->maintenant()->getTimestamp()]);
    }

    public function fermer(): void
    {
        $this->requetes->getSession()->remove(self::CLE);
    }

    public function etablissement(): ?int
    {
        return $this->lire()['etablissement'] ?? null;
    }

    /** Code en attente de saisie ; vide une fois vérifié. */
    public function code(): ?int
    {
        return $this->lire()['code'] ?? null;
    }

    /** @return array{etablissement: int, code: int|null, debut: int}|null */
    private function lire(): ?array
    {
        $etat = $this->requetes->getSession()->get(self::CLE);
        if (!\is_array($etat) || !\is_int($etat['etablissement'] ?? null) || !\is_int($etat['debut'] ?? null)
            || $this->calendrier->maintenant()->getTimestamp() - $etat['debut'] > self::DUREE) {
            return null;
        }

        return ['etablissement' => $etat['etablissement'], 'code' => \is_int($etat['code'] ?? null) ? $etat['code'] : null, 'debut' => $etat['debut']];
    }
}
