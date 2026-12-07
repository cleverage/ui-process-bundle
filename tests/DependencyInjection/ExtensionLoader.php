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

namespace CleverAge\UiProcessBundle\Tests\DependencyInjection;

use CleverAge\UiProcessBundle\CleverAgeUiProcessBundle;
use Symfony\Component\Config\Definition\ConfigurationInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\ConfigurationExtensionInterface;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;

/**
 * Loads the extension of the bundle (CleverAgeUiProcessBundle::configure(), prependExtension() and loadExtension())
 * without a kernel.
 */
final class ExtensionLoader
{
    /**
     * @param array<array<string, mixed>> $configs
     */
    public static function load(array $configs, ContainerBuilder $container): void
    {
        self::addKernelParameters($container);
        (new CleverAgeUiProcessBundle())->getContainerExtension()->load($configs, $container);
    }

    public static function prepend(ContainerBuilder $container): void
    {
        self::addKernelParameters($container);
        $extension = (new CleverAgeUiProcessBundle())->getContainerExtension();
        \assert($extension instanceof PrependExtensionInterface);
        $extension->prepend($container);
    }

    public static function getConfiguration(): ConfigurationInterface
    {
        $container = new ContainerBuilder();
        self::addKernelParameters($container);
        $extension = (new CleverAgeUiProcessBundle())->getContainerExtension();
        \assert($extension instanceof ConfigurationExtensionInterface);
        $configuration = $extension->getConfiguration([], $container);
        \assert($configuration instanceof ConfigurationInterface);

        return $configuration;
    }

    /**
     * The extension of an AbstractBundle requires the parameters of the kernel with Symfony 7.4.
     */
    private static function addKernelParameters(ContainerBuilder $container): void
    {
        if (!$container->hasParameter('kernel.environment')) {
            $container->setParameter('kernel.environment', 'test');
        }
        if (!$container->hasParameter('kernel.build_dir')) {
            $container->setParameter('kernel.build_dir', sys_get_temp_dir());
        }
    }
}
