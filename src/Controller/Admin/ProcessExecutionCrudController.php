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

use CleverAge\UiProcessBundle\Admin\Field\ContextField;
use CleverAge\UiProcessBundle\Admin\Field\EnumField;
use CleverAge\UiProcessBundle\Admin\Filter\ProcessExecutionDurationFilter;
use CleverAge\UiProcessBundle\Doctrine\EntityClasses;
use CleverAge\UiProcessBundle\Entity\Enum\ProcessExecutionStatus;
use CleverAge\UiProcessBundle\Entity\ProcessExecution;
use CleverAge\UiProcessBundle\Repository\ProcessExecutionRepository;
use CleverAge\UiProcessBundle\Security\ProcessVoter;
use Doctrine\ORM\QueryBuilder;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FieldCollection;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FilterCollection;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Assets;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\SearchDto;
use EasyCorp\Bundle\EasyAdminBundle\Field\ArrayField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGenerator;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * @extends AbstractCrudController<ProcessExecution>
 *
 * @internal
 */
#[IsGranted('ROLE_USER')]
class ProcessExecutionCrudController extends AbstractCrudController
{
    /**
     * @param int $staleAfter seconds without heartbeat after which a started execution is considered as not responding
     */
    public function __construct(
        private readonly ProcessExecutionRepository $processExecutionRepository,
        private readonly string $logDirectory,
        private readonly int $staleAfter = 900,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return EntityClasses::current(ProcessExecution::class);
    }

    #[\Override]
    public function configureFields(string $pageName): iterable
    {
        return [
            TextField::new('code'),
            EnumField::new('status')
                ->setTemplatePath('@CleverAgeUiProcess/admin/field/process_execution_status.html.twig')
                ->setCustomOption('staleAfter', $this->staleAfter),
            DateTimeField::new('startDate')->setFormat('short', 'medium'),
            DateTimeField::new('endDate')->setFormat('short', 'medium'),
            TextField::new('source')->setTemplatePath('@CleverAgeUiProcess/admin/field/process_source.html.twig'),
            TextField::new('target')->setTemplatePath('@CleverAgeUiProcess/admin/field/process_target.html.twig'),
            TextField::new('duration')->setTemplatePath('@CleverAgeUiProcess/admin/field/duration.html.twig'),
            ArrayField::new('report')->setTemplatePath('@CleverAgeUiProcess/admin/field/report.html.twig'),
            ContextField::new('context'),
        ];
    }

    #[\Override]
    public function configureCrud(Crud $crud): Crud
    {
        $crud->showEntityActionsInlined();
        $crud->setDefaultSort(['startDate' => 'DESC']);
        // The detail page of an execution (its context) requires the permission to view its process
        $crud->setEntityPermission(ProcessVoter::VIEW);

        return $crud;
    }

    /**
     * EasyAdmin adds an end margin to the inlined actions rendered as forms (requestStop, markAsFailed): it shifts them
     * from the right edge and makes the actions wrap on several lines.
     */
    #[\Override]
    public function configureAssets(Assets $assets): Assets
    {
        return $assets->addHtmlContentToHead(<<<'HTML'
            <style>
                .datagrid td.actions:not(.actions-as-dropdown) { white-space: nowrap; }
                .datagrid td.actions:not(.actions-as-dropdown) form { margin-inline-end: 0; }
                .datagrid td.actions:not(.actions-as-dropdown) form + a { margin-inline-start: var(--ea-sp-5); }
            </style>
            HTML);
    }

    #[\Override]
    public function configureActions(Actions $actions): Actions
    {
        return Actions::new()
            ->add(
                Crud::PAGE_INDEX,
                Action::new('showLogs', false, 'fas fa-eye')
                    ->setHtmlAttributes(
                        [
                            'data-bs-toggle' => 'tooltip',
                            'data-bs-placement' => 'top',
                            'title' => 'Show logs stored in database',
                        ]
                    )
                    ->linkToCrudAction('showLogs')
                    ->displayIf(fn (ProcessExecution $entity) => $this->processExecutionRepository->hasLogs($entity))
            )->add(
                Crud::PAGE_INDEX,
                Action::new('downloadLogfile', false, 'fas fa-download')
                    ->setHtmlAttributes(
                        [
                            'data-bs-toggle' => 'tooltip',
                            'data-bs-placement' => 'top',
                            'title' => 'Download log file',
                        ]
                    )
                    ->linkToCrudAction('downloadLogFile')
                    ->displayIf(fn (ProcessExecution $entity) => file_exists($this->getLogFilePath($entity)))
            )->add(
                Crud::PAGE_INDEX,
                Action::new('requestStop', false, 'fas fa-stop')
                    ->setHtmlAttributes(
                        [
                            'data-bs-toggle' => 'tooltip',
                            'data-bs-placement' => 'top',
                            'title' => 'Stop the process',
                        ]
                    )
                    ->linkToCrudAction('requestStop')
                    ->renderAsForm()
                    ->askConfirmation('Do you really want to stop this process execution? It will stop before its next task execution.')
                    ->displayIf(fn (ProcessExecution $entity) => ProcessExecutionStatus::Started === $entity->status
                        && !$entity->isStopRequested() && $this->isGranted(ProcessVoter::EXECUTE, $entity))
            )->add(
                Crud::PAGE_INDEX,
                Action::new('markAsFailed', false, 'fas fa-skull-crossbones')
                    ->setHtmlAttributes(
                        [
                            'data-bs-toggle' => 'tooltip',
                            'data-bs-placement' => 'top',
                            'title' => 'Mark as failed',
                        ]
                    )
                    ->linkToCrudAction('markAsFailed')
                    ->renderAsForm()
                    ->askConfirmation('Do you really want to mark this process execution as failed? Do it only if its process is no longer running.')
                    ->displayIf(fn (ProcessExecution $entity) => $entity->isStale($this->staleAfter)
                        && $this->isGranted(ProcessVoter::EXECUTE, $entity))
            )
            // Read-only: Actions::new() only hides the built-in actions, their routes must be disabled too
            ->disable(Action::NEW, Action::EDIT, Action::DELETE, Action::BATCH_DELETE);
    }

    /**
     * Records a stop request: the running process reads it and stops before its next task execution (see
     * ProcessExecutionStopChecker), wherever it runs (worker, web request, console).
     */
    #[AdminRoute('{entityId}/request-stop', 'request-stop', options: ['methods' => ['POST']])]
    public function requestStop(): RedirectResponse
    {
        $processExecution = $this->getProcessExecution();
        $this->denyAccessUnlessGranted(ProcessVoter::EXECUTE, $processExecution);
        if (ProcessExecutionStatus::Started !== $processExecution->status) {
            $this->addFlash('warning', 'The process execution is not running.');
        } else {
            $processExecution->requestStop();
            $this->processExecutionRepository->save($processExecution);
            $this->addFlash('success', 'Stop requested: the process will stop before its next task execution.');
        }

        return $this->redirectToIndex();
    }

    /**
     * Ends a stale execution (its process has probably been killed) as failed, at its last activity date.
     */
    #[AdminRoute('{entityId}/mark-as-failed', 'mark-as-failed', options: ['methods' => ['POST']])]
    public function markAsFailed(): RedirectResponse
    {
        $processExecution = $this->getProcessExecution();
        $this->denyAccessUnlessGranted(ProcessVoter::EXECUTE, $processExecution);
        if (!$processExecution->isStale($this->staleAfter)) {
            $this->addFlash('warning', 'Only a process execution which is not responding can be marked as failed.');
        } else {
            $processExecution->markAsFailed();
            $this->processExecutionRepository->save($processExecution);
            $this->addFlash('success', 'The process execution has been marked as failed.');
        }

        return $this->redirectToIndex();
    }

    #[AdminRoute('show-logs', 'show-logs')]
    public function showLogs(): RedirectResponse
    {
        $processExecution = null === $this->getContext()?->getRequest()->query->get('entityId') ? null : $this->getProcessExecution();
        /** @var AdminUrlGenerator $adminUrlGenerator */
        $adminUrlGenerator = $this->container->get(AdminUrlGenerator::class);
        $url = $adminUrlGenerator
                ->setController(LogRecordCrudController::class)
                ->setAction('index')
                ->setEntityId(null)
                ->set(
                    'filters',
                    [
                        'process' => [
                            'comparison' => '=',
                            'value' => $processExecution instanceof ProcessExecution ? $processExecution->getId() : null,
                        ],
                    ]
                )
                ->generateUrl();

        return $this->redirect($url);
    }

    #[AdminRoute('download-logs', 'download-logs')]
    public function downloadLogFile(): Response
    {
        $processExecution = $this->getProcessExecution();
        $filepath = $this->getLogFilePath($processExecution);
        if (!is_file($filepath) || !is_readable($filepath)) {
            throw new NotFoundHttpException('Log file not found.');
        }
        // Streamed: the log file of a long process can be bigger than the memory limit
        $response = new BinaryFileResponse($filepath, headers: ['Content-Type' => 'text/plain; charset=utf-8']);
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, basename($filepath));

        return $response;
    }

    /**
     * Only the executions of the processes that the user is granted to view (the pagination counts them only).
     */
    #[\Override]
    public function createIndexQueryBuilder(SearchDto $searchDto, EntityDto $entityDto, FieldCollection $fields, FilterCollection $filters): QueryBuilder
    {
        $queryBuilder = parent::createIndexQueryBuilder($searchDto, $entityDto, $fields, $filters);
        // Always filtered (fail-closed): an execution of another process stored since getCodes() is not listed
        $codes = array_values(array_filter(
            $this->processExecutionRepository->getCodes(),
            fn (string $code): bool => $this->isGranted(ProcessVoter::VIEW, $code)
        ));
        if ([] === $codes) {
            return $queryBuilder->andWhere('1 = 0');
        }

        return $queryBuilder->andWhere('entity.code IN (:cleverage_ui_process_granted_codes)')
            ->setParameter('cleverage_ui_process_granted_codes', $codes);
    }

    #[\Override]
    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add('code')
            ->add('startDate')
            ->add(
                ProcessExecutionDurationFilter::new('duration', 'Duration (in seconds)')
                    ->setFormTypeOption('mapped', false)
            );
    }

    /**
     * The execution of the action: EasyAdmin checks the permission to view it (setEntityPermission()) and removes the
     * instance of an execution that the user cannot view.
     */
    private function getProcessExecution(): ProcessExecution
    {
        $entity = $this->getContext()?->getEntity();
        if (false === $entity?->isAccessible()) {
            throw $this->createAccessDeniedException('Not granted to view the process of this execution.');
        }
        $processExecution = $entity?->getInstance();
        if (!$processExecution instanceof ProcessExecution) {
            throw new NotFoundHttpException('Process execution not found.');
        }

        return $processExecution;
    }

    private function redirectToIndex(): RedirectResponse
    {
        /** @var AdminUrlGenerator $adminUrlGenerator */
        $adminUrlGenerator = $this->container->get(AdminUrlGenerator::class);

        return $this->redirect($adminUrlGenerator->setController(self::class)->setAction(Action::INDEX)->setEntityId(null)->generateUrl());
    }

    private function getLogFilePath(ProcessExecution $processExecution): string
    {
        return $this->logDirectory.
            \DIRECTORY_SEPARATOR.$processExecution->code.
            \DIRECTORY_SEPARATOR.$processExecution->logFilename
        ;
    }
}
