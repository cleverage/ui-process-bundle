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

namespace CleverAge\UiProcessBundle\Controller\Admin\Security;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

/**
 * @internal
 */
class LoginController extends AbstractController
{
    /**
     * @param ?CsrfTokenManagerInterface $csrfTokenManager Null without the CSRF protection of the framework
     *                                                     ("framework.csrf_protection: false", not supported by the
     *                                                     other pages of the UI): the login page is still displayed
     */
    public function __construct(private readonly ?CsrfTokenManagerInterface $csrfTokenManager = null)
    {
    }

    #[Route('/process/login', name: 'cleverage_ui_process_login')]
    public function __invoke(AuthenticationUtils $authenticationUtils): Response
    {
        return $this->render(
            '@CleverAgeUiProcess/admin/login.html.twig',
            [
                'page_title' => 'Login',
                'target_path' => $this->generateUrl('cleverage_ui_process'),
                'error' => $authenticationUtils->getLastAuthenticationError(),
                'last_username' => $authenticationUtils->getLastUsername(),
                // Token id checked by the form_login authenticator (enable_csrf, see
                // CleverAgeUiProcessBundle::configureSecurity()); the template renders the field when it is not null
                'csrf_token_intention' => $this->csrfTokenManager instanceof CsrfTokenManagerInterface ? 'authenticate' : null,
            ]
        );
    }
}
