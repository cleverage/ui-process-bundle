<?php

declare(strict_types=1);

/*
 * This file is part of the CleverAge/UiProcessBundle package.
 *
 * Copyright (c) Clever-Age
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace CleverAge\UiProcessBundle\Command;

use CleverAge\UiProcessBundle\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\QuestionHelper;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints\Email;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * @internal
 */
#[AsCommand(
    name: 'cleverage:ui-process:user-create',
    description: 'Command to create a new admin into database for ui process.'
)]
class UserCreateCommand extends Command
{
    /**
     * @param class-string<User> $userClass the configured class of the users
     */
    public function __construct(
        private readonly ValidatorInterface $validator,
        private readonly UserPasswordHasherInterface $passwordEncoder,
        private readonly EntityManagerInterface $em,
        private readonly string $userClass = User::class,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('email', InputArgument::OPTIONAL, 'Email address')
            ->addArgument('password', InputArgument::OPTIONAL, 'Password')
        ;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $style = new SymfonyStyle($input, $output);

        if (!empty($input->getArgument('email'))) {
            $username = $input->getArgument('email');
        } else {
            $username = $this->ask('Please enter the email.', $style, [new Email()]);
        }

        if (!empty($input->getArgument('password'))) {
            $password = $input->getArgument('password');
        } else {
            $password = $this->askPassword(
                (new Question('Please enter the user password.'))->setHidden(true)->setHiddenFallback(false),
                $input,
                $output
            );
        }

        /**
         * @var string $username
         * @var string $password
         */
        $user = new $this->userClass();
        $user->setEmail($username);
        $user->setRoles(['ROLE_USER', 'ROLE_ADMIN']);
        $user->setPassword($this->passwordEncoder->hashPassword($user, $password));

        $this->em->persist($user);
        $this->em->flush();

        $style->writeln('<info>User created.</info>');

        return Command::SUCCESS;
    }

    /**
     * @param Constraint[] $constraints
     */
    private function ask(string $question, SymfonyStyle $style, array $constraints = []): mixed
    {
        $value = $style->ask($question);
        $violations = $this->validator->validate($value, $constraints);
        while ($violations->count() > 0) {
            $violationsMessage = $violations->get(0)->getMessage();
            $style->writeln("<error>$violationsMessage</error>");
            $value = $style->ask($question);
            $violations = $this->validator->validate($value, $constraints);
        }

        return $value;
    }

    private function askPassword(Question $question, InputInterface $input, OutputInterface $output): mixed
    {
        $constraints = [new NotBlank(), new Length(min: 8)];
        /** @var QuestionHelper $helper */
        $helper = $this->getHelper('question');
        $password = $helper->ask($input, $output, $question);
        $violations = $this->validator->validate($password, $constraints);
        while ($violations->count() > 0) {
            $violationsMessage = $violations->get(0)->getMessage();
            $output->writeln("<error>$violationsMessage</error>");
            $password = $helper->ask($input, $output, $question);
            $violations = $this->validator->validate($password, $constraints);
        }

        return $password;
    }
}
