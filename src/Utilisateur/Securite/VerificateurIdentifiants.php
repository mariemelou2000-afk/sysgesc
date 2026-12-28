<?php

declare(strict_types=1);

namespace App\Utilisateur\Securite;

use App\CompteEtablissement\AccesCompte;
use App\Utilisateur\Entity\Utilisateur;
use App\Utilisateur\Repository\UtilisateurRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;

final readonly class VerificateurIdentifiants
{
    /** @param non-empty-list<int> $durees */
    public function __construct(
        private EntityManagerInterface $em,
        private UtilisateurRepository $utilisateurs,
        private PasswordHasherFactoryInterface $hacheurs,
        private ClockInterface $horloge,
        private JournalConnexions $journal,
        private AccesCompte $acces,
        #[Autowire(param: 'app.connexion.echecs_avant_verrouillage')]
        private int $seuil,
        #[Autowire(param: 'app.connexion.durees_verrouillage')]
        private array $durees,
    ) {
    }

    /**
     * Adresse inconnue, mot de passe faux, compte verrouillé, suspendu ou désactivé : même message (MotifRefus::cle)
     * et durée de traitement comparable.
     */
    public function verifier(string $email, #[\SensitiveParameter] string $motDePasse): Utilisateur|MotifRefus
    {
        $hacheur = $this->hacheurs->getPasswordHasher(Utilisateur::class);

        return $this->em->wrapInTransaction(function () use ($email, $motDePasse, $hacheur): Utilisateur|MotifRefus {
            $utilisateur = $this->utilisateurs->parEmailPourMiseAJour($email);
            if (null === $utilisateur) {
                $hacheur->hash($motDePasse);
                $this->journal->refus(MotifRefus::CompteInconnu, null);

                return MotifRefus::CompteInconnu;
            }

            $valide = $hacheur->verify($utilisateur->getPassword(), $motDePasse);
            $maintenant = \DateTimeImmutable::createFromInterface($this->horloge->now());
            $motif = match (true) {
                !$utilisateur->estActif() => MotifRefus::CompteDesactive,
                $utilisateur->estSuspendu() => MotifRefus::CompteSuspendu,
                $utilisateur->estVerrouille($maintenant) => MotifRefus::CompteVerrouille,
                !$valide => MotifRefus::MotDePasseFaux,
                // Au-delà, seul un mot de passe juste donne ces réponses.
                !$this->acces->statutPermet($utilisateur) => MotifRefus::StatutEtablissement,
                $utilisateur->doitChangerMotDePasse() && $utilisateur->getMotDePasseProvisoireExpireLe() <= $maintenant => MotifRefus::ProvisoireExpire,
                default => null,
            };
            if (null !== $motif) {
                $this->journal->refus($motif, $utilisateur);
                if (MotifRefus::MotDePasseFaux === $motif) {
                    $utilisateur->enregistrerEchec($maintenant, $this->seuil, $this->durees);
                }

                return $motif;
            }

            $utilisateur->enregistrerConnexion($maintenant);
            $this->journal->connexion($utilisateur);

            return $utilisateur;
        });
    }
}
