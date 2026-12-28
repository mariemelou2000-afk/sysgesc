<?php

declare(strict_types=1);

namespace App\Utilisateur\Controller;

use App\Commun\Calendrier;
use App\Commun\Erreur\ErreurMetier;
use App\Commun\Http\Debit;
use App\Commun\TachesApresReponse;
use App\CompteEtablissement\AccesCompte;
use App\Utilisateur\Dto\DemandeLien;
use App\Utilisateur\Dto\NouveauMotDePasse;
use App\Utilisateur\Entity\Utilisateur;
use App\Utilisateur\Securite\EnvoiLienReinitialisation;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use SymfonyCasts\Bundle\ResetPassword\Exception\ResetPasswordExceptionInterface;
use SymfonyCasts\Bundle\ResetPassword\ResetPasswordHelperInterface;

final readonly class MotDePasseController
{
    public function __construct(private RateLimiterFactoryInterface $reinitialisationIpLimiter)
    {
    }

    /** Répond toujours de la même façon, que le compte existe ou non. */
    #[Route('/api/mot-de-passe/demande', name: 'api_mot_de_passe_demande', methods: ['POST'])]
    public function demander(
        Request $requete,
        #[MapRequestPayload] DemandeLien $demande,
        EnvoiLienReinitialisation $envoi,
        TachesApresReponse $taches,
    ): JsonResponse {
        Debit::limiter($this->reinitialisationIpLimiter, $requete);
        $taches->ajouter(static fn () => $envoi->envoyer($demande->email));

        // Longueur explicite : le navigateur n'attend pas la fin de l'envoi du courriel.
        return new JsonResponse(['statut' => 'ok'], Response::HTTP_ACCEPTED, ['Content-Length' => '15']);
    }

    #[Route('/api/mot-de-passe/reinitialisation', name: 'api_mot_de_passe_reinitialisation', methods: ['POST'])]
    public function reinitialiser(
        Request $requete,
        #[MapRequestPayload] NouveauMotDePasse $nouveau,
        ResetPasswordHelperInterface $liens,
        UserPasswordHasherInterface $hacheur,
        EntityManagerInterface $em,
        AccesCompte $acces,
        Calendrier $calendrier,
    ): JsonResponse {
        Debit::limiter($this->reinitialisationIpLimiter, $requete);

        try {
            $utilisateur = $liens->validateTokenAndFetchUser($nouveau->jeton);
        } catch (ResetPasswordExceptionInterface) {
            throw new ErreurMetier('mot_de_passe.lien_invalide');
        }
        if (!$utilisateur instanceof Utilisateur || !$acces->estOuvert($utilisateur)) {
            throw new ErreurMetier('mot_de_passe.lien_invalide');
        }

        $em->wrapInTransaction(static function () use ($liens, $nouveau, $utilisateur, $hacheur, $calendrier): void {
            // Supprime toutes les demandes de l'utilisateur : le lien ne sert qu'une fois.
            $liens->removeResetRequest($nouveau->jeton);
            $utilisateur->definirMotDePasse($hacheur->hashPassword($utilisateur, $nouveau->motDePasse));
            // Le lien n'a été envoyé qu'à cette adresse.
            $utilisateur->verifierEmail($calendrier->maintenant());
        });

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }
}
