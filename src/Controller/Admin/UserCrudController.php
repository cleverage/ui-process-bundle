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

namespace CleverAge\UiProcessBundle\Controller\Admin;

use CleverAge\UiProcessBundle\Doctrine\EntityClasses;
use CleverAge\UiProcessBundle\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\EmailField;
use EasyCorp\Bundle\EasyAdminBundle\Field\FormField;
use EasyCorp\Bundle\EasyAdminBundle\Field\LocaleField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TimezoneField;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGenerator;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\Pbkdf2PasswordHasher;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * @extends AbstractCrudController<User>
 *
 * @internal
 */
#[IsGranted('ROLE_USER')]
class UserCrudController extends AbstractCrudController
{
    /**
     * @param array<string, string> $roles
     * @param class-string<User>    $userClass the configured class of the users
     */
    public function __construct(
        private readonly array $roles,
        private readonly AdminUrlGenerator $adminUrlGenerator,
        private readonly string $userClass = User::class,
    ) {
    }

    #[\Override]
    public function configureCrud(Crud $crud): Crud
    {
        $crud->showEntityActionsInlined();
        $crud->setEntityPermission('ROLE_ADMIN');

        return $crud;
    }

    public static function getEntityFqcn(): string
    {
        return EntityClasses::current(User::class);
    }

    #[\Override]
    public function configureFields(string $pageName): iterable
    {
        yield FormField::addTab('Credentials')->setIcon('fa fa-key');
        yield EmailField::new('email');
        yield TextField::new('password', 'New password')
            ->onlyOnForms()
            ->setFormType(RepeatedType::class)
            ->setFormTypeOptions(
                [
                    'type' => PasswordType::class,
                    'first_options' => [
                        'label' => 'New password',
                        'hash_property_path' => 'password',
                        'always_empty' => false,
                    ],
                    'second_options' => ['label' => 'Repeat password'],
                    'mapped' => false,
                ]
            );
        yield FormField::addTab('Informations')->setIcon('fa fa-user');
        yield TextField::new('firstname');
        yield TextField::new('lastname');

        yield FormField::addTab('Roles')->setIcon('fa fa-theater-masks');
        yield ChoiceField::new('roles', false)
            ->setChoices($this->roles)
            ->setFormTypeOptions(['multiple' => true, 'expanded' => true]);
        yield FormField::addTab('Intl.')->setIcon('fa fa-flag');
        yield TimezoneField::new('timezone');
        yield LocaleField::new('locale');
    }

    #[\Override]
    public function configureActions(Actions $actions): Actions
    {
        return $actions
            ->update(Crud::PAGE_INDEX, Action::NEW, static fn (Action $action) => $action->setIcon('fa fa-plus')
                ->setLabel(false)
                ->addCssClass(''))->update(Crud::PAGE_INDEX, Action::EDIT, static fn (Action $action) => $action->setIcon('fa fa-edit')
                ->setLabel(false)
                ->addCssClass('text-warning'))->update(Crud::PAGE_INDEX, Action::DELETE, static fn (Action $action) => $action->setIcon('fa fa-trash-o')
                ->setLabel(false)
                ->addCssClass(''))->update(Crud::PAGE_INDEX, Action::BATCH_DELETE, static fn (Action $action) => $action->setLabel('Delete')
                ->addCssClass(''))->add(Crud::PAGE_EDIT, Action::new('generateToken')
                // POST form with a CSRF token: the token of the user is replaced
                ->linkToUrl(fn (User $user): string => $this->adminUrlGenerator->unsetAll()
                    ->setController(self::class)
                    ->setAction('generateToken')
                    ->setEntityId($user->getId())
                    ->set('csrfToken', $this->getGenerateTokenCsrfToken($user))
                    ->generateUrl())
                ->renderAsForm()
                ->askConfirmation('The current API token of this user will no longer work.'));
    }

    /**
     * Same permission as the users (setEntityPermission()), which EasyAdmin only applies to its built-in actions.
     */
    #[AdminRoute(path: '{id}/generate-token', name: 'generateToken', options: ['methods' => ['POST']])]
    #[IsGranted('ROLE_ADMIN')]
    public function generateToken(): Response
    {
        $adminContext = $this->getContext();
        $user = $adminContext?->getEntity()->getInstance();
        if (!$user instanceof User) {
            throw $this->createNotFoundException('User not found.');
        }
        if (!$this->isCsrfTokenValid($this->generateTokenCsrfTokenId($user), (string) $adminContext->getRequest()->query->get('csrfToken'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
        // 32 hexadecimal characters, as before, from a cryptographically secure source: md5(uniqid(date('YmdHis'))) was
        // predictable from the date of the generation
        $token = bin2hex(random_bytes(16));
        $user->setToken((new Pbkdf2PasswordHasher())->hash($token));
        /** @var ManagerRegistry $doctrine */
        $doctrine = $this->container->get('doctrine');
        /** @var EntityManagerInterface $entityManager */
        $entityManager = $doctrine->getManagerForClass($this->userClass);
        $this->persistEntity($entityManager, $user);
        $this->addFlash('success', 'New token generated '.$token.' (keep it in secured area. This token will never be displayed anymore)');

        // unsetAll(): without it, the CSRF token of the current request would be kept in the URL of the edit page
        return $this->redirect(
            $this->adminUrlGenerator
                ->unsetAll()
                ->setController(self::class)
                ->setAction(Action::EDIT)
                ->setEntityId($user->getId())
                ->generateUrl()
        );
    }

    private function getGenerateTokenCsrfToken(User $user): string
    {
        /** @var CsrfTokenManagerInterface $csrfTokenManager */
        $csrfTokenManager = $this->container->get('security.csrf.token_manager');

        return $csrfTokenManager->getToken($this->generateTokenCsrfTokenId($user))->getValue();
    }

    private function generateTokenCsrfTokenId(User $user): string
    {
        return 'generate-token-'.$user->getId();
    }
}
