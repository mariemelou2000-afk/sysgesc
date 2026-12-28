<?php

declare(strict_types=1);

namespace App\CompteEtablissement;

use App\Commun\Calendrier;
use App\Commun\Erreur\ErreurMetier;
use App\Commun\Langue\Langue;
use App\Commun\Saisie\Controle;
use App\CompteEtablissement\Dto\SaisieCompte;
use App\CompteEtablissement\Dto\SaisieIdentification;
use App\CompteEtablissement\Entity\CodeVerification;
use App\Etablissement\Entity\Etablissement;
use App\Utilisateur\Entity\Utilisateur;
use App\Utilisateur\Repository\DemandeReinitialisationRepository;
use App\Utilisateur\Repository\UtilisateurRepository;
use App\Utilisateur\Role;
use App\Utilisateur\Securite\CourrielLien;
use App\Utilisateur\Securite\Invitation;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use SymfonyCasts\Bundle\ResetPassword\Exception\ResetPasswordExceptionInterface;
use SymfonyCasts\Bundle\ResetPassword\ResetPasswordHelperInterface;

/** Un établissement crée lui-même son compte (US-066, RG-120 à RG-124). */
final readonly class Inscription
{
    /** Le message d'échec, le même quelle que soit la cause (RG-124). */
    public const string REFUS = 'inscription.refusee';

    public function __construct(
        private EntityManagerInterface $em,
        private UtilisateurRepository $utilisateurs,
        private Identification $identification,
        private Contact $contact,
        private Codes $codes,
        private Parcours $parcours,
        private ParametresInscription $parametres,
        private Calendrier $calendrier,
        private UserPasswordHasherInterface $hacheur,
        private Invitation $invitation,
        private CourrielLien $courriel,
        private AntiRobot $antiRobot,
        private Blocage $blocage,
    ) {
    }

    /** Étape 1. */
    public function identifier(SaisieIdentification $saisie, Langue $langue): void
    {
        $this->antiRobot->exiger($saisie->siteWeb, $saisie->preuve);
        $this->parcours->fermer();
        $this->blocage->exigerLibre(Rapprochement::matricule($saisie->matricule));
        $concordance = $this->identification->comparer($saisie);
        if (!$concordance->permetLInscription() || null === $concordance->etablissement) {
            $this->blocage->noterEchec($concordance);
            throw new ErreurMetier(self::REFUS);
        }
        $this->blocage->noter($concordance->matricule, ResultatTentative::Ok);
        $this->parcours->ouvrir((int) $concordance->etablissement->getId(), $this->parametres->exigerCode ? $this->envoyerCode($concordance->etablissement, $langue) : null);
    }

    /** Étape 2 : nouvel envoi. */
    public function renvoyerCode(Langue $langue): void
    {
        $etablissement = $this->etablissement();
        if (null === $this->parcours->code()) {
            throw new ErreurMetier('erreur.conflit', statut: 409);
        }
        $this->parcours->ouvrir((int) $etablissement->getId(), $this->envoyerCode($etablissement, $langue));
    }

    /** Étape 2. */
    public function verifierCode(#[\SensitiveParameter] string $saisi): void
    {
        $etablissement = $this->etablissement();
        $code = $this->parcours->code() ?? throw new ErreurMetier('erreur.conflit', statut: 409);
        if (!$this->codes->verifier($code, $saisi)) {
            $this->blocage->noter((string) $etablissement->getMatricule(), ResultatTentative::EchecCode);
            throw new ErreurMetier('inscription.code_refuse');
        }
        $this->parcours->ouvrir((int) $etablissement->getId(), null);
    }

    /**
     * Étape 3. Le compte attend la vérification de l'adresse. Si celle-ci sert déjà à un autre compte,
     * la réponse est la même : seul le titulaire de l'adresse l'apprend, par courriel.
     */
    public function creerCompte(SaisieCompte $saisie): void
    {
        $id = (int) $this->etablissement()->getId();
        if (null !== $this->parcours->code()) {
            throw new ErreurMetier('erreur.conflit', statut: 409);
        }
        $this->codes->compterEnvoi($id);
        $compte = $this->em->wrapInTransaction(function () use ($id, $saisie): ?Utilisateur {
            // Deux inscriptions simultanées pour le même établissement : l'une après l'autre.
            $etablissement = $this->em->find(Etablissement::class, $id, LockMode::PESSIMISTIC_WRITE);
            if (null === $etablissement || !AccesCompte::estEligible($etablissement) || null !== $this->identification->compteOuvert($etablissement)) {
                $this->parcours->fermer();
                throw new ErreurMetier(self::REFUS);
            }

            return $this->preparer(
                $etablissement, $saisie->email, $saisie->langue, [(string) Controle::texte($saisie->nom), Controle::texte($saisie->prenom), Controle::texte($saisie->telephone)],
                ModeVerification::Auto, $saisie->motDePasse,
            );
        });
        if (null !== $compte) {
            $this->invitation->envoyer($compte);

            return;
        }
        try {
            $this->courriel->adresser(Utilisateur::normaliserEmail($saisie->email), $saisie->langue, 'adresse_prise', '/connexion');
        } catch (TransportExceptionInterface) {
            // Rien à dire de plus : la réponse révélerait que l'adresse est connue.
        }
    }

    /**
     * Compte inactif, créé ou repris ; null si l'adresse sert à un autre compte actif.
     *
     * @param array{string, string|null, string|null} $identite nom, prénom, téléphone
     */
    public function preparer(Etablissement $etablissement, string $email, Langue $langue, array $identite, ModeVerification $mode, #[\SensitiveParameter] ?string $motDePasse): ?Utilisateur
    {
        $compte = $this->identification->compte($etablissement);
        $titulaire = $this->utilisateurs->parEmail($email);
        if (null !== $titulaire && $titulaire !== $compte) {
            if (!$titulaire->attendActivation()) {
                return null;
            }
            // Une inscription jamais confirmée ne bloque pas l'adresse de quelqu'un d'autre.
            $this->invitation->annulerLiens($titulaire);
            $titulaire->libererAdresse();
            $this->em->flush();
        }
        if (null === $compte) {
            $compte = new Utilisateur($email, $identite[0], Role::Etablissement, $langue);
            $compte->lierEtablissement((int) $etablissement->getId());
        }
        $compte->setEmail($email);
        $compte->setLangue($langue);
        $compte->definirIdentite(...$identite);
        $compte->definirMotDePasse($this->hacheur->hashPassword($compte, $motDePasse ?? bin2hex(random_bytes(32))));
        $compte->attendreActivation($mode, $this->calendrier->maintenant(), $this->parametres->conditionsVersion);
        $this->em->persist($compte);

        return $compte;
    }

    /**
     * Étape 4 : lien reçu à l'adresse saisie. L'éligibilité est revérifiée.
     *
     * @param string|null $motDePasse choisi maintenant, après une demande manuelle ; déjà choisi à l'étape 3 sinon
     */
    public function confirmer(#[\SensitiveParameter] string $jeton, #[\SensitiveParameter] ?string $motDePasse, ResetPasswordHelperInterface $liens, DemandeReinitialisationRepository $demandes): void
    {
        try {
            $compte = $liens->validateTokenAndFetchUser($jeton);
        } catch (ResetPasswordExceptionInterface) {
            throw new ErreurMetier('mot_de_passe.lien_invalide');
        }
        if (!$compte instanceof Utilisateur || !$compte->attendActivation() || (null === $motDePasse ? ModeVerification::Auto : ModeVerification::Manuel) !== $compte->getIdentiteVerifieeMode()) {
            throw new ErreurMetier('mot_de_passe.lien_invalide');
        }
        $etablissement = $this->em->find(Etablissement::class, (int) $compte->getEtablissementId());
        if (null === $etablissement || !AccesCompte::estEligible($etablissement)) {
            throw new ErreurMetier('connexion.statut_etablissement');
        }
        $this->em->wrapInTransaction(function () use ($compte, $demandes, $motDePasse): void {
            $demandes->removeRequests($compte);
            if (null !== $motDePasse) {
                $compte->definirMotDePasse($this->hacheur->hashPassword($compte, $motDePasse));
            }
            $compte->activer($this->calendrier->maintenant());
        });
        $this->parcours->fermer();
    }

    /** @return array<string, mixed> ce que la page affiche ; rien du dossier avant l'identification */
    public function etat(): array
    {
        $code = null === $this->parcours->code() ? null : $this->em->find(CodeVerification::class, $this->parcours->code());

        return [
            'etape' => match (true) {
                null === $this->parcours->etablissement() => 'identification',
                null !== $code => 'code',
                default => 'compte',
            },
            'contact' => $code?->getDestinataireMasque(),
            'reference_requise' => $this->parametres->exigerReference,
            'code_requis' => $this->parametres->exigerCode,
            'demande_manuelle' => $this->parametres->demandeManuelle,
            'defi' => $this->antiRobot->emettre(),
        ];
    }

    private function etablissement(): Etablissement
    {
        $id = $this->parcours->etablissement();

        return (null === $id ? null : $this->em->find(Etablissement::class, $id)) ?? throw new ErreurMetier('inscription.expiree', statut: 409);
    }

    private function envoyerCode(Etablissement $etablissement, Langue $langue): int
    {
        // Seulement après une identification réussie : cela ne révèle rien à un tiers.
        $adresse = $this->contact->adresse($etablissement) ?? throw new ErreurMetier('inscription.sans_contact');

        return (int) $this->codes->envoyer($etablissement, $adresse, $langue)->getId();
    }
}
