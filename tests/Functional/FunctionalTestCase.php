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

use CleverAge\UiProcessBundle\Doctrine\EntityClasses;
use CleverAge\UiProcessBundle\Entity\User;
use CleverAge\UiProcessBundle\Message\ProcessExecuteMessage;
use CleverAge\UiProcessBundle\Tests\App\DatabaseSchema;
use CleverAge\UiProcessBundle\Tests\App\TestKernel;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

/**
 * Requests on the test application (see TestKernel), with an empty database created for each test.
 */
abstract class FunctionalTestCase extends WebTestCase
{
    protected KernelBrowser $client;

    protected function setUp(): void
    {
        $this->createTestClient($this->getTestClientConfig());
    }

    /**
     * Additional configuration of the test application created for each test, by extension alias.
     *
     * @return array<string, array<mixed>>
     */
    protected function getTestClientConfig(): array
    {
        return [];
    }

    /**
     * @param array<string, array<mixed>> $config Additional configuration of the test application, by extension alias
     */
    protected function createTestClient(array $config = []): void
    {
        self::ensureKernelShutdown();
        // Without debug: less memory (the whole test suite runs with the default 128M memory_limit)
        $this->client = static::createClient(['debug' => false, 'config' => $config]);
        $this->client->disableReboot();

        $entityManager = $this->getEntityManager();
        DatabaseSchema::recreate($entityManager);
    }

    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    /**
     * @param array{environment?: string, debug?: bool, config?: array<string, array<mixed>>} $options
     */
    protected static function createKernel(array $options = []): KernelInterface
    {
        return new TestKernel($options['environment'] ?? 'test', $options['debug'] ?? true, $options['config'] ?? []);
    }

    protected function getEntityManager(): EntityManagerInterface
    {
        /** @var EntityManagerInterface $entityManager */
        $entityManager = static::getContainer()->get('doctrine.orm.entity_manager');

        return $entityManager;
    }

    /**
     * @param list<string> $roles
     */
    protected function createUser(string $email = 'user@example.com', array $roles = [], string $password = 'password'): User
    {
        /** @var EntityClasses $entityClasses */
        $entityClasses = static::getContainer()->get('cleverage_ui_process.entity_classes');
        // The configured class: the bundle one, or the overriding one of the test application (TestKernel::OVERRIDE_ENTITIES)
        $class = $entityClasses->get(User::class);
        $user = new $class();
        $user->setEmail($email);
        $user->setRoles($roles);
        $user->setPassword($password);
        $this->getEntityManager()->persist($user);
        $this->getEntityManager()->flush();

        return $user;
    }

    /**
     * Messages dispatched to the execute_process transport (in memory in the test application).
     *
     * @return list<ProcessExecuteMessage>
     */
    protected function getDispatchedMessages(): array
    {
        /** @var InMemoryTransport $transport */
        $transport = static::getContainer()->get('messenger.transport.execute_process');

        return array_values(array_map(static function (Envelope $envelope): ProcessExecuteMessage {
            $message = $envelope->getMessage();
            self::assertInstanceOf(ProcessExecuteMessage::class, $message);

            return $message;
        }, $transport->getSent()));
    }

    /**
     * @param list<string> $roles
     */
    protected function login(array $roles = []): User
    {
        $user = $this->createUser('user@example.com', $roles);
        $this->client->loginUser($user, 'main');

        return $user;
    }

    /**
     * Submits the "generateToken" action of the edit page of the user (POST form with a CSRF token), returns the new
     * API token displayed in the flash message.
     */
    protected function generateTokenInTheUi(User $user): string
    {
        $crawler = $this->client->request('GET', '/process/user/'.$user->getId().'/edit');
        $action = $crawler->filter('form[action*="generate-token"][method="POST"]');
        self::assertCount(1, $action);
        // Submitted after a confirmation
        $confirmation = $crawler->filter('form[action*="generate-token"][data-action-confirmation="true"], form[action*="generate-token"] [data-action-confirmation="true"]');
        self::assertCount(1, $confirmation);
        self::assertSame('The current API token of this user will no longer work.', $confirmation->attr('data-action-confirmation-message'));
        $this->client->request('POST', (string) $action->attr('action'));
        self::assertResponseRedirects();
        $location = (string) $this->client->getResponse()->headers->get('Location');
        self::assertStringContainsString('/process/user/'.$user->getId().'/edit', $location);
        // The CSRF token is not kept in the URL of the edit page (history, links of the page)
        self::assertStringNotContainsString('csrfToken', $location);
        $crawler = $this->client->followRedirect();

        return $this->getGeneratedToken($crawler->filter('.alert-success')->text());
    }

    /**
     * Token displayed in the flash message of the "generateToken" action.
     */
    protected function getGeneratedToken(string $flashMessage): string
    {
        if (1 !== preg_match('/New token generated (\w+)/', $flashMessage, $matches)) {
            self::fail('No token in: '.$flashMessage);
        }

        return $matches[1];
    }
}
