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

namespace CleverAge\UiProcessBundle\Tests\Functional;

use CleverAge\UiProcessBundle\Admin\Field\ContextField;
use CleverAge\UiProcessBundle\Admin\Field\EnumField;
use CleverAge\UiProcessBundle\Admin\Field\LogLevelField;
use CleverAge\UiProcessBundle\Admin\Filter\LogProcessFilter;
use CleverAge\UiProcessBundle\Admin\Filter\LogTextFilter;
use CleverAge\UiProcessBundle\Admin\Filter\ProcessExecutionDurationFilter;
use CleverAge\UiProcessBundle\CacheWarmer\EntitiesCacheWarmer;
use CleverAge\UiProcessBundle\CacheWarmer\LaunchFormsCacheWarmer;
use CleverAge\UiProcessBundle\CleverAgeUiProcessBundle;
use CleverAge\UiProcessBundle\Controller\Admin\LogRecordCrudController;
use CleverAge\UiProcessBundle\Controller\Admin\Process\LaunchAction;
use CleverAge\UiProcessBundle\Controller\Admin\Process\ListAction;
use CleverAge\UiProcessBundle\Controller\Admin\ProcessDashboardController;
use CleverAge\UiProcessBundle\Controller\Admin\ProcessExecutionCrudController;
use CleverAge\UiProcessBundle\Controller\Admin\ProcessScheduleCrudController;
use CleverAge\UiProcessBundle\Controller\Admin\UserCrudController;
use CleverAge\UiProcessBundle\Controller\ProcessExecuteController;
use CleverAge\UiProcessBundle\DependencyInjection\Compiler\CsrfProtectionPass;
use CleverAge\UiProcessBundle\DependencyInjection\Compiler\EntitiesPass;
use CleverAge\UiProcessBundle\DependencyInjection\Compiler\LoginThrottlingPass;
use CleverAge\UiProcessBundle\DependencyInjection\Compiler\MonologFilterLevelPass;
use CleverAge\UiProcessBundle\DependencyInjection\Compiler\UploadedFileSubscriberPass;
use CleverAge\UiProcessBundle\Doctrine\EntityClasses;
use CleverAge\UiProcessBundle\Doctrine\Mapping\OverridableEntitiesDriver;
use CleverAge\UiProcessBundle\Entity\Enum\ProcessExecutionStatus;
use CleverAge\UiProcessBundle\Entity\Enum\ProcessScheduleType;
use CleverAge\UiProcessBundle\Entity\LogRecord;
use CleverAge\UiProcessBundle\Entity\ProcessExecution;
use CleverAge\UiProcessBundle\Entity\ProcessSchedule;
use CleverAge\UiProcessBundle\Entity\User;
use CleverAge\UiProcessBundle\Event\ProcessExecutionEndedEvent;
use CleverAge\UiProcessBundle\EventSubscriber\ProcessEventSubscriber;
use CleverAge\UiProcessBundle\EventSubscriber\UploadedFileSubscriber;
use CleverAge\UiProcessBundle\Form\ContextValueNormalizer;
use CleverAge\UiProcessBundle\Form\LaunchFormOptionsResolver;
use CleverAge\UiProcessBundle\Form\Type\ContextFormType;
use CleverAge\UiProcessBundle\Form\Type\LaunchType;
use CleverAge\UiProcessBundle\Form\Type\ProcessContextType;
use CleverAge\UiProcessBundle\Http\Model\HttpProcessExecution;
use CleverAge\UiProcessBundle\Http\ValueResolver\HttpProcessExecuteValueResolver;
use CleverAge\UiProcessBundle\Manager\ProcessConfigurationsManager;
use CleverAge\UiProcessBundle\Manager\ProcessExecutionManager;
use CleverAge\UiProcessBundle\Manager\UploadedFileManager;
use CleverAge\UiProcessBundle\Message\ProcessExecuteMessage;
use CleverAge\UiProcessBundle\Monolog\Handler\DoctrineProcessHandler;
use CleverAge\UiProcessBundle\Monolog\Handler\ProcessHandler;
use CleverAge\UiProcessBundle\Notifier\NotificationTrigger;
use CleverAge\UiProcessBundle\Notifier\ProcessExecutionNotifier;
use CleverAge\UiProcessBundle\Repository\ProcessExecutionRepository;
use CleverAge\UiProcessBundle\Repository\ProcessScheduleRepository;
use CleverAge\UiProcessBundle\Security\HttpProcessExecutionAuthenticator;
use CleverAge\UiProcessBundle\Security\HttpProcessExecutionRequestRateLimiter;
use CleverAge\UiProcessBundle\Security\PeekableHttpProcessExecutionRequestRateLimiter;
use CleverAge\UiProcessBundle\Security\ProcessVoter;
use CleverAge\UiProcessBundle\StopChecker\ProcessExecutionStopChecker;
use CleverAge\UiProcessBundle\Twig\Extension\LogLevelExtension;
use CleverAge\UiProcessBundle\Twig\Extension\MD5Extension;
use CleverAge\UiProcessBundle\Twig\Extension\ProcessExecutionExtension;
use CleverAge\UiProcessBundle\Twig\Extension\ProcessExtension;
use CleverAge\UiProcessBundle\Twig\Runtime\LogLevelExtensionRuntime;
use CleverAge\UiProcessBundle\Twig\Runtime\ProcessExecutionExtensionRuntime;
use CleverAge\UiProcessBundle\Twig\Runtime\ProcessExtensionRuntime;
use CleverAge\UiProcessBundle\Validator\CronExpressionValidator;
use CleverAge\UiProcessBundle\Validator\EveryExpressionValidator;
use CleverAge\UiProcessBundle\Validator\IsValidProcessCodeValidator;
use Monolog\Level;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\PasswordHasher\Hasher\Pbkdf2PasswordHasher;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * Permissions on the processes (security.permissions, ProcessVoter) on each page and endpoint: "test.form*" and
 * "test.upload" are restricted to ROLE_FORM (view) and ROLE_FORM_RUN (execute, schedule), only ROLE_ADMIN views
 * "test.no_confirmation" (executed and scheduled by every user), the other processes are granted to every user.
 */
#[CoversClass(ProcessVoter::class)]
#[CoversClass(ListAction::class)]
#[CoversClass(LaunchAction::class)]
#[CoversClass(ProcessExecuteController::class)]
#[CoversClass(ProcessExecutionCrudController::class)]
#[CoversClass(LogRecordCrudController::class)]
#[CoversClass(ProcessScheduleCrudController::class)]
#[CoversClass(ProcessExecutionRepository::class)]
#[CoversClass(ProcessScheduleRepository::class)]
#[UsesClass(CleverAgeUiProcessBundle::class)]
#[UsesClass(ContextField::class)]
#[UsesClass(ContextFormType::class)]
#[UsesClass(ContextValueNormalizer::class)]
#[UsesClass(CronExpressionValidator::class)]
#[UsesClass(CsrfProtectionPass::class)]
#[UsesClass(DoctrineProcessHandler::class)]
#[UsesClass(EntitiesCacheWarmer::class)]
#[UsesClass(EntitiesPass::class)]
#[UsesClass(EntityClasses::class)]
#[UsesClass(EnumField::class)]
#[UsesClass(EveryExpressionValidator::class)]
#[UsesClass(HttpProcessExecuteValueResolver::class)]
#[UsesClass(HttpProcessExecutionAuthenticator::class)]
#[UsesClass(HttpProcessExecution::class)]
#[UsesClass(HttpProcessExecutionRequestRateLimiter::class)]
#[UsesClass(IsValidProcessCodeValidator::class)]
#[UsesClass(LaunchFormOptionsResolver::class)]
#[UsesClass(LaunchFormsCacheWarmer::class)]
#[UsesClass(LaunchType::class)]
#[UsesClass(LoginThrottlingPass::class)]
#[UsesClass(LogLevelExtension::class)]
#[UsesClass(LogLevelExtensionRuntime::class)]
#[UsesClass(LogLevelField::class)]
#[UsesClass(LogProcessFilter::class)]
#[UsesClass(LogRecord::class)]
#[UsesClass(LogTextFilter::class)]
#[UsesClass(MD5Extension::class)]
#[UsesClass(MonologFilterLevelPass::class)]
#[UsesClass(NotificationTrigger::class)]
#[UsesClass(OverridableEntitiesDriver::class)]
#[UsesClass(PeekableHttpProcessExecutionRequestRateLimiter::class)]
#[UsesClass(ProcessConfigurationsManager::class)]
#[UsesClass(ProcessContextType::class)]
#[UsesClass(ProcessDashboardController::class)]
#[UsesClass(ProcessEventSubscriber::class)]
#[UsesClass(ProcessExecuteMessage::class)]
#[UsesClass(ProcessExecution::class)]
#[UsesClass(ProcessExecutionDurationFilter::class)]
#[UsesClass(ProcessExecutionEndedEvent::class)]
#[UsesClass(ProcessExecutionExtension::class)]
#[UsesClass(ProcessExecutionExtensionRuntime::class)]
#[UsesClass(ProcessExecutionManager::class)]
#[UsesClass(ProcessExecutionNotifier::class)]
#[UsesClass(ProcessExecutionStatus::class)]
#[UsesClass(ProcessExecutionStopChecker::class)]
#[UsesClass(ProcessExtension::class)]
#[UsesClass(ProcessExtensionRuntime::class)]
#[UsesClass(ProcessHandler::class)]
#[UsesClass(ProcessSchedule::class)]
#[UsesClass(ProcessScheduleType::class)]
#[UsesClass(UploadedFileManager::class)]
#[UsesClass(UploadedFileSubscriber::class)]
#[UsesClass(UploadedFileSubscriberPass::class)]
#[UsesClass(User::class)]
#[UsesClass(UserCrudController::class)]
class ProcessPermissionsTest extends FunctionalTestCase
{
    private const string TOKEN = 'api-token';

    private const array PERMISSIONS = [
        'cleverage_ui_process' => [
            'security' => [
                'permissions' => [
                    ['processes' => ['test.form*', 'test.upload'], 'view' => ['ROLE_FORM'], 'execute' => ['ROLE_FORM_RUN'], 'schedule' => ['ROLE_FORM_RUN']],
                    ['processes' => ['test.no_confirmation'], 'view' => []],
                ],
            ],
        ],
    ];

    protected function getTestClientConfig(): array
    {
        return self::PERMISSIONS;
    }

    public function testProcessList(): void
    {
        $this->login();
        $this->createExecution('test.no_confirmation', ProcessExecutionStatus::Failed);

        $crawler = $this->client->request('GET', '/process?routeName=cleverage_ui_process_list');

        self::assertResponseIsSuccessful();
        $codes = $crawler->filter('table tbody tr td:first-child')->each(static fn ($cell): string => $cell->text());
        self::assertContains('test.process', $codes);
        self::assertNotContains('test.form', $codes);
        self::assertNotContains('test.upload', $codes);
        // Executed but not viewed: launched without its executions (link and last execution)
        $row = $crawler->filter('table tbody tr')->reduce(static fn ($row): bool => 'test.no_confirmation' === $row->filter('td')->first()->text());
        self::assertCount(1, $row);
        self::assertCount(1, $row->filter('form[action*="cleverage_ui_process_launch"]'));
        self::assertCount(0, $row->filter('a[href*="ProcessExecutionCrudController"]'));
        self::assertStringNotContainsString('failed', strtolower($row->text()));
        // No launch modal of a process that the user cannot launch
        self::assertCount(0, $crawler->filter('#test\.form'));
    }

    public function testProcessListOfAUserGrantedToViewOnly(): void
    {
        $this->login(['ROLE_FORM']);

        $crawler = $this->client->request('GET', '/process?routeName=cleverage_ui_process_list');

        $row = $crawler->filter('table tbody tr')->reduce(static fn ($row): bool => 'test.form' === $row->filter('td')->first()->text());
        self::assertCount(1, $row);
        self::assertCount(1, $row->filter('a[href*="ProcessExecutionCrudController"]'));
        self::assertCount(0, $row->filter('.fa-rocket'));
    }

    public function testLaunch(): void
    {
        $this->login();

        $this->client->request('GET', '/process?routeName=cleverage_ui_process_launch&process=test.form');
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', '/process?routeName=cleverage_ui_process_launch&process=test.form', ['launch' => ['input' => 'data']]);
        self::assertResponseStatusCodeSame(403);
        self::assertSame([], $this->getDispatchedMessages());
    }

    public function testLaunchOfAUserGrantedToExecute(): void
    {
        $this->login(['ROLE_FORM_RUN']);

        $this->client->request('GET', '/process?routeName=cleverage_ui_process_launch&process=test.form');

        self::assertResponseIsSuccessful();
    }

    public function testExecutions(): void
    {
        $this->login();
        $this->createExecution('test.process', ProcessExecutionStatus::Finish);
        $form = $this->createExecution('test.form', ProcessExecutionStatus::Started, false);
        $this->writeLogFile($form, 'log file content');

        $crawler = $this->client->request('GET', '/process/process-execution');
        self::assertResponseIsSuccessful();
        $codes = $crawler->filter('table td[data-column="code"]')->each(static fn ($cell): string => $cell->text());
        self::assertSame(['test.process'], $codes);
        // The executions that the user cannot view are not counted
        self::assertStringContainsString('1 result', $crawler->filter('.list-pagination')->text());

        foreach (['/process/process-execution/'.$form->getId(), '/process/process-execution/download-logs?entityId='.$form->getId(), '/process/process-execution/show-logs?entityId='.$form->getId()] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseStatusCodeSame(403, $url);
        }
        foreach (['request-stop', 'mark-as-failed'] as $action) {
            $this->client->request('POST', '/process/process-execution/'.$form->getId().'/'.$action);
            self::assertResponseStatusCodeSame(403, $action);
        }
        $this->getEntityManager()->clear();
        self::assertNull($this->getEntityManager()->find(ProcessExecution::class, $form->getId())?->stopRequestedAt);
    }

    /**
     * Viewing an execution does not allow to stop it.
     */
    public function testExecutionsOfAUserGrantedToViewOnly(): void
    {
        $this->login(['ROLE_FORM']);
        $form = $this->createExecution('test.form', ProcessExecutionStatus::Started, false);

        $crawler = $this->client->request('GET', '/process/process-execution');
        self::assertSame(['test.form'], $crawler->filter('table td[data-column="code"]')->each(static fn ($cell): string => $cell->text()));
        self::assertCount(0, $crawler->filter('form[action*="request-stop"]'));
        $this->client->request('GET', '/process/process-execution/'.$form->getId());
        self::assertResponseIsSuccessful();

        $this->client->request('POST', '/process/process-execution/'.$form->getId().'/request-stop');
        self::assertResponseStatusCodeSame(403);
    }

    public function testExecutionsOfAnAdministrator(): void
    {
        $this->login(['ROLE_ADMIN']);
        $this->createExecution('test.process', ProcessExecutionStatus::Finish);
        $form = $this->createExecution('test.form', ProcessExecutionStatus::Started, false);
        $this->createExecution('test.no_confirmation', ProcessExecutionStatus::Finish);

        $crawler = $this->client->request('GET', '/process/process-execution');
        $codes = $crawler->filter('table td[data-column="code"]')->each(static fn ($cell): string => $cell->text());
        self::assertEqualsCanonicalizing(['test.process', 'test.form', 'test.no_confirmation'], $codes);
        self::assertCount(1, $crawler->filter('form[action*="request-stop"]'));

        $this->client->request('POST', '/process/process-execution/'.$form->getId().'/request-stop');
        self::assertResponseRedirects();
    }

    public function testLogs(): void
    {
        $this->login();
        $process = $this->createExecution('test.process', ProcessExecutionStatus::Finish);
        $form = $this->createExecution('test.form', ProcessExecutionStatus::Finish);
        $this->createLogRecord($process, 'message of test.process');
        $formRecord = $this->createLogRecord($form, 'message of test.form');

        $crawler = $this->client->request('GET', '/process/log-record');
        self::assertResponseIsSuccessful();
        $text = $crawler->filter('table')->text();
        self::assertStringContainsString('message of test.process', $text);
        self::assertStringNotContainsString('message of test.form', $text);

        // Not even through the filter of the execution
        $crawler = $this->client->request('GET', '/process/log-record?filters[process][comparison]==&filters[process][value]='.$form->getId());
        self::assertStringNotContainsString('message of test.form', $crawler->filter('body')->text());

        $crawler = $this->client->request('GET', '/process/log-record/render-filters');
        $choices = $crawler->filter('select option')->each(static fn ($option): string => $option->attr('value').'='.$option->text());
        self::assertContains('test.process=test.process', $choices);
        self::assertNotContains('test.form=test.form', $choices);

        $this->client->request('GET', '/process/log-record/'.$formRecord->getId());
        self::assertResponseStatusCodeSame(403);
    }

    public function testHttpApi(): void
    {
        $user = $this->createUser('api@example.com');
        $user->setToken((new Pbkdf2PasswordHasher())->hash(self::TOKEN));
        $this->getEntityManager()->flush();

        $this->client->request('POST', '/http/process/execute', ['code' => 'test.form', 'queue' => '0'], server: ['HTTP_AUTHORIZATION' => 'Bearer '.self::TOKEN]);
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', '/http/process/execute', ['code' => 'test.form', 'queue' => '1'], server: ['HTTP_AUTHORIZATION' => 'Bearer '.self::TOKEN]);
        self::assertResponseStatusCodeSame(403);
        self::assertSame([], $this->getDispatchedMessages());

        // The file written for a refused request is deleted
        $uploadDirectory = static::getContainer()->getParameter('cleverage_ui_process.upload_directory');
        self::assertIsString($uploadDirectory);
        (new Filesystem())->remove($uploadDirectory);
        $file = (string) tempnam(sys_get_temp_dir(), 'upload');
        file_put_contents($file, 'line1');
        $this->client->request(
            'POST',
            '/http/process/execute',
            ['code' => 'test.upload', 'queue' => '1'],
            ['input' => new UploadedFile($file, 'data.csv', 'text/csv', null, true)],
            ['HTTP_AUTHORIZATION' => 'Bearer '.self::TOKEN]
        );
        unlink($file);
        self::assertResponseStatusCodeSame(403);
        self::assertSame([], glob($uploadDirectory.'/*') ?: []);

        // "test.no_confirmation" is executed by every user, without being viewed
        $this->client->request('POST', '/http/process/execute', ['code' => 'test.no_confirmation', 'queue' => '1'], server: ['HTTP_AUTHORIZATION' => 'Bearer '.self::TOKEN]);
        self::assertResponseIsSuccessful();
        self::assertCount(1, $this->getDispatchedMessages());
    }

    public function testScheduler(): void
    {
        $this->login();
        $form = $this->createSchedule('test.form');
        $this->createSchedule('test.process');

        $crawler = $this->client->request('GET', '/process/process-schedule');
        self::assertResponseIsSuccessful();
        $processes = $crawler->filter('table td[data-column="process"]')->each(static fn ($cell): string => $cell->text());
        self::assertSame(['test.process'], $processes);
        self::assertCount(1, $crawler->filter('a[href*="/process/process-schedule/new"]'));
        $batchDelete = $crawler->filter('[data-action-batch="true"]');
        self::assertCount(1, $batchDelete);
        $batchDeleteUrl = (string) $batchDelete->attr('data-action-url');
        $batchDeleteToken = (string) $batchDelete->attr('data-action-csrf-token');

        $crawler = $this->client->request('GET', '/process/process-schedule/new');
        self::assertResponseIsSuccessful();
        $options = $crawler->filter('select[name="ProcessSchedule[process]"] option')->each(static fn ($option): string => (string) $option->attr('value'));
        self::assertContains('test.process', $options);
        self::assertNotContains('test.form', $options);
        self::assertNotContains('test.form_strict', $options);

        // The launch form of a process that the user cannot schedule is not displayed
        $crawler = $this->client->request('GET', '/process/process-schedule/new?ProcessSchedule[process]=test.form_strict', server: ['HTTP_HX_REQUEST' => 'true']);
        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('input[name="ProcessSchedule[context][delimiter]"]'));

        // A forged request
        $crawler = $this->client->request('GET', '/process/process-schedule/new');
        $newForm = $crawler->selectButton('Create')->form();
        /** @var array<string, array<string, mixed>> $values */
        $values = $newForm->getPhpValues();
        $values['ProcessSchedule']['process'] = 'test.form';
        $values['ProcessSchedule']['type'] = 'cron';
        $values['ProcessSchedule']['expression'] = '*/5 * * * *';
        $this->client->request($newForm->getMethod(), $newForm->getUri(), $values);
        self::assertResponseStatusCodeSame(422);
        self::assertCount(2, $this->getEntityManager()->getRepository(ProcessSchedule::class)->findAll());

        $this->client->request('GET', '/process/process-schedule/'.$form->getId().'/edit');
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/process/process-schedule/'.$form->getId());
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', '/process/process-schedule/'.$form->getId().'/delete');
        self::assertResponseStatusCodeSame(403);
        /** @var EntityClasses $entityClasses */
        $entityClasses = static::getContainer()->get('cleverage_ui_process.entity_classes');
        $this->client->request('POST', $batchDeleteUrl, [
            'batchActionName' => 'batchDelete',
            'batchActionEntityIds' => [(string) $form->getId()],
            'entityFqcn' => $entityClasses->get(ProcessSchedule::class),
            'batchActionCsrfToken' => $batchDeleteToken,
        ]);
        self::assertResponseStatusCodeSame(403);
        $this->getEntityManager()->clear();
        self::assertNotNull($this->getEntityManager()->find(ProcessSchedule::class, $form->getId()));
    }

    /**
     * The process of a schedule is checked again when it is saved or deleted, whatever the version of EasyAdmin (before
     * 5.10, its batch delete does not check the entity permission) and the voters of the application.
     */
    public function testScheduleIsCheckedWhenSavedOrDeleted(): void
    {
        $user = $this->createUser('user@example.com');
        $schedule = $this->createSchedule('test.form');
        /** @var TokenStorageInterface $tokenStorage */
        $tokenStorage = static::getContainer()->get('security.token_storage');
        $tokenStorage->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));
        /** @var ProcessScheduleCrudController $controller */
        $controller = static::getContainer()->get(ProcessScheduleCrudController::class);

        foreach (['persistEntity', 'updateEntity', 'deleteEntity'] as $method) {
            try {
                $controller->{$method}($this->getEntityManager(), $schedule);
                self::fail($method.' must be denied');
            } catch (AccessDeniedException) {
            }
        }
        $this->getEntityManager()->clear();
        $schedule = $this->getEntityManager()->find(ProcessSchedule::class, $schedule->getId());
        self::assertInstanceOf(ProcessSchedule::class, $schedule);

        $runner = $this->createUser('runner@example.com', ['ROLE_FORM_RUN']);
        $tokenStorage->setToken(new UsernamePasswordToken($runner, 'main', $runner->getRoles()));
        $id = $schedule->getId();
        $controller->deleteEntity($this->getEntityManager(), $schedule);
        $this->getEntityManager()->clear();
        self::assertNull($this->getEntityManager()->find(ProcessSchedule::class, $id));
    }

    /**
     * A schedule runs its process: scheduling it also requires the permission to execute it.
     */
    public function testSchedulingRequiresTheExecutePermission(): void
    {
        $this->createTestClient(['cleverage_ui_process' => ['security' => ['permissions' => [
            ['processes' => ['test.form'], 'execute' => ['ROLE_RUNNER'], 'schedule' => ['ROLE_PLANNER']],
        ]]]]);
        $this->login(['ROLE_PLANNER']);
        $schedule = $this->createSchedule('test.form');

        $crawler = $this->client->request('GET', '/process/process-schedule/new');
        $options = $crawler->filter('select[name="ProcessSchedule[process]"] option')->each(static fn ($option): string => (string) $option->attr('value'));
        self::assertContains('test.process', $options);
        self::assertNotContains('test.form', $options);
        $this->client->request('GET', '/process/process-schedule/'.$schedule->getId().'/edit');
        self::assertResponseStatusCodeSame(403);

        $this->client->loginUser($this->createUser('runner@example.com', ['ROLE_PLANNER', 'ROLE_RUNNER']), 'main');
        $crawler = $this->client->request('GET', '/process/process-schedule/new');
        $options = $crawler->filter('select[name="ProcessSchedule[process]"] option')->each(static fn ($option): string => (string) $option->attr('value'));
        self::assertContains('test.form', $options);
    }

    /**
     * A user granted to schedule no process at all.
     */
    public function testSchedulerWithoutSchedulableProcess(): void
    {
        $this->createTestClient(['cleverage_ui_process' => ['security' => ['permissions' => [['processes' => ['*'], 'schedule' => []]]]]]);
        $this->login();

        $crawler = $this->client->request('GET', '/process/process-schedule');
        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('a[href*="/process/process-schedule/new"]'));

        $this->client->request('GET', '/process/process-schedule/new');

        self::assertResponseStatusCodeSame(403);
    }

    /**
     * An allow list closed by a catch-all rule: the processes of the first rule can still be scheduled.
     */
    public function testSchedulerWithAnAllowList(): void
    {
        $this->createTestClient(['cleverage_ui_process' => ['security' => ['permissions' => [
            ['processes' => ['test.process']],
            ['processes' => ['*'], 'view' => [], 'execute' => [], 'schedule' => []],
        ]]]]);
        $this->login();

        $crawler = $this->client->request('GET', '/process/process-schedule');
        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('a[href*="/process/process-schedule/new"]'));

        $crawler = $this->client->request('GET', '/process/process-schedule/new');
        self::assertResponseIsSuccessful();
        $options = $crawler->filter('select[name="ProcessSchedule[process]"] option')->each(static fn ($option): string => (string) $option->attr('value'));
        self::assertSame(['test.process'], array_values(array_filter($options)));
    }

    /**
     * A voter of the application grants PROCESS_SCHEDULE without PROCESS_EXECUTE (ScheduleOnlyVoter): no process can be
     * scheduled.
     */
    public function testSchedulerWithAVoterOfTheApplication(): void
    {
        $this->createTestClient(['cleverage_ui_process' => ['security' => ['permissions' => [['processes' => ['*'], 'execute' => [], 'schedule' => []]]]]]);
        $this->login(['ROLE_SCHEDULE_ONLY']);

        $crawler = $this->client->request('GET', '/process/process-schedule');
        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('a[href*="/process/process-schedule/new"]'));

        $this->client->request('GET', '/process/process-schedule/new');

        self::assertResponseStatusCodeSame(403);
    }

    /**
     * The role hierarchy of the application applies to the roles of the rules.
     */
    public function testRoleHierarchy(): void
    {
        $this->createTestClient(self::PERMISSIONS + ['security' => ['role_hierarchy' => ['ROLE_FORM_MANAGER' => ['ROLE_FORM', 'ROLE_FORM_RUN']]]]);
        $this->login(['ROLE_FORM_MANAGER']);
        $this->createExecution('test.form', ProcessExecutionStatus::Finish);

        $this->client->request('GET', '/process?routeName=cleverage_ui_process_launch&process=test.form');
        self::assertResponseIsSuccessful();
        $crawler = $this->client->request('GET', '/process/process-execution');
        self::assertSame(['test.form'], $crawler->filter('table td[data-column="code"]')->each(static fn ($cell): string => $cell->text()));
    }

    private function createExecution(string $code, ProcessExecutionStatus $status, bool $ended = true): ProcessExecution
    {
        $execution = new ProcessExecution($code, $code.'_'.uniqid().'.log', ['key' => 'value']);
        $execution->setStatus($status);
        if ($ended) {
            $execution->end();
        }
        $this->getEntityManager()->persist($execution);
        $this->getEntityManager()->flush();

        return $execution;
    }

    private function createLogRecord(ProcessExecution $execution, string $message): LogRecord
    {
        $record = new LogRecord(new \Monolog\LogRecord(new \DateTimeImmutable(), 'cleverage_process', Level::Warning, $message, ['file' => 'a.csv']), $execution);
        $this->getEntityManager()->persist($record);
        $this->getEntityManager()->flush();

        return $record;
    }

    private function createSchedule(string $process): ProcessSchedule
    {
        $schedule = (new ProcessSchedule())->setProcess($process)->setType(ProcessScheduleType::CRON)->setExpression('*/5 * * * *');
        $this->getEntityManager()->persist($schedule);
        $this->getEntityManager()->flush();

        return $schedule;
    }

    private function writeLogFile(ProcessExecution $execution, string $content): void
    {
        /** @var string $logDir */
        $logDir = static::getContainer()->getParameter('kernel.logs_dir');
        (new Filesystem())->dumpFile($logDir.'/'.$execution->code.'/'.$execution->logFilename, $content);
    }
}
