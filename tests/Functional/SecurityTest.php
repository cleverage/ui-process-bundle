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

use CleverAge\UiProcessBundle\Admin\Field\ContextField;
use CleverAge\UiProcessBundle\Admin\Field\EnumField;
use CleverAge\UiProcessBundle\Admin\Filter\LogProcessFilter;
use CleverAge\UiProcessBundle\Admin\Filter\LogTextFilter;
use CleverAge\UiProcessBundle\Admin\Filter\ProcessExecutionDurationFilter;
use CleverAge\UiProcessBundle\CacheWarmer\EntitiesCacheWarmer;
use CleverAge\UiProcessBundle\CacheWarmer\LaunchFormsCacheWarmer;
use CleverAge\UiProcessBundle\CleverAgeUiProcessBundle;
use CleverAge\UiProcessBundle\Controller\Admin\LogRecordCrudController;
use CleverAge\UiProcessBundle\Controller\Admin\Process\LaunchAction;
use CleverAge\UiProcessBundle\Controller\Admin\Process\ListAction;
use CleverAge\UiProcessBundle\Controller\Admin\ProcessDashboardController;
use CleverAge\UiProcessBundle\Controller\Admin\ProcessExecutionCrudController;
use CleverAge\UiProcessBundle\Controller\Admin\ProcessScheduleCrudController;
use CleverAge\UiProcessBundle\Controller\Admin\Security\LoginController;
use CleverAge\UiProcessBundle\Controller\Admin\Security\LogoutController;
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
use CleverAge\UiProcessBundle\Security\HttpProcessExecutionRequestRateLimiter;
use CleverAge\UiProcessBundle\Security\PeekableHttpProcessExecutionRequestRateLimiter;
use CleverAge\UiProcessBundle\Security\ProcessVoter;
use CleverAge\UiProcessBundle\Twig\Extension\LogLevelExtension;
use CleverAge\UiProcessBundle\Twig\Extension\MD5Extension;
use CleverAge\UiProcessBundle\Twig\Extension\ProcessExecutionExtension;
use CleverAge\UiProcessBundle\Twig\Extension\ProcessExtension;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Every page of the UI requires an authenticated user, except the login page (see also AccessControlTest).
 */
#[CoversClass(LoginController::class)]
#[CoversClass(LogoutController::class)]
#[UsesClass(ContextField::class)]
#[UsesClass(EnumField::class)]
#[UsesClass(LogTextFilter::class)]
#[UsesClass(LogProcessFilter::class)]
#[UsesClass(ProcessExecutionDurationFilter::class)]
#[UsesClass(LogRecordCrudController::class)]
#[UsesClass(ProcessDashboardController::class)]
#[UsesClass(ProcessExecutionCrudController::class)]
#[UsesClass(ProcessScheduleCrudController::class)]
#[UsesClass(LaunchAction::class)]
#[UsesClass(ListAction::class)]
#[UsesClass(UserCrudController::class)]
#[UsesClass(User::class)]
#[UsesClass(ProcessConfigurationsManager::class)]
#[UsesClass(ProcessExecutionRepository::class)]
#[UsesClass(HttpProcessExecutionAuthenticator::class)]
#[UsesClass(LogLevelExtension::class)]
#[UsesClass(MD5Extension::class)]
#[UsesClass(ProcessExecutionExtension::class)]
#[UsesClass(ProcessExtension::class)]
#[UsesClass(CleverAgeUiProcessBundle::class)]
#[UsesClass(LaunchFormOptionsResolver::class)]
#[UsesClass(ProcessContextType::class)]
#[UsesClass(LaunchType::class)]
#[UsesClass(LaunchFormsCacheWarmer::class)]
#[UsesClass(CsrfProtectionPass::class)]
#[UsesClass(LoginThrottlingPass::class)]
#[UsesClass(HttpProcessExecutionRequestRateLimiter::class)]
#[UsesClass(PeekableHttpProcessExecutionRequestRateLimiter::class)]
#[UsesClass(UploadedFileSubscriberPass::class)]
#[UsesClass(MonologFilterLevelPass::class)]
#[UsesClass(ProcessEventSubscriber::class)]
#[UsesClass(DoctrineProcessHandler::class)]
#[UsesClass(ProcessHandler::class)]
#[UsesClass(ProcessExecutionManager::class)]
#[UsesClass(NotificationTrigger::class)]
#[UsesClass(EntitiesCacheWarmer::class)]
#[UsesClass(EntitiesPass::class)]
#[UsesClass(EntityClasses::class)]
#[UsesClass(OverridableEntitiesDriver::class)]
#[UsesClass(ProcessScheduleRepository::class)]
#[UsesClass(ProcessVoter::class)]
class SecurityTest extends FunctionalTestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function provideProtectedUrls(): iterable
    {
        yield 'dashboard' => ['/process'];
        yield 'process list' => ['/process?routeName=cleverage_ui_process_list'];
        yield 'process launch' => ['/process?routeName=cleverage_ui_process_launch&process=test.process'];
        yield 'executions' => ['/process/process-execution'];
        yield 'logs' => ['/process/log-record'];
        yield 'scheduler' => ['/process/process-schedule'];
        yield 'new schedule' => ['/process/process-schedule/new'];
        yield 'users' => ['/process/user'];
        yield 'new user' => ['/process/user/new'];
    }

    #[DataProvider('provideProtectedUrls')]
    public function testAnonymousIsRedirectedToLogin(string $url): void
    {
        $this->client->request('GET', $url);

        self::assertResponseRedirects('http://localhost/process/login');
    }

    public function testLogin(): void
    {
        $this->createUser('admin@example.com', ['ROLE_ADMIN'], 'secret');

        $crawler = $this->client->request('GET', '/process/login');
        self::assertResponseIsSuccessful();
        $form = $crawler->filter('form')->form(['_username' => 'admin@example.com', '_password' => 'secret']);
        $this->client->submit($form);

        self::assertResponseRedirects('/process');
        $this->client->followRedirect();
        self::assertResponseRedirects();
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
    }

    /**
     * Application served from a sub-directory: the page displayed after the login is the dashboard of this application.
     */
    public function testLoginTargetPathFromASubDirectory(): void
    {
        $crawler = $this->client->request('GET', '/app/process/login', server: ['SCRIPT_NAME' => '/app/index.php', 'SCRIPT_FILENAME' => '/var/www/public/index.php']);

        self::assertResponseIsSuccessful();
        self::assertSame('/app/process', $crawler->filter('input[name="_target_path"]')->attr('value'));
    }

    public function testLoginWithAnInvalidPassword(): void
    {
        $this->createUser('admin@example.com', ['ROLE_ADMIN'], 'secret');

        $crawler = $this->client->request('GET', '/process/login');
        $form = $crawler->filter('form')->form(['_username' => 'admin@example.com', '_password' => 'invalid']);
        $this->client->submit($form);

        self::assertResponseRedirects('http://localhost/process/login');
        $crawler = $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'Invalid credentials.');
        self::assertSame('admin@example.com', $crawler->filter('#username')->attr('value'));

        $this->client->request('GET', '/process');
        self::assertResponseRedirects('http://localhost/process/login');
    }

    public function testLoginWithAnInvalidCsrfToken(): void
    {
        $this->createUser('admin@example.com', ['ROLE_ADMIN'], 'secret');

        $crawler = $this->client->request('GET', '/process/login');
        self::assertCount(1, $crawler->filter('input[type="hidden"][name="_csrf_token"]'));
        $form = $crawler->filter('form')->form(['_username' => 'admin@example.com', '_password' => 'secret']);
        $form['_csrf_token'] = 'invalid';
        $this->client->submit($form);

        self::assertResponseRedirects('http://localhost/process/login');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'Invalid CSRF token.');
        $this->client->request('GET', '/process');
        self::assertResponseRedirects('http://localhost/process/login');
    }

    public function testLoginWithoutCsrfToken(): void
    {
        $this->createUser('admin@example.com', ['ROLE_ADMIN'], 'secret');

        $this->client->request('POST', '/process/login', ['_username' => 'admin@example.com', '_password' => 'secret']);

        self::assertResponseRedirects('http://localhost/process/login');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'Invalid CSRF token.');
        $this->client->request('GET', '/process');
        self::assertResponseRedirects('http://localhost/process/login');
    }

    /**
     * Without the CSRF protection of the framework, with a firewall configured by the application without CSRF
     * ("security.configure_firewall: false"): the login page is still displayed, without token. The other pages of the
     * UI require the CSRF protection (forms and actions).
     */
    public function testLoginWithoutTheCsrfProtection(): void
    {
        $this->createTestClient([
            'framework' => ['csrf_protection' => false],
            'cleverage_ui_process' => ['security' => ['configure_firewall' => false]],
            'security' => [
                'providers' => [
                    'process_user_provider' => ['entity' => ['class' => User::class, 'property' => 'email']],
                ],
                'firewalls' => [
                    'main' => [
                        'provider' => 'process_user_provider',
                        'form_login' => ['login_path' => 'cleverage_ui_process_login', 'check_path' => 'cleverage_ui_process_login'],
                        'logout' => ['path' => 'cleverage_ui_process_logout', 'target' => 'cleverage_ui_process_login'],
                    ],
                ],
            ],
        ]);
        $this->createUser('admin@example.com', ['ROLE_ADMIN'], 'secret');

        $crawler = $this->client->request('GET', '/process/login');
        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('input[name="_csrf_token"]'));
        $form = $crawler->filter('form')->form(['_username' => 'admin@example.com', '_password' => 'secret']);
        $this->client->submit($form);

        self::assertResponseRedirects('/process');
    }

    public function testLogout(): void
    {
        $this->login();

        // Logout link of the user menu, with the CSRF token
        $crawler = $this->client->request('GET', '/process/process-execution');
        $link = $crawler->filter('a[href^="/process/logout?_csrf_token="]');
        self::assertGreaterThan(0, $link->count());
        $this->client->click($link->first()->link());
        self::assertResponseRedirects('http://localhost/process/login');

        $this->client->request('GET', '/process');
        self::assertResponseRedirects('http://localhost/process/login');
    }

    public function testLogoutWithoutCsrfToken(): void
    {
        $this->login();

        $this->client->request('GET', '/process/logout');
        self::assertResponseStatusCodeSame(403);

        $this->client->request('GET', '/process/process-execution');
        self::assertResponseIsSuccessful();
    }
}
