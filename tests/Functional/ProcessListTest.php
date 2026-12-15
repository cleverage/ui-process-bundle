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

namespace CleverAge\UiProcessBundle\Tests\Functional;

use CleverAge\UiProcessBundle\CacheWarmer\EntitiesCacheWarmer;
use CleverAge\UiProcessBundle\CacheWarmer\LaunchFormsCacheWarmer;
use CleverAge\UiProcessBundle\CleverAgeUiProcessBundle;
use CleverAge\UiProcessBundle\Controller\Admin\LogRecordCrudController;
use CleverAge\UiProcessBundle\Controller\Admin\Process\ListAction;
use CleverAge\UiProcessBundle\Controller\Admin\ProcessDashboardController;
use CleverAge\UiProcessBundle\Controller\Admin\ProcessExecutionCrudController;
use CleverAge\UiProcessBundle\Controller\Admin\ProcessScheduleCrudController;
use CleverAge\UiProcessBundle\Controller\Admin\UserCrudController;
use CleverAge\UiProcessBundle\DependencyInjection\Compiler\CsrfProtectionPass;
use CleverAge\UiProcessBundle\DependencyInjection\Compiler\EntitiesPass;
use CleverAge\UiProcessBundle\DependencyInjection\Compiler\LoginThrottlingPass;
use CleverAge\UiProcessBundle\DependencyInjection\Compiler\MonologFilterLevelPass;
use CleverAge\UiProcessBundle\DependencyInjection\Compiler\UploadedFileSubscriberPass;
use CleverAge\UiProcessBundle\Doctrine\EntityClasses;
use CleverAge\UiProcessBundle\Doctrine\Mapping\OverridableEntitiesDriver;
use CleverAge\UiProcessBundle\Entity\User;
use CleverAge\UiProcessBundle\EventSubscriber\ProcessEventSubscriber;
use CleverAge\UiProcessBundle\Form\LaunchFormOptionsResolver;
use CleverAge\UiProcessBundle\Form\Type\LaunchType;
use CleverAge\UiProcessBundle\Form\Type\ProcessContextType;
use CleverAge\UiProcessBundle\Manager\ProcessConfigurationsManager;
use CleverAge\UiProcessBundle\Manager\ProcessExecutionManager;
use CleverAge\UiProcessBundle\Monolog\Handler\DoctrineProcessHandler;
use CleverAge\UiProcessBundle\Monolog\Handler\ProcessHandler;
use CleverAge\UiProcessBundle\Notifier\NotificationTrigger;
use CleverAge\UiProcessBundle\Repository\ProcessExecutionRepository;
use CleverAge\UiProcessBundle\Repository\ProcessScheduleRepository;
use CleverAge\UiProcessBundle\Security\HttpProcessExecutionAuthenticator;
use CleverAge\UiProcessBundle\Security\ProcessVoter;
use CleverAge\UiProcessBundle\Twig\Extension\LogLevelExtension;
use CleverAge\UiProcessBundle\Twig\Extension\MD5Extension;
use CleverAge\UiProcessBundle\Twig\Extension\ProcessExecutionExtension;
use CleverAge\UiProcessBundle\Twig\Extension\ProcessExtension;
use CleverAge\UiProcessBundle\Twig\Runtime\ProcessExecutionExtensionRuntime;
use CleverAge\UiProcessBundle\Twig\Runtime\ProcessExtensionRuntime;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use Symfony\Component\OptionsResolver\Exception\UndefinedOptionsException;

#[CoversClass(ListAction::class)]
#[CoversClass(ProcessDashboardController::class)]
#[UsesClass(User::class)]
#[UsesClass(ProcessConfigurationsManager::class)]
#[UsesClass(DoctrineProcessHandler::class)]
#[UsesClass(ProcessHandler::class)]
#[UsesClass(ProcessExecutionRepository::class)]
#[UsesClass(HttpProcessExecutionAuthenticator::class)]
#[UsesClass(LogLevelExtension::class)]
#[UsesClass(MD5Extension::class)]
#[UsesClass(ProcessExecutionExtension::class)]
#[UsesClass(ProcessExtension::class)]
#[UsesClass(ProcessExecutionExtensionRuntime::class)]
#[UsesClass(ProcessExtensionRuntime::class)]
#[UsesClass(CleverAgeUiProcessBundle::class)]
#[UsesClass(LaunchFormOptionsResolver::class)]
#[UsesClass(ProcessContextType::class)]
#[UsesClass(LaunchType::class)]
#[UsesClass(LaunchFormsCacheWarmer::class)]
#[UsesClass(CsrfProtectionPass::class)]
#[UsesClass(LoginThrottlingPass::class)]
#[UsesClass(UploadedFileSubscriberPass::class)]
#[UsesClass(MonologFilterLevelPass::class)]
#[UsesClass(LogRecordCrudController::class)]
#[UsesClass(ProcessExecutionCrudController::class)]
#[UsesClass(ProcessScheduleCrudController::class)]
#[UsesClass(UserCrudController::class)]
#[UsesClass(ProcessEventSubscriber::class)]
#[UsesClass(ProcessExecutionManager::class)]
#[UsesClass(NotificationTrigger::class)]
#[UsesClass(EntitiesCacheWarmer::class)]
#[UsesClass(EntitiesPass::class)]
#[UsesClass(EntityClasses::class)]
#[UsesClass(OverridableEntitiesDriver::class)]
#[UsesClass(ProcessScheduleRepository::class)]
#[UsesClass(ProcessVoter::class)]
class ProcessListTest extends FunctionalTestCase
{
    public function testDashboardRedirectsToTheExecutions(): void
    {
        $this->login();

        $this->client->request('GET', '/process');

        self::assertResponseRedirects();
        self::assertStringContainsString('/process/process-execution', (string) $this->client->getResponse()->headers->get('Location'));
    }

    public function testPublicProcessesAreListed(): void
    {
        $this->login();

        $crawler = $this->client->request('GET', '/process?routeName=cleverage_ui_process_list');

        self::assertResponseIsSuccessful();
        $text = $crawler->filter('table')->text();
        self::assertStringContainsString('test.process', $text);
        self::assertStringContainsString('test.form', $text);
        self::assertStringNotContainsString('test.private', $text);
    }

    /**
     * The former route name (e.g. in a bookmarked URL) is removed in 4.0: not found.
     */
    public function testFormerRouteNameIsRemoved(): void
    {
        $this->login();

        $this->client->request('GET', '/process?routeName=process_list');

        self::assertResponseStatusCodeSame(404);
    }

    /**
     * A UI option removed in 4.0 fails with a message naming its replacement.
     */
    public function testRemovedUiOption(): void
    {
        $this->createTestClient(['cleverage_process' => ['configurations' => ['test.removed_ui_option' => [
            'options' => ['ui' => ['ui_launch_mode' => 'form', 'entrypoint_type' => 'file']],
            'tasks' => ['data' => ['task' => 'dummy']],
        ]]]]);
        $this->login();
        $this->client->catchExceptions(false);

        try {
            $this->client->request('GET', '/process?routeName=cleverage_ui_process_list');
            self::fail('A removed UI option is expected to fail.');
        } catch (\Throwable $e) {
            while (!$e instanceof UndefinedOptionsException && $e->getPrevious() instanceof \Throwable) {
                $e = $e->getPrevious();
            }
            self::assertInstanceOf(UndefinedOptionsException::class, $e);
            self::assertSame('The "entrypoint_type" UI option of the process "test.removed_ui_option" was removed in 4.0: use "form.input.type" instead (see UPGRADE.md).', $e->getMessage());
        }
    }

    /**
     * The launch forms of the test application are resolved on cache:warmup (optional warmer).
     */
    public function testLaunchFormsAreCheckedOnCacheWarmup(): void
    {
        $warmer = static::getContainer()->get(LaunchFormsCacheWarmer::class);
        self::assertInstanceOf(LaunchFormsCacheWarmer::class, $warmer);
        self::assertTrue($warmer->isOptional());

        self::assertSame([], $warmer->warmUp(sys_get_temp_dir()));
    }

    public function testUsersMenuIsReservedToAdmins(): void
    {
        $this->login();
        $crawler = $this->client->request('GET', '/process?routeName=cleverage_ui_process_list');
        self::assertStringNotContainsString('User List', $crawler->filter('nav, aside, .sidebar, body')->first()->text());

        $this->client->restart();
        $this->client->disableReboot();
        $this->client->loginUser($this->createUser('admin@example.com', ['ROLE_ADMIN']), 'main');
        $crawler = $this->client->request('GET', '/process?routeName=cleverage_ui_process_list');
        self::assertStringContainsString('User List', $crawler->filter('body')->text());
    }

    public function testUserLocale(): void
    {
        $user = $this->createUser('fr@example.com');
        $user->setLocale('fr');
        $this->getEntityManager()->flush();
        $this->client->loginUser($user, 'main');

        $crawler = $this->client->request('GET', '/process?routeName=cleverage_ui_process_list');

        self::assertResponseIsSuccessful();
        // EasyAdmin labels translated in the user locale
        self::assertStringContainsString('Déconnexion', $crawler->filter('body')->text());
    }

    /**
     * Accessed directly, not through the dashboard: redirected to the dashboard (the template needs the EasyAdmin
     * context, it was a 500).
     */
    public function testDirectAccessRedirectsToTheDashboard(): void
    {
        $this->login();

        $this->client->request('GET', '/process/list');

        self::assertResponseRedirects('/process?routeName=cleverage_ui_process_list');
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
    }
}
