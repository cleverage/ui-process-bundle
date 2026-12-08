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

namespace CleverAge\UiProcessBundle\Security;

use CleverAge\UiProcessBundle\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\Pbkdf2PasswordHasher;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;

/**
 * @internal
 */
class HttpProcessExecutionAuthenticator extends AbstractAuthenticator
{
    /**
     * @param class-string<User> $userClass the configured class of the users
     */
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly string $userClass = User::class,
    ) {
    }

    public function supports(Request $request): ?bool
    {
        return 'cleverage_ui_process_http_execute' === $request->attributes->get('_route') && $request->isMethod(Request::METHOD_POST);
    }

    public function authenticate(Request $request): Passport
    {
        if (false === $request->headers->has('Authorization')) {
            throw new CustomUserMessageAuthenticationException('Missing auth token.');
        }
        $token = $request->headers->get('Authorization');
        $token = str_replace('Bearer ', '', $token ?? '');
        $user = $this->entityManager->getRepository($this->userClass)->findOneBy(
            ['token' => (new Pbkdf2PasswordHasher())->hash($token)]
        );
        if (null === $user) {
            throw new CustomUserMessageAuthenticationException('Invalid token.');
        }

        return new SelfValidatingPassport(new UserBadge($user->getEmail() ?? ''));
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        return null;
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): ?Response
    {
        // The message key: some exceptions have no message (e.g. TooManyLoginAttemptsAuthenticationException)
        $data = [
            'message' => strtr($exception->getMessageKey(), $exception->getMessageData()),
        ];

        return new JsonResponse($data, Response::HTTP_UNAUTHORIZED);
    }
}
