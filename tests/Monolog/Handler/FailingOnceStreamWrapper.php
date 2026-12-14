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

/**
 * Stream wrapper whose first write fails with a warning, as a full disk or a lost network share: StreamHandler then
 * closes the stream and writes the record again.
 */
final class FailingOnceStreamWrapper
{
    public const string PROTOCOL = 'cleverage-ui-failing-once';

    public static bool $failed = false;

    /** @var array<string, string> */
    private static array $files = [];

    /** @var resource|null */
    public $context;

    private string $path = '';

    public static function clear(): void
    {
        self::$files = [];
        self::$failed = false;
    }

    public static function getContent(string $path): string
    {
        return self::$files[$path] ?? '';
    }

    public function stream_open(string $path): bool
    {
        $this->path = $path;
        self::$files[$path] ??= '';

        return true;
    }

    public function stream_write(string $data): int
    {
        if (!self::$failed) {
            self::$failed = true;
            // Reported by StreamHandler through its error handler; the data is lost
            trigger_error('write failed', \E_USER_WARNING);

            return \strlen($data);
        }
        self::$files[$this->path] .= $data;

        return \strlen($data);
    }

    public function stream_set_option(): bool
    {
        return false;
    }

    public function url_stat(): false
    {
        return false;
    }
}
