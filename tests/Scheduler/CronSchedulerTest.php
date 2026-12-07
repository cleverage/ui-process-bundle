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

namespace CleverAge\UiProcessBundle\Tests\Scheduler;

use CleverAge\UiProcessBundle\Entity\Enum\ProcessScheduleType;
use CleverAge\UiProcessBundle\Entity\ProcessSchedule;
use CleverAge\UiProcessBundle\Message\CronProcessMessage;
use CleverAge\UiProcessBundle\Repository\ProcessScheduleRepository;
use CleverAge\UiProcessBundle\Scheduler\CronScheduler;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Persisters\Entity\EntityPersister;
use Doctrine\ORM\UnitOfWork;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;
use Symfony\Component\Scheduler\Generator\MessageContext;
use Symfony\Component\Scheduler\Generator\MessageGenerator;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Trigger\CronExpressionTrigger;
use Symfony\Component\Scheduler\Trigger\PeriodicalTrigger;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[CoversClass(CronScheduler::class)]
#[UsesClass(CronProcessMessage::class)]
#[UsesClass(ProcessSchedule::class)]
#[UsesClass(ProcessScheduleRepository::class)]
class CronSchedulerTest extends TestCase
{
    public function testEmptySchedule(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::never())->method(self::anything());

        $scheduler = new CronScheduler($this->createRepository([]), $this->createValidator(), $logger);

        self::assertSame([], $scheduler->getSchedule()->getRecurringMessages());
    }

    public function testCronAndEverySchedules(): void
    {
        $cron = $this->createSchedule(ProcessScheduleType::CRON, '*/5 * * * *');
        $every = $this->createSchedule(ProcessScheduleType::EVERY, '10 seconds');

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::never())->method(self::anything());

        $scheduler = new CronScheduler($this->createRepository([$cron, $every]), $this->createValidator(), $logger);
        $messages = array_values($scheduler->getSchedule()->getRecurringMessages());

        self::assertCount(2, $messages);

        $cronTrigger = $messages[0]->getTrigger();
        self::assertInstanceOf(CronExpressionTrigger::class, $cronTrigger);
        self::assertSame('*/5 * * * *', (string) $cronTrigger);
        self::assertSame($cron, $this->getScheduledMessage($messages[0])->processSchedule);

        self::assertInstanceOf(PeriodicalTrigger::class, $messages[1]->getTrigger());
        self::assertStringContainsString('10 seconds', (string) $messages[1]->getTrigger());
        self::assertSame($every, $this->getScheduledMessage($messages[1])->processSchedule);
    }

    /**
     * Each scheduler_cron worker generates the messages of its schedule: with a lock, only the worker holding it.
     */
    public function testOnlyTheWorkerHoldingTheLockSendsTheMessages(): void
    {
        self::assertSame([3, 3], $this->countMessagesOfTwoWorkers(null), 'Without lock, each worker sends the messages');
        self::assertSame([3, 0], $this->countMessagesOfTwoWorkers(new LockFactory(new InMemoryStore())));
    }

    public function testInvalidSchedulesAreSkipped(): void
    {
        $invalid = $this->createSchedule(ProcessScheduleType::CRON, 'invalid');
        $valid = $this->createSchedule(ProcessScheduleType::EVERY, '1 hour');

        $violations = new ConstraintViolationList([
            new ConstraintViolation('First reason', null, [], $invalid, 'expression', 'invalid'),
            new ConstraintViolation('Second reason', null, [], $invalid, 'process', 'unknown'),
        ]);
        $validator = $this->createMock(ValidatorInterface::class);
        $validator->expects(self::exactly(2))
            ->method('validate')
            ->willReturnCallback(static fn (mixed $value): ConstraintViolationList => $value === $invalid ? $violations : new ConstraintViolationList());

        $logged = [];
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::exactly(2))
            ->method('info')
            ->willReturnCallback(static function (string|\Stringable $message, array $context) use (&$logged): void {
                $logged[] = [(string) $message, $context];
            });

        $scheduler = new CronScheduler($this->createRepository([$invalid, $valid]), $validator, $logger);
        $messages = array_values($scheduler->getSchedule()->getRecurringMessages());

        self::assertSame(
            [
                ['Scheduler configuration is not valid.', ['reason' => 'First reason']],
                ['Scheduler configuration is not valid.', ['reason' => 'Second reason']],
            ],
            $logged
        );
        self::assertCount(1, $messages);
        self::assertSame($valid, $this->getScheduledMessage($messages[0])->processSchedule);
    }

    public function testExceptionsAreLogged(): void
    {
        $persister = $this->createStub(EntityPersister::class);
        $persister->method('loadAll')->willThrowException(new \RuntimeException('Database is not available'));
        $repository = $this->createRepositoryOf($persister);

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('critical')->with('Database is not available');

        $scheduler = new CronScheduler($repository, $this->createValidator(), $logger);

        self::assertSame([], $scheduler->getSchedule()->getRecurringMessages());
    }

    /**
     * "every 0 seconds" is accepted by the validator (strtotime()) but not by PeriodicalTrigger.
     */
    public function testScheduleErrorDoesNotSkipTheNextSchedules(): void
    {
        $first = $this->createSchedule(ProcessScheduleType::CRON, '0 3 * * *');
        $failing = $this->createSchedule(ProcessScheduleType::EVERY, '0 seconds');
        $last = $this->createSchedule(ProcessScheduleType::EVERY, '1 hour');

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())
            ->method('critical')
            ->with(
                'The "$interval" argument must be greater than zero.',
                ['process_schedule' => null, 'process' => 'test.process', 'expression' => '0 seconds']
            );

        $scheduler = new CronScheduler($this->createRepository([$first, $failing, $last]), $this->createValidator(), $logger);
        $messages = array_values($scheduler->getSchedule()->getRecurringMessages());

        self::assertCount(2, $messages);
        self::assertSame($first, $this->getScheduledMessage($messages[0])->processSchedule);
        self::assertSame($last, $this->getScheduledMessage($messages[1])->processSchedule);
    }

    /**
     * The validator itself may fail, e.g. on a "hashed" cron expression.
     */
    public function testValidationErrorDoesNotSkipTheNextSchedules(): void
    {
        $failing = $this->createSchedule(ProcessScheduleType::CRON, '#midnight');
        $last = $this->createSchedule(ProcessScheduleType::EVERY, '1 hour');

        $validator = $this->createStub(ValidatorInterface::class);
        $validator->method('validate')->willReturnCallback(static function (mixed $value) use ($failing): ConstraintViolationList {
            if ($value === $failing) {
                throw new \LogicException('A context must be provided to use "hashed" cron expressions.');
            }

            return new ConstraintViolationList();
        });
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('critical')->with('A context must be provided to use "hashed" cron expressions.');

        $scheduler = new CronScheduler($this->createRepository([$failing, $last]), $validator, $logger);
        $messages = array_values($scheduler->getSchedule()->getRecurringMessages());

        self::assertCount(1, $messages);
        self::assertSame($last, $this->getScheduledMessage($messages[0])->processSchedule);
    }

    /**
     * @param list<ProcessSchedule> $schedules
     */
    private function createRepository(array $schedules): ProcessScheduleRepository
    {
        $persister = $this->createStub(EntityPersister::class);
        $persister->method('loadAll')->willReturnCallback(static function (array $criteria) use ($schedules): array {
            self::assertSame(['enabled' => true], $criteria);

            return $schedules;
        });

        return $this->createRepositoryOf($persister);
    }

    /**
     * A real repository (the class is final), reading the schedules with the given persister.
     */
    private function createRepositoryOf(EntityPersister $persister): ProcessScheduleRepository
    {
        $unitOfWork = $this->createStub(UnitOfWork::class);
        $unitOfWork->method('getEntityPersister')->willReturn($persister);
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('getClassMetadata')->willReturn(new ClassMetadata(ProcessSchedule::class));
        $entityManager->method('getUnitOfWork')->willReturn($unitOfWork);

        return new ProcessScheduleRepository($entityManager);
    }

    private function createValidator(): ValidatorInterface
    {
        $validator = $this->createStub(ValidatorInterface::class);
        $validator->method('validate')->willReturn(new ConstraintViolationList());

        return $validator;
    }

    private function createSchedule(ProcessScheduleType $type, string $expression): ProcessSchedule
    {
        return (new ProcessSchedule())
            ->setProcess('test.process')
            ->setType($type)
            ->setExpression($expression);
    }

    private function getScheduledMessage(RecurringMessage $recurringMessage): CronProcessMessage
    {
        $context = new MessageContext('default', $recurringMessage->getId(), $recurringMessage->getTrigger(), new \DateTimeImmutable());
        $messages = iterator_to_array($recurringMessage->getMessages($context), false);

        self::assertCount(1, $messages);
        self::assertInstanceOf(CronProcessMessage::class, $messages[0]);

        return $messages[0];
    }

    /**
     * Two workers consuming the schedule for 40 seconds, the process being scheduled every 10 seconds.
     *
     * @return array{int, int} the number of messages sent by each worker
     */
    private function countMessagesOfTwoWorkers(?LockFactory $lockFactory): array
    {
        $clock = new MockClock('2026-11-04 12:00:00');
        $schedule = $this->createSchedule(ProcessScheduleType::EVERY, '10 seconds');
        $workers = [];
        foreach ([0, 1] as $worker) {
            $scheduler = new CronScheduler($this->createRepository([$schedule]), $this->createValidator(), $this->createStub(LoggerInterface::class), $lockFactory);
            $workers[$worker] = new MessageGenerator($scheduler, 'cron', $clock);
        }
        $counts = [0, 0];
        for ($second = 0; $second <= 35; $second += 5) {
            foreach ($workers as $worker => $generator) {
                $counts[$worker] += iterator_count($generator->getMessages());
            }
            $clock->sleep(5);
        }

        return $counts;
    }
}
