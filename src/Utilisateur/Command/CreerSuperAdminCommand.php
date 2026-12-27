<?php

declare(strict_types=1);

namespace App\Utilisateur\Command;

use App\Commun\Langue\Langue;
use App\Utilisateur\Entity\Utilisateur;
use App\Utilisateur\Repository\UtilisateurRepository;
use App\Utilisateur\Role;
use App\Utilisateur\Securite\MotDePasseFort;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Input\StreamableInputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

#[AsCommand('app:utilisateur:creer-super-admin', 'Crée un compte super-administrateur.')]
final class CreerSuperAdminCommand extends Command
{
    public function __construct(
        private readonly UtilisateurRepository $utilisateurs,
        private readonly EntityManagerInterface $em,
        private readonly UserPasswordHasherInterface $hacheur,
        private readonly ValidatorInterface $validateur,
        private readonly TranslatorInterface $traducteur,
        private readonly LocaleSwitcher $langues,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        // Pas d'option pour le mot de passe : il resterait dans l'historique du terminal.
        $this
            ->addArgument('email', InputArgument::OPTIONAL, 'Adresse électronique du compte')
            ->addOption('langue', null, InputOption::VALUE_REQUIRED, 'Langue du compte et des messages : fr ou en', Langue::PAR_DEFAUT->value);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $option = $input->getOption('langue');
        $langue = \is_string($option) ? Langue::tryFrom($option) : null;
        if (null === $langue) {
            return $this->refuser($io, $this->traducteur->trans('commande.langue_inconnue'));
        }
        $this->langues->setLocale($langue->value);

        if (!$input->isInteractive()) {
            return $this->refuser($io, $this->traducteur->trans('commande.super_admin.interactif'));
        }

        $email = $input->getArgument('email') ?? $io->ask($this->traducteur->trans('commande.super_admin.email'));
        $email = Utilisateur::normaliserEmail(\is_string($email) ? $email : '');
        $erreur = $this->premiereErreur($email, new Assert\Sequentially([
            new Assert\NotBlank(message: 'email.requis'),
            new Assert\Length(max: 180, maxMessage: 'email.invalide'),
            new Assert\Email(message: 'email.invalide'),
        ]));
        if (null === $erreur && null !== $this->utilisateurs->parEmail($email)) {
            $erreur = $this->traducteur->trans('commande.super_admin.existe', ['%email%' => $email]);
        }
        if (null !== $erreur) {
            return $this->refuser($io, $erreur);
        }

        $nom = $io->ask($this->traducteur->trans('commande.super_admin.nom'));
        $nom = trim(\is_string($nom) ? $nom : '');
        $erreur = $this->premiereErreur($nom, new Assert\Sequentially([
            new Assert\NotBlank(message: 'referentiel.requis'),
            new Assert\Length(max: 100, maxMessage: 'referentiel.trop_long'),
        ]));
        if (null !== $erreur) {
            return $this->refuser($io, $erreur);
        }

        $motDePasse = $this->demanderSecret($io, $input, 'commande.super_admin.mot_de_passe');
        $erreur = $this->premiereErreur($motDePasse, new MotDePasseFort());
        if (null !== $erreur) {
            return $this->refuser($io, $erreur);
        }
        if ($motDePasse !== $this->demanderSecret($io, $input, 'commande.super_admin.confirmation')) {
            return $this->refuser($io, $this->traducteur->trans('commande.super_admin.differents'));
        }

        $utilisateur = new Utilisateur($email, $nom, Role::SuperAdmin, $langue);
        $utilisateur->definirMotDePasse($this->hacheur->hashPassword($utilisateur, $motDePasse));
        $this->em->persist($utilisateur);
        $this->em->flush();

        $io->success($this->traducteur->trans('commande.super_admin.cree', ['%email%' => $email]));

        return Command::SUCCESS;
    }

    private function demanderSecret(SymfonyStyle $io, InputInterface $input, string $cle): string
    {
        // Sous Windows, la saisie masquée lit toujours le clavier : elle ignore le flux fourni par les tests.
        $fluxFourni = $input instanceof StreamableInputInterface && null !== $input->getStream();
        $question = new Question($this->traducteur->trans($cle));
        $question->setHidden(!$fluxFourni);
        $reponse = $io->askQuestion($question);

        return \is_string($reponse) ? $reponse : '';
    }

    private function premiereErreur(string $valeur, Constraint $regle): ?string
    {
        foreach ($this->validateur->validate($valeur, $regle) as $violation) {
            return (string) $violation->getMessage();
        }

        return null;
    }

    private function refuser(SymfonyStyle $io, string $message): int
    {
        $io->error($message);

        return Command::FAILURE;
    }
}
