<?php

declare(strict_types=1);

namespace App\CompteEtablissement;

use App\Commun\Erreur\ErreurMetier;
use App\Commun\Saisie\Controle;
use App\CompteEtablissement\Message\InviterEtablissement;
use App\Etablissement\Entity\Etablissement;
use App\Utilisateur\Entity\Utilisateur;
use App\Utilisateur\Securite\Invitation;
use App\Utilisateur\Securite\MotDePasseProvisoire;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\MessageBusInterface;

/** Ce que les agents font d'un compte établissement (US-069, docs/14 §7). Le droit est vérifié par l'appelant. */
final readonly class GestionCompte
{
    public function __construct(
        private EntityManagerInterface $em,
        private Identification $identification,
        private Invitation $invitation,
        private MotDePasseProvisoire $provisoire,
        private MessageBusInterface $bus,
    ) {
    }

    /** @return array<string, mixed> */
    public function presenter(Etablissement $etablissement): array
    {
        $compte = $this->identification->compte($etablissement);
        // Réinitialisé : la ligne reste pour l'historique, mais il n'y a plus de compte.
        if (true === $compte?->attendActivation() && null === $compte->getIdentiteVerifieeMode()) {
            $compte = null;
        }

        return [
            'etablissement' => ['id' => $etablissement->getId(), 'nom' => $etablissement->getNom()],
            'eligible' => AccesCompte::estEligible($etablissement),
            'compte' => null === $compte ? null : [
                'etat' => match (true) {
                    $compte->estSuspendu() => 'SUSPENDU',
                    $compte->estActif() => 'ACTIF',
                    default => 'EN_ATTENTE',
                },
                'provisoire_possible' => self::provisoirePossible($compte),
                'motif_suspension' => $compte->getMotifSuspension(),
                'nom' => $compte->getNom(),
                'prenom' => $compte->getPrenom(),
                'email' => $compte->getEmail(),
                'email_verifie' => null !== $compte->getEmailVerifieLe(),
                'telephone' => $compte->getTelephone(),
                'identite_mode' => $compte->getIdentiteVerifieeMode()?->value,
                'identite_le' => $compte->getIdentiteVerifieeLe()?->format(\DATE_ATOM),
                'cree_le' => $compte->getCreeLe()->format(\DATE_ATOM),
                'derniere_connexion_le' => $compte->getDerniereConnexionLe()?->format(\DATE_ATOM),
                'provisoire_expire_le' => $compte->getMotDePasseProvisoireExpireLe()?->format(\DATE_ATOM),
            ],
        ];
    }

    public function suspendre(Etablissement $etablissement, string $motif): void
    {
        $compte = $this->exiger($etablissement, static fn (Utilisateur $c): bool => $c->peutSeConnecter());
        $compte->suspendre((string) Controle::texte($motif));
        $this->em->flush();
    }

    public function leverSuspension(Etablissement $etablissement): void
    {
        $this->exiger($etablissement, static fn (Utilisateur $c): bool => $c->estSuspendu())->leverSuspension();
        $this->em->flush();
    }

    /** L'établissement devra s'inscrire de nouveau, par exemple après un changement de chef. La ligne reste, sans identifiants. */
    public function reinitialiser(Etablissement $etablissement): void
    {
        $compte = $this->exiger($etablissement, static fn (Utilisateur $c): bool => !$c->attendActivation() || null !== $c->getIdentiteVerifieeMode());
        $this->em->wrapInTransaction(function () use ($compte, $etablissement): void {
            $this->invitation->bloquerMotDePasse($compte);
            $this->invitation->annulerLiens($compte);
            $compte->oublierIdentite();
            $this->bus->dispatch(new InviterEtablissement((int) $etablissement->getId()));
        });
    }

    /** US-026 : le mot de passe rendu ne se relit nulle part. */
    public function donnerProvisoire(Etablissement $etablissement): string
    {
        $compte = $this->exiger($etablissement, self::provisoirePossible(...));

        return $this->em->wrapInTransaction(function () use ($compte): string {
            $compte->activerSansCourriel();

            return $this->provisoire->donner($compte);
        });
    }

    /** Ou après une demande approuvée, si le lien d'activation n'arrive pas ; jamais pour une inscription en ligne, que seul le lien confirme. */
    private static function provisoirePossible(Utilisateur $compte): bool
    {
        return $compte->peutSeConnecter() || ($compte->attendActivation() && ModeVerification::Manuel === $compte->getIdentiteVerifieeMode());
    }

    /** @param \Closure(Utilisateur): bool $condition état attendu ; sinon, l'écran de l'agent n'est plus à jour */
    private function exiger(Etablissement $etablissement, \Closure $condition): Utilisateur
    {
        $compte = $this->identification->compte($etablissement);

        return null !== $compte && $condition($compte) ? $compte : throw new ErreurMetier('utilisateur.etat_incompatible', statut: 409);
    }
}
