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

namespace CleverAge\UiProcessBundle\Tests;

use CleverAge\UiProcessBundle\CleverAgeUiProcessBundle;
use CleverAge\UiProcessBundle\DependencyInjection\Compiler\CsrfProtectionPass;
use CleverAge\UiProcessBundle\DependencyInjection\Compiler\LoginThrottlingPass;
use CleverAge\UiProcessBundle\DependencyInjection\Compiler\MonologFilterLevelPass;
use CleverAge\UiProcessBundle\DependencyInjection\Compiler\UploadedFileSubscriberPass;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\LogicException;

#[CoversClass(CleverAgeUiProcessBundle::class)]
#[UsesClass(CsrfProtectionPass::class)]
#[UsesClass(LoginThrottlingPass::class)]
#[UsesClass(UploadedFileSubscriberPass::class)]
#[UsesClass(MonologFilterLevelPass::class)]
class CleverAgeUiProcessBundleTest extends TestCase
{
    public function testPathIsTheBundleRootDirectory(): void
    {
        $bundle = new CleverAgeUiProcessBundle();

        self::assertSame(\dirname(__DIR__), $bundle->getPath());
        self::assertDirectoryExists($bundle->getPath().'/config/services');
        self::assertDirectoryExists($bundle->getPath().'/templates');
    }

    public function testContainerExtension(): void
    {
        $bundle = new CleverAgeUiProcessBundle();
        $extension = $bundle->getContainerExtension();

        self::assertSame('cleverage_ui_process', $extension->getAlias());
        // Built once
        self::assertSame($extension, $bundle->getContainerExtension());
    }

    /**
     * The former root of the configuration is no longer recognized (renamed in v4.0).
     */
    public function testFormerAliasIsNotRegistered(): void
    {
        $container = new ContainerBuilder();
        $container->registerExtension((new CleverAgeUiProcessBundle())->getContainerExtension());

        self::assertTrue($container->hasExtension('cleverage_ui_process'));
        self::assertFalse($container->hasExtension('clever_age_ui_process'));
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Container extension "clever_age_ui_process" is not registered.');
        $container->loadFromExtension('clever_age_ui_process', []);
    }

    public function testLoginThrottlingPassIsRegistered(): void
    {
        $container = new ContainerBuilder();
        (new CleverAgeUiProcessBundle())->build($container);

        $passes = array_filter(
            $container->getCompilerPassConfig()->getPasses(),
            static fn (object $pass): bool => $pass instanceof LoginThrottlingPass,
        );
        self::assertCount(1, $passes);
    }

    public function testUploadedFileSubscriberPassIsRegistered(): void
    {
        $container = new ContainerBuilder();
        (new CleverAgeUiProcessBundle())->build($container);

        $passes = array_filter(
            $container->getCompilerPassConfig()->getPasses(),
            static fn (object $pass): bool => $pass instanceof UploadedFileSubscriberPass,
        );
        self::assertCount(1, $passes);
    }

    public function testMonologFilterLevelPassIsRegistered(): void
    {
        $container = new ContainerBuilder();
        (new CleverAgeUiProcessBundle())->build($container);

        $passes = array_filter(
            $container->getCompilerPassConfig()->getPasses(),
            static fn (object $pass): bool => $pass instanceof MonologFilterLevelPass,
        );
        self::assertCount(1, $passes);
    }
}
