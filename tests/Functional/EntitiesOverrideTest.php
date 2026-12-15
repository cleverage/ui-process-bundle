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

use CleverAge\ProcessBundle\Manager\ProcessManager;
use CleverAge\UiProcessBundle\Admin\Field\ContextField;
use CleverAge\UiProcessBundle\Admin\Field\EnumField;
use CleverAge\UiProcessBundle\Admin\Field\LogLevelField;
use CleverAge\UiProcessBundle\Admin\Filter\LogProcessFilter;
use CleverAge\UiProcessBundle\Admin\Filter\LogTextFilter;
use CleverAge\UiProcessBundle\Admin\Filter\ProcessExecutionDurationFilter;
use CleverAge\UiProcessBundle\CacheWarmer\EntitiesCacheWarmer;
use CleverAge\UiProcessBundle\CacheWarmer\LaunchFormsCacheWarmer;
use CleverAge\UiProcessBundle\CleverAgeUiProcessBundle;
use CleverAge\UiProcessBundle\Command\PurgeLogsCommand;
use CleverAge\UiProcessBundle\Command\UserCreateCommand;
use CleverAge\UiProcessBundle\Controller\Admin\LogRecordCrudController;
use CleverAge\UiProcessBundle\Controller\Admin\ProcessDashboardController;
use CleverAge\UiProcessBundle\Controller\Admin\ProcessExecutionCrudController;
use CleverAge\UiProcessBundle\Controller\Admin\ProcessScheduleCrudController;
use CleverAge\UiProcessBundle\Controller\Admin\Security\LoginController;
use CleverAge\UiProcessBundle\Controller\Admin\UserCrudController;
use CleverAge\UiProcessBundle\Controller\ProcessExecuteController;
use CleverAge\UiProcessBundle\DependencyInjection\Compiler\CsrfProtectionPass;
use CleverAge\UiProcessBundle\DependencyInjection\Compiler\EntitiesPass;
use CleverAge\UiProcessBundle\DependencyInjection\Compiler\LoginThrottlingPass;
use CleverAge\UiProcessBundle\DependencyInjection\Compiler\MonologFilterLevelPass;
use CleverAge\UiProcessBundle\DependencyInjection\Compiler\UploadedFileSubscriberPass;
use CleverAge\UiProcessBundle\Doctrine\EntityClasses;
use CleverAge\UiProcessBundle\Doctrine\EventListener\OverriddenEntityListener;
use CleverAge\UiProcessBundle\Doctrine\Mapping\OverridableEntitiesDriver;
use CleverAge\UiProcessBundle\Entity\Enum\ProcessExecutionStatus;
use CleverAge\UiProcessBundle\Entity\Enum\ProcessScheduleType;
use CleverAge\UiProcessBundle\Entity\LogRecord;
use CleverAge\UiProcessBundle\Entity\LogRecordInterface;
use CleverAge\UiProcessBundle\Entity\ProcessExecution;
use CleverAge\UiProcessBundle\Entity\ProcessExecutionInterface;
use CleverAge\UiProcessBundle\Entity\ProcessSchedule;
use CleverAge\UiProcessBundle\Entity\User;
use CleverAge\UiProcessBundle\Entity\UserInterface;
use CleverAge\UiProcessBundle\Event\ProcessExecutionEndedEvent;
use CleverAge\UiProcessBundle\EventSubscriber\ProcessEventSubscriber;
use CleverAge\UiProcessBundle\Form\LaunchFormOptionsResolver;
use CleverAge\UiProcessBundle\Http\Model\HttpProcessExecution;
use CleverAge\UiProcessBundle\Http\ValueResolver\HttpProcessExecuteValueResolver;
use CleverAge\UiProcessBundle\Manager\ProcessConfigurationsManager;
use CleverAge\UiProcessBundle\Manager\ProcessExecutionManager;
use CleverAge\UiProcessBundle\Manager\UploadedFileManager;
use CleverAge\UiProcessBundle\Message\CronProcessMessage;
use CleverAge\UiProcessBundle\Message\ProcessExecuteMessage;
use CleverAge\UiProcessBundle\Monolog\Handler\DoctrineProcessHandler;
use CleverAge\UiProcessBundle\Monolog\Handler\ProcessHandler;
use CleverAge\UiProcessBundle\Notifier\NotificationTrigger;
use CleverAge\UiProcessBundle\Notifier\ProcessExecutionNotifier;
use CleverAge\UiProcessBundle\Repository\ProcessExecutionRepository;
use CleverAge\UiProcessBundle\Repository\ProcessScheduleRepository;
use CleverAge\UiProcessBundle\Scheduler\CronScheduler;
use CleverAge\UiProcessBundle\Security\HttpProcessExecutionAuthenticator;
use CleverAge\UiProcessBundle\Security\HttpProcessExecutionRequestRateLimiter;
use CleverAge\UiProcessBundle\Security\PeekableHttpProcessExecutionRequestRateLimiter;
use CleverAge\UiProcessBundle\Security\ProcessVoter;
use CleverAge\UiProcessBundle\StopChecker\ProcessExecutionStopChecker;
use CleverAge\UiProcessBundle\Tests\App\Entity\LogRecord as TestLogRecord;
use CleverAge\UiProcessBundle\Tests\App\Entity\ProcessExecution as TestProcessExecution;
use CleverAge\UiProcessBundle\Tests\App\Entity\ProcessSchedule as TestProcessSchedule;
use CleverAge\UiProcessBundle\Tests\App\Entity\User as TestUser;
use CleverAge\UiProcessBundle\Tests\App\TestKernel;
use CleverAge\UiProcessBundle\Twig\Extension\LogLevelExtension;
use CleverAge\UiProcessBundle\Twig\Extension\MD5Extension;
use CleverAge\UiProcessBundle\Twig\Extension\ProcessExecutionExtension;
use CleverAge\UiProcessBundle\Twig\Extension\ProcessExtension;
use CleverAge\UiProcessBundle\Twig\Runtime\ProcessExecutionExtensionRuntime;
use CleverAge\UiProcessBundle\Validator\EveryExpressionValidator;
use CleverAge\UiProcessBundle\Validator\IsValidProcessCodeValidator;
use Doctrine\ORM\Mapping\ManyToOneAssociationMapping;
use Monolog\Level;
use Monolog\LogRecord as MonologLogRecord;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\PasswordHasher\Hasher\Pbkdf2PasswordHasher;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * The entities of the bundle overridden by the entities of the test application (tests/App/Entity, see
 * TestKernel::OVERRIDE_ENTITIES), each with an additional field: the overriding classes are used everywhere, on the
 * tables of the bundle.
 */
#[CoversClass(EntitiesPass::class)]
#[CoversClass(EntityClasses::class)]
#[CoversClass(OverridableEntitiesDriver::class)]
#[CoversClass(OverriddenEntityListener::class)]
#[CoversClass(EntitiesCacheWarmer::class)]
#[CoversClass(CleverAgeUiProcessBundle::class)]
#[UsesClass(ContextField::class)]
#[UsesClass(EnumField::class)]
#[UsesClass(LogLevelField::class)]
#[UsesClass(LogProcessFilter::class)]
#[UsesClass(LogTextFilter::class)]
#[UsesClass(ProcessExecutionDurationFilter::class)]
#[UsesClass(LaunchFormsCacheWarmer::class)]
#[UsesClass(PurgeLogsCommand::class)]
#[UsesClass(UserCreateCommand::class)]
#[UsesClass(LogRecordCrudController::class)]
#[UsesClass(ProcessDashboardController::class)]
#[UsesClass(ProcessExecutionCrudController::class)]
#[UsesClass(ProcessScheduleCrudController::class)]
#[UsesClass(LoginController::class)]
#[UsesClass(UserCrudController::class)]
#[UsesClass(ProcessExecuteController::class)]
#[UsesClass(CsrfProtectionPass::class)]
#[UsesClass(LoginThrottlingPass::class)]
#[UsesClass(MonologFilterLevelPass::class)]
#[UsesClass(UploadedFileSubscriberPass::class)]
#[UsesClass(ProcessExecutionStatus::class)]
#[UsesClass(LogRecord::class)]
#[UsesClass(ProcessExecution::class)]
#[UsesClass(ProcessSchedule::class)]
#[UsesClass(User::class)]
#[UsesClass(ProcessEventSubscriber::class)]
#[UsesClass(ProcessExecutionEndedEvent::class)]
#[UsesClass(LaunchFormOptionsResolver::class)]
#[UsesClass(HttpProcessExecution::class)]
#[UsesClass(HttpProcessExecuteValueResolver::class)]
#[UsesClass(ProcessConfigurationsManager::class)]
#[UsesClass(ProcessExecutionManager::class)]
#[UsesClass(UploadedFileManager::class)]
#[UsesClass(CronProcessMessage::class)]
#[UsesClass(ProcessExecuteMessage::class)]
#[UsesClass(DoctrineProcessHandler::class)]
#[UsesClass(ProcessHandler::class)]
#[UsesClass(NotificationTrigger::class)]
#[UsesClass(ProcessExecutionNotifier::class)]
#[UsesClass(ProcessExecutionRepository::class)]
#[UsesClass(ProcessScheduleRepository::class)]
#[UsesClass(CronScheduler::class)]
#[UsesClass(HttpProcessExecutionAuthenticator::class)]
#[UsesClass(HttpProcessExecutionRequestRateLimiter::class)]
#[UsesClass(PeekableHttpProcessExecutionRequestRateLimiter::class)]
#[UsesClass(ProcessExecutionStopChecker::class)]
#[UsesClass(LogLevelExtension::class)]
#[UsesClass(MD5Extension::class)]
#[UsesClass(ProcessExecutionExtension::class)]
#[UsesClass(ProcessExtension::class)]
#[UsesClass(ProcessExecutionExtensionRuntime::class)]
#[UsesClass(EveryExpressionValidator::class)]
#[UsesClass(IsValidProcessCodeValidator::class)]
#[UsesClass(ProcessVoter::class)]
class EntitiesOverrideTest extends FunctionalTestCase
{
    protected function getTestClientConfig(): array
    {
        return TestKernel::OVERRIDE_ENTITIES;
    }

    public function testTheTablesOfTheBundleHaveTheAdditionalColumns(): void
    {
        $connection = $this->getEntityManager()->getConnection();
        $columns = [
            'process_user' => 'department',
            'process_execution' => 'origin',
            'log_record' => 'host',
            'process_schedule' => 'comment',
        ];
        foreach ($columns as $table => $column) {
            self::assertSame([], $connection->fetchAllAssociative(\sprintf('SELECT %s FROM %s', $column, $table)), $table);
        }

        $metadataFactory = $this->getEntityManager()->getMetadataFactory();
        foreach ([User::class, ProcessExecution::class, LogRecord::class, ProcessSchedule::class] as $class) {
            self::assertTrue($metadataFactory->getMetadataFor($class)->isMappedSuperclass, $class);
        }
        self::assertSame('process_execution', $metadataFactory->getMetadataFor(TestProcessExecution::class)->getTableName());
        // The interfaces are resolved to the overriding classes
        self::assertSame(TestProcessExecution::class, $metadataFactory->getMetadataFor(ProcessExecutionInterface::class)->getName());
        $association = $metadataFactory->getMetadataFor(TestLogRecord::class)->getAssociationMapping('processExecution');
        self::assertInstanceOf(ManyToOneAssociationMapping::class, $association);
        self::assertSame(TestProcessExecution::class, $association->targetEntity);
        self::assertSame(ProcessScheduleRepository::class, $metadataFactory->getMetadataFor(TestProcessSchedule::class)->customRepositoryClassName);
    }

    public function testProcessExecutionAndLogs(): void
    {
        /** @var ProcessManager $processManager */
        $processManager = static::getContainer()->get('cleverage_process.manager.process');
        $processManager->execute('test.process');
        /** @var ProcessExecutionRepository $repository */
        $repository = static::getContainer()->get('cleverage_ui_process.repository.process_execution');
        self::assertInstanceOf(TestProcessExecution::class, $repository->findAll()[0]);

        $this->storeLogRecord();
        $entityManager = $this->getEntityManager();
        $entityManager->clear();
        $executions = $repository->findBy([], ['id' => 'ASC']);
        self::assertCount(2, $executions);
        self::assertInstanceOf(TestProcessExecution::class, $executions[1]);
        self::assertTrue($repository->hasLogs($executions[1]));

        $logRecords = $entityManager->getRepository(LogRecordInterface::class)->findAll();
        self::assertNotEmpty($logRecords);
        foreach ($logRecords as $logRecord) {
            self::assertInstanceOf(TestLogRecord::class, $logRecord);
            self::assertSame($executions[1], $logRecord->getProcessExecution());
        }
    }

    public function testUi(): void
    {
        $user = $this->login(['ROLE_ADMIN']);
        self::assertInstanceOf(TestUser::class, $user);
        /** @var ProcessManager $processManager */
        $processManager = static::getContainer()->get('cleverage_process.manager.process');
        $processManager->execute('test.process');
        $execution = $this->getEntityManager()->getRepository(ProcessExecutionInterface::class)->findAll()[0];
        self::assertInstanceOf(TestProcessExecution::class, $execution);

        // EasyAdmin: the CRUD controllers manage the overriding classes
        self::assertSame(TestProcessExecution::class, ProcessExecutionCrudController::getEntityFqcn());
        self::assertSame(TestLogRecord::class, LogRecordCrudController::getEntityFqcn());
        self::assertSame(TestProcessSchedule::class, ProcessScheduleCrudController::getEntityFqcn());
        self::assertSame(TestUser::class, UserCrudController::getEntityFqcn());

        $urls = [
            '/process/process-execution',
            '/process/process-execution/'.$execution->getId(),
            '/process/log-record',
            '/process/log-record?filters[process][comparison]==&filters[process][value]='.$execution->getId(),
            '/process/process-schedule',
            '/process/user',
            '/process/user/'.$user->getId().'/edit',
        ];
        foreach ($urls as $url) {
            $this->client->request('GET', $url);
            self::assertResponseIsSuccessful($url);
        }

        $token = $this->generateTokenInTheUi($user);
        self::assertNotSame('', $token);
    }

    public function testFormLogin(): void
    {
        $this->createUser('admin@example.com', ['ROLE_ADMIN'], 'secret');

        $crawler = $this->client->request('GET', '/process/login');
        $form = $crawler->filter('form')->form(['_username' => 'admin@example.com', '_password' => 'secret']);
        $this->client->submit($form);

        self::assertResponseRedirects('/process');
        $this->client->followRedirect();
        self::assertResponseRedirects();
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
    }

    public function testHttpApi(): void
    {
        $user = $this->createUser('api@example.com');
        $user->setToken((new Pbkdf2PasswordHasher())->hash('api-token'));
        $this->getEntityManager()->flush();

        $this->client->request('POST', '/http/process/execute', ['code' => 'test.process'], server: ['HTTP_AUTHORIZATION' => 'Bearer api-token']);

        self::assertResponseIsSuccessful();
    }

    public function testUserCreateCommand(): void
    {
        $application = new Application(self::$kernel ?? self::fail('No kernel'));
        $tester = new CommandTester($application->find('cleverage:ui-process:user-create'));
        $tester->execute(['email' => 'cli@example.com', 'password' => 'secret']);

        $tester->assertCommandIsSuccessful();
        $user = $this->getEntityManager()->getRepository(UserInterface::class)->findOneBy(['email' => 'cli@example.com']);
        self::assertInstanceOf(TestUser::class, $user);
    }

    public function testPurgeLogs(): void
    {
        $this->createTestClient(TestKernel::overrideEntities(['cleverage_ui_process' => ['logs' => ['database_max_days' => 30]]]));
        /** @var ProcessManager $processManager */
        $processManager = static::getContainer()->get('cleverage_process.manager.process');
        $processManager->execute('test.process');
        $this->storeLogRecord();
        $connection = $this->getEntityManager()->getConnection();
        self::assertGreaterThan(0, $connection->fetchOne('SELECT COUNT(*) FROM log_record'));
        $connection->executeStatement('UPDATE log_record SET created_at = ?', [(new \DateTimeImmutable('-40 days'))->format('Y-m-d H:i:s')]);

        $application = new Application(self::$kernel ?? self::fail('No kernel'));
        $tester = new CommandTester($application->find('cleverage:ui-process:purge-logs'));
        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        self::assertEquals(0, $connection->fetchOne('SELECT COUNT(*) FROM log_record'));
    }

    public function testScheduler(): void
    {
        $schedule = new TestProcessSchedule();
        $schedule->setProcess('test.process');
        $schedule->setType(ProcessScheduleType::EVERY);
        $schedule->setExpression('10 seconds');
        $schedule->comment = 'Every 10 seconds';
        $this->getEntityManager()->persist($schedule);
        $this->getEntityManager()->flush();
        $this->getEntityManager()->clear();

        /** @var CronScheduler $scheduler */
        $scheduler = static::getContainer()->get('cleverage_ui_process.scheduler.cron');
        self::assertCount(1, $scheduler->getSchedule()->getRecurringMessages());
        /** @var ProcessScheduleRepository $repository */
        $repository = static::getContainer()->get('cleverage_ui_process.repository.process_schedule');
        self::assertInstanceOf(TestProcessSchedule::class, $repository->findEnabled()[0]);

        // The validation constraints of the bundle are inherited
        $invalid = new TestProcessSchedule();
        $invalid->setProcess('unknown.process');
        $invalid->setType(ProcessScheduleType::EVERY);
        $invalid->setExpression('10 seconds');
        /** @var ValidatorInterface $validator */
        $validator = static::getContainer()->get('validator');
        self::assertCount(1, $validator->validate($invalid));
    }

    public function testTheOverriddenClassOfTheBundleIsRejected(): void
    {
        $entityManager = $this->getEntityManager();
        $entityManager->persist(new TestProcessExecution('test.process', 'test.log'));
        $entityManager->flush();
        $entityManager->clear();

        try {
            $entityManager->getRepository(ProcessExecution::class)->findAll();
            self::fail('The overridden class was loaded');
        } catch (\LogicException $exception) {
            self::assertStringContainsString(\sprintf('The "%s" entity is overridden by "%s"', ProcessExecution::class, TestProcessExecution::class), $exception->getMessage());
        }

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage(\sprintf('The "%s" entity is overridden by "%s"', ProcessExecution::class, TestProcessExecution::class));
        $entityManager->persist(new ProcessExecution('test.process', 'test.log'));
    }

    /**
     * A log record of a process execution, stored by the Monolog handler of the bundle.
     */
    private function storeLogRecord(): void
    {
        /** @var ProcessExecutionManager $manager */
        $manager = static::getContainer()->get('cleverage_ui_process.manager.process_execution');
        $manager->setCurrentProcessExecution(new TestProcessExecution('test.process', 'test.log'))->save();
        /** @var DoctrineProcessHandler $handler */
        $handler = static::getContainer()->get('cleverage_ui_process.monolog_handler.doctrine_process');
        $handler->handle(new MonologLogRecord(new \DateTimeImmutable(), 'cleverage_process', Level::Error, 'Error'));
        $handler->flush();
        $manager->unsetProcessExecution('test.process');
    }

    /**
     * cache:clear in prod (non-regression of #262: the metadata must not be loaded when the kernel boots).
     */
    public function testCacheClearInProd(): void
    {
        $kernel = new TestKernel('prod', false, TestKernel::OVERRIDE_ENTITIES);
        $application = new Application($kernel);
        $application->setAutoExit(false);
        $tester = new CommandTester($application->find('cache:clear'));
        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        $kernel->shutdown();
    }
}
