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
use CleverAge\UiProcessBundle\Admin\Field\EnumField;
use CleverAge\UiProcessBundle\Doctrine\EntityClasses;
use CleverAge\UiProcessBundle\Entity\Enum\ProcessScheduleType;
use CleverAge\UiProcessBundle\Entity\ProcessSchedule;
use CleverAge\UiProcessBundle\Form\LaunchFormOptionsResolver;
use CleverAge\UiProcessBundle\Form\Type\ContextFormType;
use CleverAge\UiProcessBundle\Manager\ProcessConfigurationsManager;
use CleverAge\UiProcessBundle\Repository\ProcessScheduleRepository;
use CleverAge\UiProcessBundle\Security\ProcessVoter;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FieldCollection;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FilterCollection;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Asset;
use EasyCorp\Bundle\EasyAdminBundle\Config\Assets;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\KeyValueStore;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\FieldDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\SearchDto;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\FormField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormConfigInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\OptionsResolver\Exception\ExceptionInterface as OptionsResolverException;
use Symfony\Component\Process\Process;
use Symfony\Component\Scheduler\Trigger\CronExpressionTrigger;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * @phpstan-import-type LaunchFormOptions from LaunchFormOptionsResolver
 *
 * @extends AbstractCrudController<ProcessSchedule>
 *
 * @internal
 */
#[IsGranted('ROLE_USER')]
class ProcessScheduleCrudController extends AbstractCrudController
{
    /**
     * Id of the row of the context field: replaced by htmx (see context-form.js) when the process changes.
     */
    public const CONTEXT_ROW_ID = 'context-tab-content';

    /**
     * @var array<string, string> the warnings about the invalid launch forms of this request, by process
     */
    private array $invalidLaunchForms = [];

    public function __construct(
        private readonly ProcessConfigurationsManager $processConfigurationsManager,
        private readonly ValidatorInterface $validator,
        private readonly ProcessScheduleRepository $processScheduleRepository,
    ) {
    }

    #[\Override]
    public function configureCrud(Crud $crud): Crud
    {
        return parent::configureCrud($crud)
            ->setPageTitle('index', 'Scheduler')
            ->showEntityActionsInlined()
            // A schedule is displayed, edited or deleted with the permission to schedule its process (which requires the
            // permission to execute it with the rules of ProcessVoter, see canSchedule())
            ->setEntityPermission(ProcessVoter::SCHEDULE);
    }

    #[\Override]
    public function configureActions(Actions $actions): Actions
    {
        return $actions
            // Hidden when no public process can be scheduled (not an action permission: it would be checked with the
            // class name of the entity as subject on the new page)
            ->update(Crud::PAGE_INDEX, Action::NEW, fn (Action $action) => $action->setIcon('fa fa-plus')
                ->setLabel(false)
                ->addCssClass('')
                ->displayIf(fn (): bool => [] !== $this->getSchedulableProcesses()))->update(Crud::PAGE_INDEX, Action::EDIT, static fn (Action $action) => $action->setIcon('fa fa-edit')
                ->setLabel(false)
                ->addCssClass('text-warning'))->update(Crud::PAGE_INDEX, Action::DELETE, static fn (Action $action) => $action->setIcon('fa fa-trash-o')
                ->setLabel(false)
                ->addCssClass(''))->update(Crud::PAGE_INDEX, Action::BATCH_DELETE, static fn (Action $action) => $action->setLabel('Delete')
                ->addCssClass(''));
    }

    public static function getEntityFqcn(): string
    {
        return EntityClasses::current(ProcessSchedule::class);
    }

    #[\Override]
    public function configureFields(string $pageName): iterable
    {
        $choices = $this->getSchedulableProcesses();

        return [
            FormField::addTab('General'),
            TextField::new('process')
                ->setFormType(ChoiceType::class)
                ->setFormTypeOption('choices', array_combine($choices, $choices))
                // htmx: when the process changes, the page is requested again and only the row of the context field
                // is swapped (the context form depends on the process, see createNewFormBuilder())
                ->setFormTypeOption('attr', [
                    'hx-get' => $this->getContext()?->getRequest()->getRequestUri() ?? '',
                    'hx-trigger' => 'change',
                    'hx-target' => '#'.self::CONTEXT_ROW_ID,
                    'hx-select' => '#'.self::CONTEXT_ROW_ID,
                    'hx-swap' => 'outerHTML',
                    'hx-push-url' => 'false',
                    // Read by context-form.js: asked before the values entered in the context are replaced
                    'data-context-confirm' => 'The values entered in the context will be replaced by the default values of the process. Continue?',
                ]),
            EnumField::new('type')
                ->setFormType(EnumType::class)
                ->setFormTypeOption('class', ProcessScheduleType::class),
            TextField::new('expression'),
            BooleanField::new('enabled')
                ->setHelp('A disabled schedule is not run.'),
            DateTimeField::new('nextExecution')
                ->setFormTypeOption('mapped', false)
                ->setVirtual(true)
                ->hideOnForm()
                ->hideOnDetail()
                ->formatValue(static fn ($value, ProcessSchedule $entity) => $entity->isEnabled() && ProcessScheduleType::CRON === $entity->getType()
                    ? CronExpressionTrigger::fromSpec($entity->getExpression() ?? '')
                        ->getNextRunDate(new \DateTimeImmutable())
                        ?->format('c')
                    : null),
            FormField::addTab('Input'),
            TextField::new('input'),
            FormField::addTab('Context'),
            // The fields of the form depend on the process: see createNewFormBuilder()
            // Not a generic field: EasyAdmin would guess an ArrayField (JSON column) and its collection options
            ContextField::new('context')
                ->hideOnIndex()
                ->setFormType(ContextFormType::class)
                ->setFormTypeOptions([
                    'as_rows' => true,
                    'process' => null,
                    'label' => false,
                    'required' => false,
                    'row_attr' => ['id' => self::CONTEXT_ROW_ID],
                    // The errors of the whole context (e.g. a "form.constraints" violation) are displayed in its row
                    'error_bubbling' => false,
                ])
                ->addJsFiles(Asset::fromEasyAdminAssetPackage('field-collection.js')->onlyOnForms())
                ->setDefaultColumns('col-md-7 col-xxl-6'),
        ];
    }

    /**
     * The scripts are served from the "public" directory of the bundle (assets:install), like its logo: no asset
     * pipeline is required.
     */
    #[\Override]
    public function configureAssets(Assets $assets): Assets
    {
        return $assets
            // Read by htmx when it loads: the swapped HTML is a form rendered by the bundle, it never runs scripts
            ->addHtmlContentToHead('<meta name="htmx-config" content=\'{"allowEval":false,"allowScriptTags":false}\'>')
            ->addJsFile(Asset::new('bundles/cleverageuiprocess/js/htmx.min.js')->onlyOnForms())
            ->addJsFile(Asset::new('bundles/cleverageuiprocess/js/context-form.js')->onlyOnForms());
    }

    /**
     * @param EntityDto<ProcessSchedule>    $entityDto
     * @param AdminContext<ProcessSchedule> $context
     *
     * @return FormBuilderInterface<ProcessSchedule>
     */
    #[\Override]
    public function createNewFormBuilder(EntityDto $entityDto, KeyValueStore $formOptions, AdminContext $context): FormBuilderInterface
    {
        return $this->addContextListeners(parent::createNewFormBuilder($entityDto, $formOptions, $context), $context->getRequest());
    }

    /**
     * @param EntityDto<ProcessSchedule>    $entityDto
     * @param AdminContext<ProcessSchedule> $context
     *
     * @return FormBuilderInterface<ProcessSchedule>
     */
    #[\Override]
    public function createEditFormBuilder(EntityDto $entityDto, KeyValueStore $formOptions, AdminContext $context): FormBuilderInterface
    {
        return $this->addContextListeners(parent::createEditFormBuilder($entityDto, $formOptions, $context), $context->getRequest());
    }

    /**
     * Only the schedules of the processes that the user is granted to schedule.
     */
    #[\Override]
    public function createIndexQueryBuilder(SearchDto $searchDto, EntityDto $entityDto, FieldCollection $fields, FilterCollection $filters): QueryBuilder
    {
        $queryBuilder = parent::createIndexQueryBuilder($searchDto, $entityDto, $fields, $filters);
        // Always filtered (fail-closed): a schedule of another process stored since getProcesses() is not listed
        $processes = array_values(array_filter(
            $this->processScheduleRepository->getProcesses(),
            $this->canSchedule(...)
        ));
        if ([] === $processes) {
            return $queryBuilder->andWhere('1 = 0');
        }

        return $queryBuilder->andWhere('entity.process IN (:cleverage_ui_process_granted_codes)')
            ->setParameter('cleverage_ui_process_granted_codes', $processes);
    }

    /**
     * The process of the form is one of its choices, checked again: the schedule must not run a process that the user
     * is not granted to schedule.
     */
    #[\Override]
    public function persistEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        $this->denyUnlessCanSchedule($entityInstance);
        parent::persistEntity($entityManager, $entityInstance);
    }

    #[\Override]
    public function updateEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        $this->denyUnlessCanSchedule($entityInstance);
        parent::updateEntity($entityManager, $entityInstance);
    }

    /**
     * Checked here too: before 5.10, the batch delete of EasyAdmin does not check the entity permission.
     */
    #[\Override]
    public function deleteEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        $this->denyUnlessCanSchedule($entityInstance);
        parent::deleteEntity($entityManager, $entityInstance);
    }

    /**
     * A schedule runs its process: scheduling a process also requires the permission to execute it (checked here too,
     * in case a voter of the application grants PROCESS_SCHEDULE alone).
     */
    private function canSchedule(string|ProcessSchedule $subject): bool
    {
        return $this->isGranted(ProcessVoter::SCHEDULE, $subject) && $this->isGranted(ProcessVoter::EXECUTE, $subject);
    }

    private function denyUnlessCanSchedule(object $schedule): void
    {
        if (!$schedule instanceof ProcessSchedule || !$this->canSchedule($schedule)) {
            throw $this->createAccessDeniedException('Not granted to schedule the process of this schedule.');
        }
    }

    /**
     * Denied when no public process can be scheduled: a voter of the application may grant PROCESS_SCHEDULE without
     * PROCESS_EXECUTE, which the choices of the process require too.
     *
     * @param AdminContext<ProcessSchedule> $context
     */
    #[\Override]
    public function new(AdminContext $context): KeyValueStore|Response
    {
        if ([] === $this->getSchedulableProcesses()) {
            throw $this->createAccessDeniedException('No public process can be scheduled.');
        }

        return parent::new($context);
    }

    #[\Override]
    public function index(AdminContext $context): KeyValueStore|RedirectResponse|Response
    {
        if (false === $this->schedulerIsRunning()) {
            $this->addFlash('warning', 'To run scheduler, ensure "bin/console messenger:consume scheduler_cron" console is alive. See https://symfony.com/doc/current/messenger.html#supervisor-configuration.');
        }

        return parent::index($context);
    }

    /**
     * The "context" field depends on the process, with the native events of the form: its fields are the ones of the
     * launch form of the process of the schedule (PRE_SET_DATA), or of the submitted one (PRE_SUBMIT), whose
     * "form.constraints" are validated on the input and the typed context of the schedule (POST_SUBMIT). The page
     * requested by htmx when the process is changed (GET request, "HX-Request" header) displays the context of the
     * requested process, with its default values.
     *
     * @param FormBuilderInterface<ProcessSchedule> $builder
     *
     * @return FormBuilderInterface<ProcessSchedule>
     */
    private function addContextListeners(FormBuilderInterface $builder, Request $request): FormBuilderInterface
    {
        $builder->addEventListener(FormEvents::PRE_SET_DATA, function (FormEvent $event) use ($request): void {
            $schedule = $event->getData();
            if (!$schedule instanceof ProcessSchedule || !$event->getForm()->has('context')) {
                return;
            }
            $process = $this->getDisplayedProcess($schedule, $request);
            // The launch form of the field as built: null when it falls back to the free key/value pairs
            $launchForm = $this->replaceContextField($event->getForm(), $process, $this->getLaunchFormOptions($process, $request), $request);
            // Not on an htmx request: the flash messages are not part of the reloaded row
            if ($request->isMethod('GET') && !$this->isHtmxRequest($request) && !$this->usesDefaultContext($schedule, $request) && null !== $schedule->getId() && $process === $schedule->getProcess()) {
                $this->warnAboutUndisplayedContext($event->getForm(), $schedule, $launchForm);
            }
        });
        // After the data mapper: the default values are displayed by the form only, the managed schedule is not changed
        $builder->addEventListener(FormEvents::POST_SET_DATA, function (FormEvent $event) use ($request): void {
            $schedule = $event->getData();
            if (!$schedule instanceof ProcessSchedule || !$event->getForm()->has('context') || !$this->usesDefaultContext($schedule, $request)) {
                return;
            }
            // The default values of the launch form of the process, not normalized: they are read by the fields
            $process = $this->getDisplayedProcess($schedule, $request);
            $event->getForm()->get('context')->setData($this->getDefaultContextRows($this->getLaunchFormOptions($process, $request)));
        });
        // The launch form of the submitted process, validated on POST_SUBMIT
        $submitted = null;
        $builder->addEventListener(FormEvents::PRE_SUBMIT, function (FormEvent $event) use ($request, &$submitted): void {
            $data = $event->getData();
            $process = \is_array($data) ? ($data['process'] ?? null) : null;
            if (\is_string($process) && $event->getForm()->has('context')) {
                $submitted = $this->replaceContextField($event->getForm(), $process, $this->getLaunchFormOptions($process, $request), $request);
            }
        });
        $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event) use (&$submitted): void {
            /** @var LaunchFormOptions|null $submitted */
            if (null !== $submitted) {
                $this->validateLaunchFormConstraints($event->getForm(), $submitted);
            }
        });

        return $builder;
    }

    /**
     * The "form.constraints" of the launch form apply to the whole data of the form, as on the launch page: the input
     * of the schedule (a string, not the "form.input" field) and its typed context (enum cases, dates...).
     *
     * @param FormInterface<mixed> $form
     * @param LaunchFormOptions    $launchForm
     */
    private function validateLaunchFormConstraints(FormInterface $form, array $launchForm): void
    {
        if ([] === $launchForm['constraints'] || !$form->has('context')) {
            return;
        }
        $context = $form->get('context');
        // A context that cannot be read is reported by its own fields
        if (!$context->isSynchronized()) {
            return;
        }
        $schedule = $form->getData();
        $data = [
            'input' => $schedule instanceof ProcessSchedule ? $schedule->getInput() : null,
            'context' => $context->getNormData() ?? [],
        ];
        foreach ($this->validator->validate($data, $launchForm['constraints']) as $violation) {
            // Displayed under the input, under a declared field of the context, or under the context
            $path = $violation->getPropertyPath();
            $target = $context;
            if (str_starts_with($path, '[input]') && $form->has('input')) {
                $target = $form->get('input');
            } elseif (1 === preg_match('/^\[context\]\[([^\]]+)\]/', $path, $matches) && $context->has($matches[1]) && 'extra' !== $matches[1]) {
                $target = $context->get($matches[1]);
            }
            $target->addError(new FormError(
                (string) $violation->getMessage(),
                $violation->getMessageTemplate(),
                $violation->getParameters(),
                $violation->getPlural(),
                $violation
            ));
        }
    }

    /**
     * The process whose launch form gives the fields of the context: the requested one (htmx), the one of the schedule,
     * or the first choice for a new form.
     */
    private function getDisplayedProcess(ProcessSchedule $schedule, Request $request): ?string
    {
        return $this->getRequestedProcess($request) ?? $schedule->getProcess() ?? $this->getFirstProcessCode();
    }

    /**
     * The process requested by htmx when the process of the form is changed (GET request, "HX-Request" header): only
     * one of the choices of the form (a public process that the user is granted to schedule), so that nothing of
     * another process is displayed.
     */
    private function getRequestedProcess(Request $request): ?string
    {
        if (!$this->isHtmxRequest($request)) {
            return null;
        }
        // Not query->all('ProcessSchedule'): it throws a BadRequestException when the parameter is not an array
        $schedule = $request->query->all()['ProcessSchedule'] ?? null;
        $requested = \is_array($schedule) ? ($schedule['process'] ?? null) : null;
        if (!\is_string($requested) || !\in_array($requested, $this->getSchedulableProcesses(), true)) {
            return null;
        }

        return $requested;
    }

    private function isHtmxRequest(Request $request): bool
    {
        return $request->isMethod('GET') && $request->headers->has('HX-Request');
    }

    /**
     * Whether the context displays the default values of the launch form of the process (instead of the stored context):
     * another process is requested by htmx, or a new form has no context yet.
     */
    private function usesDefaultContext(ProcessSchedule $schedule, Request $request): bool
    {
        if (!$request->isMethod('GET')) {
            return false;
        }
        $requested = $this->getRequestedProcess($request);

        return null !== $requested && $requested !== $schedule->getProcess() || null === $schedule->getId() && [] === $schedule->getContext();
    }

    /**
     * The launch form of the process, null when it has none (or the process is not public) or when it is invalid: the
     * context is then entered as free key/value pairs, with a warning (a flash message, and the help of the context
     * field, which is the part of the page reloaded by htmx).
     *
     * @return LaunchFormOptions|null
     */
    private function getLaunchFormOptions(?string $process, Request $request): ?array
    {
        // Nothing of a process that the user is not granted to schedule (e.g. submitted in a forged request)
        if (null === $process || !$this->canSchedule($process)) {
            return null;
        }
        try {
            return $this->processConfigurationsManager->getPublicLaunchFormOptions($process);
        } catch (OptionsResolverException $e) {
            if (!isset($this->invalidLaunchForms[$process])) {
                $this->invalidLaunchForms[$process] = self::invalidLaunchFormMessage($process, $e);
                // The flash messages are not part of the row reloaded by htmx
                if (!$this->isHtmxRequest($request)) {
                    $this->addFlash('warning', $this->invalidLaunchForms[$process]);
                }
            }

            return null;
        }
    }

    /**
     * The stored keys that the form does not display are removed when the schedule is saved: warn about them.
     *
     * @param FormInterface<mixed>   $form
     * @param LaunchFormOptions|null $launchForm
     */
    private function warnAboutUndisplayedContext(FormInterface $form, ProcessSchedule $schedule, ?array $launchForm): void
    {
        [, $undisplayed] = ContextFormType::readStoredContext(
            $form->getConfig()->getFormFactory(),
            $launchForm['context'] ?? [],
            $schedule->getContext(),
            $launchForm['allow_extra_context'] ?? true
        );
        $undisplayed = array_values(array_unique($undisplayed));
        if ([] !== $undisplayed) {
            // Escaped: the flash messages are rendered as HTML by EasyAdmin, and the keys are entered by the users
            $this->addFlash('warning', \sprintf('The context keys "%s" of this schedule cannot be displayed (a reserved key, a value that its field cannot read, or a key that the launch form of its process does not accept): they are removed when the schedule is saved.', implode('", "', array_map(self::escape(...), $undisplayed))));
        }
    }

    /**
     * @param FormInterface<mixed>   $form
     * @param LaunchFormOptions|null $launchForm
     *
     * @return LaunchFormOptions|null the launch form of the context field, null when it has free key/value pairs only
     */
    private function replaceContextField(FormInterface $form, ?string $process, ?array $launchForm, Request $request): ?array
    {
        $config = $form->get('context')->getConfig();
        /** @var FieldDto $field */
        $field = $config->getAttribute('ea_field');
        $options = ['process' => $process, 'launch_form' => $launchForm, 'auto_initialize' => false];
        if (null !== $process && isset($this->invalidLaunchForms[$process])) {
            $options['help'] = $this->invalidLaunchForms[$process];
        }
        $factory = $form->getConfig()->getFormFactory();
        try {
            $context = $this->createContextField($factory, $config, $field, $options);
        } catch (OptionsResolverException $e) {
            // An option of a field that its form type does not accept (e.g. "choices" on a TextType): not checked when
            // the launch form is resolved, the context is entered as free key/value pairs
            if (null !== $process && !isset($this->invalidLaunchForms[$process])) {
                $this->invalidLaunchForms[$process] = self::invalidLaunchFormMessage($process, $e);
                if (!$this->isHtmxRequest($request)) {
                    $this->addFlash('warning', $this->invalidLaunchForms[$process]);
                }
            }
            $options = ['process' => null, 'launch_form' => null, 'help' => $this->invalidLaunchForms[$process ?? ''] ?? null] + $options;
            $context = $this->createContextField($factory, $config, $field, $options);
            $launchForm = null;
        }
        $form->add($context);

        return $launchForm;
    }

    /**
     * @param FormConfigInterface<mixed> $config  the configuration of the field replaced
     * @param array<string, mixed>       $options
     *
     * @return FormInterface<array<string, mixed>|list<array{key: int|string, value: mixed}>|null>
     */
    private function createContextField(FormFactoryInterface $factory, FormConfigInterface $config, FieldDto $field, array $options): FormInterface
    {
        $builder = $factory->createNamedBuilder('context', ContextFormType::class, null, $options + $field->getFormTypeOptions());
        // Read by EasyAdmin to lay out the form
        $builder->setAttribute('ea_entity', $config->getAttribute('ea_entity'));
        $builder->setAttribute('ea_field', $field);

        return $builder->getForm();
    }

    /**
     * Escaped: the flash messages and the help of the fields are rendered as HTML by EasyAdmin.
     */
    private static function invalidLaunchFormMessage(string $process, \Throwable $e): string
    {
        return \sprintf('The launch form of the process "%s" is invalid, its context is entered as free key/value pairs: %s', self::escape($process), self::escape($e->getMessage()));
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * The process displayed by a new form: the first choice.
     */
    private function getFirstProcessCode(): ?string
    {
        return $this->getSchedulableProcesses()[0] ?? null;
    }

    /**
     * The choices of the process of the form: the public processes that the user is granted to schedule.
     *
     * @return list<string>
     */
    private function getSchedulableProcesses(): array
    {
        $codes = array_map(static fn (ProcessConfiguration $configuration): string => $configuration->getCode(), $this->processConfigurationsManager->getPublicProcesses());

        return array_values(array_filter($codes, $this->canSchedule(...)));
    }

    /**
     * @param LaunchFormOptions|null $launchForm
     *
     * @return list<array{key: string, value: mixed}>
     */
    private function getDefaultContextRows(?array $launchForm): array
    {
        $rows = [];
        foreach ($launchForm['data']['context'] ?? [] as $key => $value) {
            $rows[] = ['key' => (string) $key, 'value' => $value];
        }

        return $rows;
    }

    /**
     * Only detects a worker running on the same host as the web server (it looks for it in the local processes): with
     * workers on another host or container, the warning is displayed although the scheduler runs (see
     * docs/reference/05-scheduler.md).
     */
    private function schedulerIsRunning(): bool
    {
        $process = Process::fromShellCommandline('ps -faux');
        $process->run();
        $out = $process->getOutput();

        return str_contains($out, 'scheduler_cron');
    }
}
