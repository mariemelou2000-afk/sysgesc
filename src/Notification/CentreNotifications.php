<?php

declare(strict_types=1);

namespace App\Notification;

use App\Notification\Entity\Notification;
use App\Utilisateur\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Notifications affichées à un utilisateur, dans sa langue. */
final readonly class CentreNotifications
{
    public function __construct(
        private EntityManagerInterface $em,
        private TranslatorInterface $traducteur,
        private ClockInterface $horloge,
        #[Autowire(param: 'app.notifications.par_page')]
        private int $parPage,
    ) {
    }

    /** @return array{notifications: list<array<string, mixed>>, non_lues: int, page: int, pages: int} */
    public function page(Utilisateur $compte, int $page): array
    {
        $depot = $this->em->getRepository(Notification::class);
        $siennes = ['destinataire' => $compte, 'affichee' => true];
        $pages = max(1, (int) ceil($depot->count($siennes) / $this->parPage));
        $page = max(1, min($pages, $page));

        return [
            'notifications' => array_map(fn (Notification $n): array => [
                'id' => $n->getId(),
                'type' => $n->getType(),
                'message' => $this->traducteur->trans($n->getCleMessage(), $n->getRemplacements(), locale: $compte->getLangue()->value),
                'lien' => $n->getLien(),
                'lue' => null !== $n->getLuLe(),
                'cree_le' => $n->getCreeLe()->format(\DATE_ATOM),
            ], $depot->findBy($siennes, ['id' => 'DESC'], $this->parPage, ($page - 1) * $this->parPage)),
            'non_lues' => $this->nonLues($compte),
            'page' => $page,
            'pages' => $pages,
        ];
    }

    public function nonLues(Utilisateur $compte): int
    {
        return $this->em->getRepository(Notification::class)->count(['destinataire' => $compte, 'affichee' => true, 'luLe' => null]);
    }

    public function lire(Utilisateur $compte, int $id): void
    {
        $notification = $this->em->getRepository(Notification::class)->findOneBy(['id' => $id, 'destinataire' => $compte, 'affichee' => true]);
        if (null === $notification) {
            throw new NotFoundHttpException();
        }
        $notification->lire($this->horloge->now());
        $this->em->flush();
    }

    public function toutLire(Utilisateur $compte): void
    {
        $this->em->createQuery('UPDATE '.Notification::class.' n SET n.luLe = :maintenant WHERE n.destinataire = :compte AND n.luLe IS NULL')
            ->execute(['maintenant' => $this->horloge->now(), 'compte' => $compte]);
    }
}
