<?php

declare(strict_types=1);

namespace App\Commun\Erreur;

use ApiPlatform\Validator\Exception\ConstraintViolationListAwareExceptionInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Serializer\Exception\UnexpectedValueException;
use Symfony\Component\Validator\ConstraintViolationListInterface;
use Symfony\Component\Validator\Exception\ValidationFailedException;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Format unique des erreurs de l'API : clé de traduction, paramètres et message déjà traduit.
 * Le message interne d'une exception n'est jamais renvoyé.
 *
 * Priorité -10 : après la journalisation (0), avant les pages d'erreur de Symfony (-128).
 */
#[AsEventListener(event: KernelEvents::EXCEPTION, priority: -10)]
final readonly class ErreurApiListener
{
    public const array CLES = [
        400 => 'erreur.requete_invalide',
        401 => 'erreur.non_authentifie',
        403 => 'erreur.acces_refuse',
        404 => 'erreur.introuvable',
        405 => 'erreur.methode_non_autorisee',
        409 => 'erreur.conflit',
        413 => 'erreur.trop_volumineux',
        415 => 'erreur.format_non_pris_en_charge',
        422 => 'erreur.donnees_invalides',
        429 => 'erreur.trop_de_requetes',
        503 => 'erreur.indisponible',
    ];

    public function __construct(private TranslatorInterface $traducteur)
    {
    }

    public function __invoke(ExceptionEvent $evenement): void
    {
        $requete = $evenement->getRequest();
        // Décodée, comme le fait le routeur : /%61pi/… est aussi une adresse de l'API.
        if (1 !== preg_match('#^/api(/|$)#', rawurldecode($requete->getPathInfo()))) {
            return;
        }

        $erreur = $evenement->getThrowable();
        $violations = $this->violations($erreur);
        $statut = match (true) {
            $erreur instanceof HttpExceptionInterface => $erreur->getStatusCode(),
            null !== $violations => 422,
            // Contenu reçu impossible à lire. En lecture, ce serait notre réponse qui est fautive : 500.
            $erreur instanceof UnexpectedValueException && !$requete->isMethodSafe() => 400,
            default => 500,
        };

        $cle = $erreur instanceof ErreurMetier ? $erreur->cle : $this->cle($statut);
        $parametres = $erreur instanceof ErreurMetier ? $erreur->parametres : [];
        $remplacements = [];
        foreach ($parametres as $nom => $valeur) {
            $remplacements["%$nom%"] = (string) $valeur;
        }

        $corps = [
            'statut' => $statut,
            'cle' => $cle,
            'parametres' => (object) $parametres,
            'message' => $this->traducteur->trans($cle, $remplacements, locale: $requete->getLocale()),
        ];
        if (null !== $violations) {
            $corps['violations'] = $this->decrire($violations);
        }

        $evenement->setResponse(new JsonResponse(
            $corps,
            $statut,
            [
                ...($erreur instanceof HttpExceptionInterface ? $erreur->getHeaders() : []),
                'Content-Type' => 'application/problem+json',
                'Cache-Control' => 'no-store',
            ],
        ));
    }

    private function cle(int $statut): string
    {
        return self::CLES[$statut] ?? ($statut >= 500 ? 'erreur.interne' : 'erreur.requete_invalide');
    }

    private function violations(\Throwable $erreur): ?ConstraintViolationListInterface
    {
        for ($cause = $erreur; null !== $cause; $cause = $cause->getPrevious()) {
            if ($cause instanceof ValidationFailedException) {
                return $cause->getViolations();
            }
            if ($cause instanceof ConstraintViolationListAwareExceptionInterface) {
                return $cause->getConstraintViolationList();
            }
        }

        return null;
    }

    /** @return list<array{champ: string, cle: string, message: string}> */
    private function decrire(ConstraintViolationListInterface $violations): array
    {
        $descriptions = [];
        foreach ($violations as $violation) {
            $modele = $violation->getMessageTemplate();
            $descriptions[] = [
                // Même écriture que le JSON reçu : motDePasse devient mot_de_passe.
                'champ' => strtolower((string) preg_replace('/(?<=[a-z0-9])[A-Z]/', '_$0', $violation->getPropertyPath())),
                // Les contraintes de Symfony ont une phrase anglaise pour modèle, pas une clé.
                'cle' => 1 === preg_match('/^[a-z0-9_]+(\.[a-z0-9_]+)+$/', $modele) ? $modele : 'erreur.valeur_invalide',
                // Déjà traduit par le validateur dans la langue de la requête.
                'message' => (string) $violation->getMessage(),
            ];
        }

        return $descriptions;
    }
}
