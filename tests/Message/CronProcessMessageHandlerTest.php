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

namespace CleverAge\UiProcessBundle\Tests\Message;

use CleverAge\UiProcessBundle\CacheWarmer\LaunchFormsCacheWarmer;
use CleverAge\UiProcessBundle\CleverAgeUiProcessBundle;
use CleverAge\UiProcessBundle\DependencyInjection\Compiler\CsrfProtectionPass;
use CleverAge\UiProcessBundle\DependencyInjection\Compiler\LoginThrottlingPass;
use CleverAge\UiProcessBundle\DependencyInjection\Compiler\MonologFilterLevelPass;
use CleverAge\UiProcessBundle\DependencyInjection\Compiler\UploadedFileSubscriberPass;
use CleverAge\UiProcessBundle\Doctrine\EntityClasses;
use CleverAge\UiProcessBundle\Doctrine\Mapping\OverridableEntitiesDriver;
use CleverAge\UiProcessBundle\Entity\Enum\ProcessScheduleType;
use CleverAge\UiProcessBundle\Entity\ProcessSchedule;
use CleverAge\UiProcessBundle\EventSubscriber\ProcessEventSubscriber;
use CleverAge\UiProcessBundle\Form\LaunchFormOptionsResolver;
use CleverAge\UiProcessBundle\Form\Type\LaunchType;
use CleverAge\UiProcessBundle\Form\Type\ProcessContextType;
use CleverAge\UiProcessBundle\Manager\ProcessConfigurationsManager;
use CleverAge\UiProcessBundle\Message\CronProcessMessage;
use CleverAge\UiProcessBundle\Message\CronProcessMessageHandler;
use CleverAge\UiProcessBundle\Message\ProcessExecuteMessage;
use CleverAge\UiProcessBundle\Repository\ProcessScheduleRepository;
use CleverAge\UiProcessBundle\Tests\App\DatabaseSchema;
use CleverAge\UiProcessBundle\Tests\App\TestKernel;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;

#[CoversClass(CronProcessMessageHandler::class)]
#[UsesClass(CronProcessMessage::class)]
#[UsesClass(ProcessExecuteMessage::class)]
#[UsesClass(ProcessSchedule::class)]
#[UsesClass(CleverAgeUiProcessBundle::class)]
#[UsesClass(ProcessConfigurationsManager::class)]
#[UsesClass(LaunchFormOptionsResolver::class)]
#[UsesClass(ProcessContextType::class)]
#[UsesClass(LaunchType::class)]
#[UsesClass(LaunchFormsCacheWarmer::class)]
#[UsesClass(CsrfProtectionPass::class)]
#[UsesClass(LoginThrottlingPass::class)]
#[UsesClass(UploadedFileSubscriberPass::class)]
#[UsesClass(MonologFilterLevelPass::class)]
#[UsesClass(ProcessEventSubscriber::class)]
#[UsesClass(ProcessScheduleRepository::class)]
#[UsesClass(EntityClasses::class)]
#[UsesClass(OverridableEntitiesDriver::class)]
class CronProcessMessageHandlerTest extends KernelTestCase
{
    /**
     * @return iterable<string, array{list<array{key: string, value: string}>, array<string, string>, ?string}>
     */
    public static function provideSchedules(): iterable
    {
        yield 'without context nor input' => [[], [], null];
        yield 'with context and input' => [
            [['key' => 'foo', 'value' => 'bar'], ['key' => 'baz', 'value' => 'qux']],
            ['foo' => 'bar', 'baz' => 'qux'],
            'data.csv',
        ];
        yield 'reserved execution_user key removed' => [
            [['key' => 'execution_user', 'value' => 'admin@example.com'], ['key' => 'foo', 'value' => 'bar']],
            ['foo' => 'bar'],
            null,
        ];
        yield 'last value of a duplicated key wins' => [
            [['key' => 'foo', 'value' => 'bar'], ['key' => 'foo', 'value' => 'baz']],
            ['foo' => 'baz'],
            null,
        ];
    }

    /**
     * @param list<array{key: string, value: string}> $context
     * @param array<string, string>                   $expectedContext
     */
    #[DataProvider('provideSchedules')]
    public function testDispatchProcessExecuteMessage(array $context, array $expectedContext, ?string $input): void
    {
        $schedule = (new ProcessSchedule())
            ->setProcess('test.process')
            ->setType(ProcessScheduleType::CRON)
            ->setExpression('* * * * *')
            ->setInput($input);
        $schedule->setContext($context);

        $dispatched = null;
        $bus = $this->createMock(MessageBusInterface::class);
        $bus->expects(self::once())
            ->method('dispatch')
            ->willReturnCallback(static function (object $message) use (&$dispatched): Envelope {
                $dispatched = $message;

                return new Envelope($message);
            });

        (new CronProcessMessageHandler($bus))(new CronProcessMessage($schedule));

        self::assertInstanceOf(ProcessExecuteMessage::class, $dispatched);
        self::assertSame('test.process', $dispatched->code);
        self::assertSame($input, $dispatched->input);
        self::assertSame($expectedContext, $dispatched->context);
    }

    public function testCurrentScheduleIsUsed(): void
    {
        $current = $this->createSchedule(null, 'new.csv');
        $current->setContext([['key' => 'foo', 'value' => 'bar']]);
        $repository = $this->createRepository($current);
        $loaded = $this->createSchedule($current->getId(), 'old.csv');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::never())->method(self::anything());

        $dispatched = null;
        $bus = $this->createMock(MessageBusInterface::class);
        $bus->expects(self::once())
            ->method('dispatch')
            ->willReturnCallback(static function (object $message) use (&$dispatched): Envelope {
                $dispatched = $message;

                return new Envelope($message);
            });

        (new CronProcessMessageHandler($bus, $repository, $logger))(new CronProcessMessage($loaded));

        self::assertInstanceOf(ProcessExecuteMessage::class, $dispatched);
        self::assertSame('new.csv', $dispatched->input);
        self::assertSame(['foo' => 'bar'], $dispatched->context);
    }

    public function testDisabledScheduleIsNotRun(): void
    {
        $current = $this->createSchedule(null)->setEnabled(false);
        $repository = $this->createRepository($current);
        $id = $current->getId();
        $loaded = $this->createSchedule($id);

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())
            ->method('info')
            ->with('Process schedule is disabled, the process is not run.', ['process_schedule' => $id, 'process' => 'test.process']);
        $bus = $this->createMock(MessageBusInterface::class);
        $bus->expects(self::never())->method('dispatch');

        (new CronProcessMessageHandler($bus, $repository, $logger))(new CronProcessMessage($loaded));
    }

    public function testDeletedScheduleIsNotRun(): void
    {
        $repository = $this->createRepository();
        $loaded = $this->createSchedule(42);

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())
            ->method('info')
            ->with('Process schedule has been deleted, the process is not run.', ['process_schedule' => 42, 'process' => 'test.process']);
        $bus = $this->createMock(MessageBusInterface::class);
        $bus->expects(self::never())->method('dispatch');

        (new CronProcessMessageHandler($bus, $repository, $logger))(new CronProcessMessage($loaded));
    }

    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    /**
     * A real repository (the class is final) on an empty database of the test application, storing the given
     * schedules. The entity manager is cleared: the handler reads them again.
     */
    private function createRepository(ProcessSchedule ...$schedules): ProcessScheduleRepository
    {
        self::bootKernel(['debug' => false]);
        /** @var EntityManagerInterface $entityManager */
        $entityManager = static::getContainer()->get('doctrine.orm.entity_manager');
        DatabaseSchema::recreate($entityManager);
        foreach ($schedules as $schedule) {
            $entityManager->persist($schedule);
        }
        $entityManager->flush();
        $entityManager->clear();

        return new ProcessScheduleRepository($entityManager);
    }

    /**
     * @param int|null $id the id of a schedule loaded by the scheduler worker, null for a new schedule
     */
    private function createSchedule(?int $id, ?string $input = null): ProcessSchedule
    {
        $schedule = (new ProcessSchedule())
            ->setProcess('test.process')
            ->setType(ProcessScheduleType::CRON)
            ->setExpression('* * * * *')
            ->setInput($input);
        if (null !== $id) {
            (new \ReflectionProperty(ProcessSchedule::class, 'id'))->setValue($schedule, $id);
        }

        return $schedule;
    }
}
