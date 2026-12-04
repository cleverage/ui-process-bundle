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

namespace CleverAge\UiProcessBundle\Tests\App;

use CleverAge\ProcessBundle\CleverAgeProcessBundle;
use CleverAge\UiProcessBundle\CleverAgeUiProcessBundle;
use Composer\InstalledVersions;
use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Doctrine\Bundle\MigrationsBundle\DoctrineMigrationsBundle;
use EasyCorp\Bundle\EasyAdminBundle\EasyAdminBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\MonologBundle\MonologBundle;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Yaml\Yaml;
use Symfony\UX\TwigComponent\TwigComponentBundle;
use Twig\Extra\TwigExtraBundle\TwigExtraBundle;

/**
 * Application used by the functional tests: the bundle with its dependencies, a SQLite database and in-memory
 * Messenger transports, in a temporary directory of its own (per PHP process).
 */
class TestKernel extends Kernel
{
    use MicroKernelTrait;

    private static ?string $runDir = null;

    /**
     * @param array<string, array<mixed>> $config Additional configuration, by extension alias
     */
    public function __construct(string $environment, bool $debug, private readonly array $config = [])
    {
        parent::__construct($environment, $debug);
    }

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new SecurityBundle();
        yield new TwigBundle();
        yield new TwigExtraBundle();
        yield new MonologBundle();
        yield new DoctrineBundle();
        yield new DoctrineMigrationsBundle();
        yield new EasyAdminBundle();
        yield new TwigComponentBundle();
        yield new CleverAgeProcessBundle();
        yield new CleverAgeUiProcessBundle();
    }

    public function getProjectDir(): string
    {
        return __DIR__;
    }

    public function getCacheDir(): string
    {
        $cacheDir = self::getRunDir().'/cache/'.$this->environment;

        // A container of its own for an additional configuration
        return [] === $this->config ? $cacheDir : $cacheDir.'_'.md5(serialize($this->config));
    }

    public function getLogDir(): string
    {
        return self::getRunDir().'/logs';
    }

    protected function configureContainer(\Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator $container): void
    {
        $container->import(__DIR__.'/config/packages.yaml');
        $container->extension('cleverage_process', $this->getProcessConfigurations());
        // Not setting it is deprecated since Symfony 7.3: its default value changes in 8.0
        $container->extension('framework', ['property_info' => ['with_constructor_extractor' => true]]);
        // DoctrineBundle 2 on PHP 8.4+ (lowest dependencies): native lazy objects, as configured by the Symfony recipe,
        // the lazy ghost proxies are deprecated by symfony/var-exporter 7.3 (always native with DoctrineBundle 3)
        if (\PHP_VERSION_ID >= 80400 && str_starts_with(InstalledVersions::getVersion('doctrine/doctrine-bundle') ?? '', '2.')) {
            $container->extension('doctrine', ['orm' => ['enable_native_lazy_objects' => true]]);
        }
        foreach ($this->config as $alias => $config) {
            $container->extension($alias, $config);
        }
    }

    protected function configureRoutes(\Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator $routes): void
    {
        $routes->import(__DIR__.'/config/routes.yaml');
    }

    /**
     * The processes of config/processes.yaml.
     *
     * @return array<string, mixed>
     */
    private function getProcessConfigurations(): array
    {
        /** @var array<string, mixed> $configurations */
        // PARSE_CONSTANT: enum cases given with the "!php/enum" tag
        $configurations = Yaml::parseFile(__DIR__.'/config/processes.yaml', Yaml::PARSE_CONSTANT);

        return $configurations;
    }

    public static function getRunDir(): string
    {
        // Given to a PHP process started by a test, to use the same container and database
        $runDir = getenv('UI_PROCESS_BUNDLE_TESTS_RUN_DIR');

        return self::$runDir ??= \is_string($runDir) && '' !== $runDir ? $runDir : sys_get_temp_dir().'/ui_process_bundle_tests_'.getmypid();
    }
}
