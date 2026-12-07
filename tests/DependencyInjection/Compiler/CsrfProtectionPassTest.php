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

namespace CleverAge\UiProcessBundle\Tests\DependencyInjection\Compiler;

use CleverAge\UiProcessBundle\DependencyInjection\Compiler\CsrfProtectionPass;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\LogicException;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(CsrfProtectionPass::class)]
class CsrfProtectionPassTest extends TestCase
{
    public function testWithoutTheCsrfProtection(): void
    {
        $container = new ContainerBuilder();
        $this->registerLogoutListener($container, csrf: true);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The logout of the "main" firewall is protected against CSRF ("logout.enable_csrf"), which requires the CSRF protection, disabled by the "framework.csrf_protection" option: enable it, the UI requires it (login form, logout, forms and actions of its pages).');

        (new CsrfProtectionPass())->process($container);
    }

    public function testWithTheCsrfProtection(): void
    {
        $container = new ContainerBuilder();
        $container->register('security.csrf.token_manager');
        $this->registerLogoutListener($container, csrf: true);

        (new CsrfProtectionPass())->process($container);

        self::assertTrue($container->hasDefinition('security.logout_listener.main'));
    }

    /**
     * Firewall configured by the application ("security.configure_firewall: false"), without "logout.enable_csrf".
     */
    public function testLogoutWithoutCsrf(): void
    {
        $container = new ContainerBuilder();
        $this->registerLogoutListener($container, csrf: false);

        (new CsrfProtectionPass())->process($container);

        self::assertTrue($container->hasDefinition('security.logout_listener.main'));
    }

    public function testWithoutLogout(): void
    {
        $container = new ContainerBuilder();

        (new CsrfProtectionPass())->process($container);

        self::assertFalse($container->hasDefinition('security.logout_listener.main'));
    }

    /**
     * Logout listener of the "main" firewall, as registered by the SecurityExtension of Symfony.
     */
    private function registerLogoutListener(ContainerBuilder $container, bool $csrf): void
    {
        $listener = $container->setDefinition('security.logout_listener.main', new ChildDefinition('security.logout_listener'))
            ->replaceArgument(2, new Reference('security.event_dispatcher.main'))
            ->replaceArgument(3, ['csrf_parameter' => '_csrf_token', 'csrf_token_id' => 'logout', 'logout_path' => 'cleverage_ui_process_logout']);
        if ($csrf) {
            $listener->addArgument(new Reference('security.csrf.token_manager'));
        }
    }
}
