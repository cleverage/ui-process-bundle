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

namespace CleverAge\UiProcessBundle\DependencyInjection\Compiler;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\LogicException;
use Symfony\Component\DependencyInjection\Reference;

/**
 * The logout of the "main" firewall (configured by the bundle, unless "security.configure_firewall" is false) is
 * protected against CSRF ("logout.enable_csrf"): without the CSRF protection of the framework
 * ("framework.csrf_protection: false"), its token manager does not exist. Explain how to fix it, instead of the "The
 * service "security.logout_url_generator" has a dependency on a non-existent service "security.csrf.token_manager""
 * error.
 *
 * @internal
 */
final readonly class CsrfProtectionPass implements CompilerPassInterface
{
    /** Logout listener of the "main" firewall, see Symfony SecurityExtension */
    private const string LOGOUT_LISTENER = 'security.logout_listener.main';
    /** Default "logout.csrf_token_manager" */
    private const string TOKEN_MANAGER = 'security.csrf.token_manager';

    public function process(ContainerBuilder $container): void
    {
        if ($container->has(self::TOKEN_MANAGER) || !$container->hasDefinition(self::LOGOUT_LISTENER)) {
            return;
        }

        foreach ($container->getDefinition(self::LOGOUT_LISTENER)->getArguments() as $argument) {
            if ($argument instanceof Reference && self::TOKEN_MANAGER === (string) $argument) {
                throw new LogicException('The logout of the "main" firewall is protected against CSRF ("logout.enable_csrf"), which requires the CSRF protection, disabled by the "framework.csrf_protection" option: enable it, the UI requires it (login form, logout, forms and actions of its pages).');
            }
        }
    }
}
