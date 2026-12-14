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

namespace CleverAge\UiProcessBundle\EventSubscriber;

use CleverAge\ProcessBundle\Event\ProcessEvent;
use CleverAge\ProcessBundle\Exception\ProcessStoppedException;
use CleverAge\UiProcessBundle\Entity\Enum\ProcessExecutionStatus;
use CleverAge\UiProcessBundle\Entity\ProcessExecution;
use CleverAge\UiProcessBundle\Event\ProcessExecutionEndedEvent;
use CleverAge\UiProcessBundle\Manager\ProcessExecutionManager;
use CleverAge\UiProcessBundle\Monolog\Handler\DoctrineProcessHandler;
use CleverAge\UiProcessBundle\Monolog\Handler\ProcessHandler;
use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * @internal
 */
final readonly class ProcessEventSubscriber
{
    /**
     * @param class-string<ProcessExecution> $processExecutionClass the configured class of the process executions
     */
    public function __construct(
        private ProcessHandler $processHandler,
        private DoctrineProcessHandler $doctrineProcessHandler,
        private ProcessExecutionManager $processExecutionManager,
        private ?EventDispatcherInterface $eventDispatcher = null,
        private string $processExecutionClass = ProcessExecution::class,
    ) {
    }

    public function onProcessStart(ProcessEvent $event): void
    {
        if (false === $this->processHandler->hasFilename()) {
            $this->processHandler->setFilename(\sprintf('%s/%s.log', $event->getProcessCode(), Uuid::v4()));
        }
        if (!$this->processExecutionManager->getCurrentProcessExecution() instanceof ProcessExecution) {
            $processExecution = new $this->processExecutionClass(
                $event->getProcessCode(),
                basename((string) $this->processHandler->getFilename()),
                $event->getProcessContext()
            );
            $this->processExecutionManager->setCurrentProcessExecution($processExecution)->save();
        }
    }

    public function success(ProcessEvent $event): void
    {
        if ($event->getProcessCode() === $this->processExecutionManager->getCurrentProcessExecution()?->getCode()) {
            $this->processExecutionManager->getCurrentProcessExecution()->setStatus(
                // Stopped on purpose by a StopTask: ended normally, flagged as stopped
                $event->isProcessStopped() ? ProcessExecutionStatus::Stopped : ProcessExecutionStatus::Finish
            );
            $this->processExecutionManager->getCurrentProcessExecution()->end();
            $this->endProcessExecution($event);
        }
    }

    public function fail(ProcessEvent $event): void
    {
        if ($event->getProcessCode() === $this->processExecutionManager->getCurrentProcessExecution()?->getCode()) {
            $this->processExecutionManager->getCurrentProcessExecution()->setStatus(
                $this->isStopped($event->getProcessError()) ? ProcessExecutionStatus::Stopped : ProcessExecutionStatus::Failed
            );
            $this->processExecutionManager->getCurrentProcessExecution()->end();
            $this->endProcessExecution($event);
        }
    }

    /**
     * Save the ended process execution, then forget it even if the save fails (it would stay the current one, and the
     * next process would be attached to it).
     */
    private function endProcessExecution(ProcessEvent $event): void
    {
        try {
            $this->processExecutionManager->save();
        } finally {
            $this->processExecutionManager->unsetProcessExecution($event->getProcessCode());
            $this->processHandler->resetFilename();
        }
        try {
            $this->dispatchEnded($event);
        } finally {
            // No longer changed: the entity manager of a process running in a loop (without reset of the services)
            // would keep every ended process execution
            $this->processExecutionManager->detachLastProcessExecution();
        }
    }

    /**
     * The process has been stopped on a stop request: a ProcessStoppedException in the chain of the previous
     * exceptions (wrapped in a ProcessFailedException, by each parent process for a sub-process).
     */
    private function isStopped(?\Throwable $error): bool
    {
        for (; $error instanceof \Throwable; $error = $error->getPrevious()) {
            if ($error instanceof ProcessStoppedException) {
                return true;
            }
        }

        return false;
    }

    private function dispatchEnded(ProcessEvent $event): void
    {
        $processExecution = $this->processExecutionManager->getLastProcessExecution();
        if ($processExecution instanceof ProcessExecution) {
            $this->eventDispatcher?->dispatch(new ProcessExecutionEndedEvent($processExecution, $event->getProcessError()));
        }
    }

    /**
     * Only at the end of the process of the current execution: the end of each of its sub-processes (e.g. a
     * ProcessExecutorTask in a loop) wrote the buffered log records, in a transaction of its own.
     */
    public function flushDoctrineLogs(ProcessEvent $event): void
    {
        $currentProcessExecution = $this->processExecutionManager->getCurrentProcessExecution();
        if ($currentProcessExecution instanceof ProcessExecution && $event->getProcessCode() !== $currentProcessExecution->getCode()) {
            return;
        }
        $this->doctrineProcessHandler->flush();
    }
}
