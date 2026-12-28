<?php

declare(strict_types=1);

namespace App\CompteEtablissement;

use App\Commun\Calendrier;
use App\Commun\Erreur\ErreurMetier;
use App\Commun\Langue\Langue;
use App\CompteEtablissement\Entity\CodeVerification;
use App\Etablissement\Entity\Etablissement;
use App\Utilisateur\Securite\CourrielLien;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/** Code à 6 chiffres envoyé au contact du dossier (docs/14 §3, étape 2). */
final readonly class Codes
{
    public function __construct(
        private EntityManagerInterface $em,
        private CourrielLien $courriel,
        private Calendrier $calendrier,
        private ParametresInscription $parametres,
        private RateLimiterFactoryInterface $inscriptionEnvoiLimiter,
        #[Autowire(param: 'kernel.secret')]
        #[\SensitiveParameter]
        private string $secret,
    ) {
    }

    /** Un nouveau code n'annule pas le précédent, mais seul celui que la session attend sera accepté. */
    public function envoyer(Etablissement $etablissement, string $adresse, Langue $langue): CodeVerification
    {
        $this->compterEnvoi((int) $etablissement->getId());
        $maintenant = $this->calendrier->maintenant();
        $chiffres = str_pad((string) random_int(0, 999_999), 6, '0', \STR_PAD_LEFT);
        $code = new CodeVerification($etablissement, Contact::masquer($adresse), $this->empreinte($chiffres), $maintenant->modify('+'.$this->parametres->codeValidite.' minutes'), $maintenant);
        try {
            $this->courriel->adresser($adresse, $langue, 'code', null, $this->parametres->codeValidite, $chiffres);
        } catch (TransportExceptionInterface) {
            throw new ErreurMetier('inscription.courriel_echoue', statut: 503);
        }
        $this->em->persist($code);
        $this->em->flush();

        return $code;
    }

    /** Limite les courriels qu'une inscription peut provoquer, codes et liens ensemble. */
    public function compterEnvoi(int $etablissement): void
    {
        if (!$this->inscriptionEnvoiLimiter->create((string) $etablissement)->consume()->isAccepted()) {
            throw new ErreurMetier('inscription.trop_d_envois', statut: 429);
        }
    }

    /** Vrai une seule fois. La ligne est verrouillée : des essais simultanés comptent tous. */
    public function verifier(int $id, #[\SensitiveParameter] string $saisi): bool
    {
        return $this->em->wrapInTransaction(function () use ($id, $saisi): bool {
            $code = $this->em->find(CodeVerification::class, $id, LockMode::PESSIMISTIC_WRITE);

            return true === $code?->essayer($this->empreinte((string) preg_replace('/\D/', '', $saisi)), $this->parametres->codeEssais, $this->calendrier->maintenant());
        });
    }

    /** Avec le secret de l'application : un million de codes se retrouveraient aussitôt depuis une simple empreinte. */
    private function empreinte(#[\SensitiveParameter] string $chiffres): string
    {
        return hash_hmac('sha256', $chiffres, $this->secret);
    }
}
