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
        array_map(unlink(...), glob($this->directory.'/*') ?: []);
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

        $handler->close();
        self::assertNull($handler->getFilename());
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
