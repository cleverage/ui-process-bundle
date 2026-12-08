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

use CleverAge\ProcessBundle\Configuration\ProcessConfiguration;
use CleverAge\UiProcessBundle\Admin\Field\ContextField;
use CleverAge\UiProcessBundle\Admin\Field\LogLevelField;
use CleverAge\UiProcessBundle\Admin\Filter\LogProcessFilter;
use CleverAge\UiProcessBundle\Admin\Filter\LogTextFilter;
use CleverAge\UiProcessBundle\Doctrine\EntityClasses;
use CleverAge\UiProcessBundle\Entity\LogRecord;
use CleverAge\UiProcessBundle\Manager\ProcessConfigurationsManager;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\DateTimeFilter;
use Monolog\Level;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * @extends AbstractCrudController<LogRecord>
 *
 * @internal
 */
#[IsGranted('ROLE_USER')]
class LogRecordCrudController extends AbstractCrudController
{
    public function __construct(
        private readonly ProcessConfigurationsManager $processConfigurationsManager,
        private readonly RequestStack $requestStack,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return EntityClasses::current(LogRecord::class);
    }

    #[\Override]
    public function configureFields(string $pageName): iterable
    {
        return [
            LogLevelField::new('level'),
            TextField::new('message')->setMaxLength(512),
            DateTimeField::new('createdAt')->setFormat('short', 'medium'),
            ContextField::new('context')
                ->onlyOnDetail(),
            BooleanField::new('hasContextInfo', 'Has context info ?')
                ->onlyOnIndex()
                ->renderAsSwitch(false),
        ];
    }

    #[\Override]
    public function configureCrud(Crud $crud): Crud
    {
        return $crud->showEntityActionsInlined()->setPaginatorPageSize(250);
    }

    #[\Override]
    public function configureActions(Actions $actions): Actions
    {
        return Actions::new()
            ->add(Crud::PAGE_INDEX, Action::new('detail', false, 'fas fa-eye')
                ->setHtmlAttributes(
                    [
                        'data-bs-toggle' => 'tooltip',
                        'data-bs-placement' => 'top',
                        'title' => 'Show details',
                    ]
                )
                ->linkToCrudAction('detail'))
            ->add(Crud::PAGE_DETAIL, 'index')
            // Read-only: Actions::new() only hides the built-in actions, their routes must be disabled too
            ->disable(Action::NEW, Action::EDIT, Action::DELETE, Action::BATCH_DELETE);
    }

    #[\Override]
    public function configureFilters(Filters $filters): Filters
    {
        /** @var array{process?: array{value?: string|int|null}} $queryFilters */
        $queryFilters = $this->requestStack->getMainRequest()?->query->all('filters') ?? [];
        $id = $queryFilters['process']['value'] ?? null;
        $processList = $this->processConfigurationsManager->getPublicProcesses();
        $processList = array_map(static fn (ProcessConfiguration $cfg) => $cfg->getCode(), $processList);

        return $filters->add(
            LogProcessFilter::new('Process', $processList, $id)
        )->add(
            ChoiceFilter::new('level')
                ->setTranslatableChoices(array_combine(
                    Level::VALUES,
                    array_map(static fn ($value) => 'enum.log_level.'.strtolower((string) $value), Level::NAMES)
                ))
                ->setFormTypeOption('translation_domain', 'enums'),
        )->add(
            // Case-insensitive on PostgreSQL too; the context is a JSON column, the TextFilter of EasyAdmin failed there
            LogTextFilter::new('message')
        )->add(
            LogTextFilter::new('context')
        )->add(
            // The value_type_options set by EasyAdmin replace the widget of its date filter type, whose default is
            // deprecated with Symfony 6.4 (single_text since Symfony 7.0)
            DateTimeFilter::new('createdAt')->setFormTypeOption('value_type_options.widget', 'single_text')
        );
    }
}
