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

namespace CleverAge\UiProcessBundle\Entity;

/**
 * Mapped in config/doctrine/LogRecord.orm.xml. Can be overridden by an entity of the application extending it (option
 * "cleverage_ui_process.entities.log_record.class"): see the "Override the entities" page of the reference.
 */
class LogRecord implements LogRecordInterface
{
    use EncodableContextTrait;

    /** Limits of the context, as in the log file (Monolog NormalizerFormatter) */
    private const int MAX_ITEMS = 1000;
    private const int MAX_DEPTH = 9;
    /** Characters (code points) of a string of the context */
    private const int MAX_STRING_LENGTH = 65536;

    private ?int $id = null;

    public readonly string $channel;

    public readonly int $level;

    public readonly string $message;

    /** @var array<mixed> */
    public readonly array $context;

    public readonly \DateTimeImmutable $createdAt;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function __construct(
        \Monolog\LogRecord $record,
        private readonly ProcessExecution $processExecution,
    ) {
        $this->channel = $this->truncate($record->channel, 64);
        $this->level = $record->level->value;
        $this->message = $this->truncate($record->message, 512);
        $this->context = $this->limit($this->encodableContext($record->context), 1);
        $this->createdAt = $record->datetime;
    }

    /**
     * The limits of the log file (Monolog NormalizerFormatter): at most 1000 items per array, 9 levels deep. An unbounded
     * context (e.g. the output of an aggregator) was stored whole, and over the maximum packet size of the database, it
     * made the insertion of the log records written with it fail. The strings are limited to 65536 characters too (e.g.
     * the content of a file): not by the log file.
     *
     * @param array<mixed> $data
     *
     * @return array<mixed>
     */
    private function limit(array $data, int $depth): array
    {
        $limited = [];
        $count = 0;
        foreach ($data as $key => $value) {
            if (++$count > self::MAX_ITEMS) {
                $limited['...'] = \sprintf('Over %d items (%d total), aborting normalization', self::MAX_ITEMS, \count($data));
                break;
            }
            if ($depth + 1 > self::MAX_DEPTH) {
                $limited[$key] = \sprintf('Over %d levels deep, aborting normalization', self::MAX_DEPTH);
            } else {
                $limited[$key] = match (true) {
                    \is_array($value) => $this->limit($value, $depth + 1),
                    \is_string($value) => $this->limitString($value),
                    default => $value,
                };
            }
        }

        return $limited;
    }

    /**
     * Truncated to MAX_STRING_LENGTH characters, followed by the number of characters of the whole string. Cut on a
     * character: a valid UTF-8 string stays valid.
     */
    private function limitString(string $value): string
    {
        // A string of at most MAX_STRING_LENGTH bytes has at most as many characters: not counted
        if (\strlen($value) <= self::MAX_STRING_LENGTH || ($length = mb_strlen($value, 'UTF-8')) <= self::MAX_STRING_LENGTH) {
            return $value;
        }

        return mb_substr($value, 0, self::MAX_STRING_LENGTH, 'UTF-8').\sprintf(' [...] (over %d characters, %d total, truncated)', self::MAX_STRING_LENGTH, $length);
    }

    /**
     * Invalid UTF-8 sequences replaced (by "?"), NUL characters removed (rejected by PostgreSQL, or the value truncated
     * there), truncated to the length of the column: a number of characters (code points) in the database, not of
     * graphemes (an emoji or a letter with combining marks is a grapheme of several code points).
     */
    private function truncate(string $value, int $length): string
    {
        return mb_substr(str_replace("\0", '', mb_scrub($value, 'UTF-8')), 0, $length, 'UTF-8');
    }

    /**
     * Not named hasContext(): the PropertyAccessor would use it to read the "context" property (e.g. in EasyAdmin).
     */
    public function hasContextInfo(): bool
    {
        return [] !== $this->context;
    }

    public function getProcessExecution(): ProcessExecution
    {
        return $this->processExecution;
    }
}
