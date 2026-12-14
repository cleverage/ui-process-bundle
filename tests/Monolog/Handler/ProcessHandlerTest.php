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

namespace CleverAge\UiProcessBundle\Tests\Monolog\Handler;

use CleverAge\UiProcessBundle\Entity\ProcessExecution;
use CleverAge\UiProcessBundle\Manager\ProcessExecutionManager;
use CleverAge\UiProcessBundle\Monolog\Handler\ProcessHandler;
use CleverAge\UiProcessBundle\Repository\ProcessExecutionRepository;
use Composer\InstalledVersions;
use Monolog\Level;
use Monolog\LogRecord;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ProcessHandler::class)]
#[UsesClass(ProcessExecutionManager::class)]
#[UsesClass(ProcessExecution::class)]
class ProcessHandlerTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/'.uniqid('process_handler_test_', true);
        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->directory, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($files as $file) {
            \assert($file instanceof \SplFileInfo);
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($this->directory);
    }

    public function testWarningsAreCountedByDefault(): void
    {
        // Same default as the bundle configuration (logs.report_increment_level)
        [$manager, $execution] = $this->createManager();

        $handler = new ProcessHandler($this->directory, $manager);
        $handler->setFilename('process.log');
        $handler->handle($this->createRecord(Level::Info));
        $handler->handle($this->createRecord(Level::Warning));

        self::assertSame(['Warning' => 1], $execution->getReport());

        self::assertTrue($handler->hasFilename());
        self::assertStringContainsString('warning message', (string) file_get_contents($this->directory.'/process.log'));
    }

    public function testReportIncrementLevel(): void
    {
        [$manager, $execution] = $this->createManager();

        $handler = new ProcessHandler($this->directory, $manager);
        $handler->setReportIncrementLevel('Error');
        $handler->setFilename('process.log');
        $handler->handle($this->createRecord(Level::Warning));
        $handler->handle($this->createRecord(Level::Error));

        self::assertSame(['Error' => 1], $execution->getReport());
    }

    public function testNothingIsWrittenWithoutFilename(): void
    {
        [$manager, $execution] = $this->createManager();

        $handler = new ProcessHandler($this->directory, $manager);
        $handler->handle($this->createRecord(Level::Error));
        $handler->close();

        self::assertFalse($handler->hasFilename());
        self::assertSame([], $execution->getReport());
        self::assertSame([], glob($this->directory.'/*'));
    }

    public function testFilename(): void
    {
        $handler = new ProcessHandler($this->directory, $this->createManager()[0]);
        self::assertNull($handler->getFilename());

        $handler->setFilename('process.log');
        self::assertSame($this->directory.'/process.log', $handler->getFilename());

        // Also called by StreamHandler::write() before writing the record again: the file is kept
        $handler->close();
        self::assertTrue($handler->hasFilename());
        self::assertSame($this->directory.'/process.log', $handler->getFilename());

        $handler->resetFilename();
        self::assertFalse($handler->hasFilename());
        self::assertNull($handler->getFilename());

        // Between two jobs (kernel.reset)
        $handler->setFilename('process.log');
        $handler->reset();
        self::assertFalse($handler->hasFilename());
        self::assertNull($handler->getFilename());
    }

    /**
     * A worker runs several process executions with the same handler: StreamHandler::write() closes the stream at the
     * first record of the next execution (the inode of the previous file differs from the one of the new file, not
     * created yet), then writes the record again. Each execution must get its own file, and its records must be
     * counted once.
     */
    public function testSeveralExecutionsInARow(): void
    {
        $manager = new ProcessExecutionManager($this->createStub(ProcessExecutionRepository::class));
        $handler = new ProcessHandler($this->directory, $manager);

        foreach (['run1', 'run2', 'run3', 'run4'] as $run) {
            $execution = new ProcessExecution('demo.process', $run.'.log');
            $manager->setCurrentProcessExecution($execution);
            $handler->setFilename(\sprintf('demo.process/%s.log', $run)); // ProcessEventSubscriber::onProcessStart()
            $handler->handle($this->createRecord(Level::Warning));
            // A sub-process started now keeps the file of its parent (ProcessEventSubscriber::onProcessStart())
            self::assertTrue($handler->hasFilename());
            $handler->handle($this->createRecord(Level::Info));
            $handler->resetFilename(); // ProcessEventSubscriber::endProcessExecution()
            $manager->unsetProcessExecution('demo.process');

            self::assertSame(['Warning' => 1], $execution->getReport(), $run);
            $lines = file($this->directory.\sprintf('/demo.process/%s.log', $run)) ?: [];
            self::assertCount(2, $lines, $run);
            self::assertStringContainsString('warning message', $lines[0]);
            self::assertStringContainsString('info message', $lines[1]);
        }
        self::assertCount(4, glob($this->directory.'/demo.process/*') ?: []);
    }

    /**
     * StreamHandler::write() closes the stream and writes the record again when a write fails (Monolog 3.8 or later).
     */
    public function testFailedWriteIsWrittenAgainAndCountedOnce(): void
    {
        if (version_compare(InstalledVersions::getVersion('monolog/monolog') ?? '0', '3.8', '<')) {
            self::markTestSkipped('A failed write is written again since Monolog 3.8.');
        }
        stream_wrapper_register(FailingOnceStreamWrapper::PROTOCOL, FailingOnceStreamWrapper::class);
        FailingOnceStreamWrapper::clear();
        try {
            [$manager, $execution] = $this->createManager();
            $handler = new ProcessHandler(FailingOnceStreamWrapper::PROTOCOL.'://logs', $manager);
            $handler->setFilename('process.log');
            $handler->handle($this->createRecord(Level::Warning));
            $handler->handle($this->createRecord(Level::Info));
            $handler->resetFilename();

            self::assertTrue(FailingOnceStreamWrapper::$failed);
            self::assertSame(['Warning' => 1], $execution->getReport());
            $content = FailingOnceStreamWrapper::getContent(FailingOnceStreamWrapper::PROTOCOL.'://logs/process.log');
            self::assertSame(1, substr_count($content, 'warning message'));
            self::assertSame(1, substr_count($content, 'info message'));
        } finally {
            stream_wrapper_unregister(FailingOnceStreamWrapper::PROTOCOL);
        }
    }

    public function testControlCharactersAreEscaped(): void
    {
        $handler = new ProcessHandler($this->directory, $this->createManager()[0]);
        $handler->setFilename('process.log');
        $handler->handle(new LogRecord(
            new \DateTimeImmutable(),
            'cleverage_process',
            Level::Info,
            "red \e[31mcell\e[0m, cleared\r\e[2K, title \e]0;title\x07, tab\tDEL\x7F NUL\x00 CSI \u{9B}2J NEL \u{85} é ✓",
            ['value' => "\e[31m"]
        ));
        $handler->close();

        $line = (string) file_get_contents($this->directory.'/process.log');
        self::assertStringContainsString(
            'red \x1B[31mcell\x1B[0m, cleared \x1B[2K, title \x1B]0;title\x07, tab'."\t".'DEL\x7F NUL\x00 CSI \u{9B}2J NEL \u{85} é ✓',
            $line
        );
        // The carriage return is replaced by a space by the formatter, the context is escaped in JSON
        self::assertStringContainsString('{"value":"\\u001b[31m"}', $line);
        self::assertStringEndsWith("\n", $line);
        self::assertSame(1, substr_count($line, "\n"));
        self::assertDoesNotMatchRegularExpression('/[\x00-\x08\x0B-\x1F\x7F]|\xC2[\x80-\x9F]/', $line);
    }

    /**
     * A real manager (the class is final), with a current process execution receiving the report.
     *
     * @return array{ProcessExecutionManager, ProcessExecution}
     */
    private function createManager(): array
    {
        $execution = new ProcessExecution('demo.process', 'demo.process.log');
        $manager = new ProcessExecutionManager($this->createStub(ProcessExecutionRepository::class));
        $manager->setCurrentProcessExecution($execution);

        return [$manager, $execution];
    }

    private function createRecord(Level $level): LogRecord
    {
        return new LogRecord(new \DateTimeImmutable(), 'cleverage_process', $level, strtolower($level->name).' message');
    }
}
