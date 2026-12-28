<?php

declare(strict_types=1);

namespace App\Utilisateur\Command;

use App\Utilisateur\Repository\UtilisateurRepository;
use App\Utilisateur\Securite\MotDePasseProvisoire;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Seul moyen de dépanner un super-administrateur dont le courriel n'arrive pas (US-026). */
#[AsCommand('app:utilisateur:mot-de-passe-provisoire', 'Donne un mot de passe provisoire à un compte.')]
final class DonnerMotDePasseCommand extends Command
{
    public function __construct(
        private readonly UtilisateurRepository $utilisateurs,
        private readonly MotDePasseProvisoire $provisoire,
        private readonly TranslatorInterface $traducteur,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('email', InputArgument::REQUIRED, 'Adresse électronique du compte');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $email = $input->getArgument('email');
        $compte = \is_string($email) ? $this->utilisateurs->parEmail($email) : null;
        if (null === $compte || !$compte->peutSeConnecter()) {
            $io->error($this->traducteur->trans('commande.provisoire.absent'));

            return Command::FAILURE;
        }
        $io->success($this->traducteur->trans('commande.provisoire.donne', ['%mot%' => $this->provisoire->donner($compte), '%date%' => $compte->getMotDePasseProvisoireExpireLe()?->format('d/m/Y H:i') ?? '']));

        return Command::SUCCESS;
    }
}
