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

namespace CleverAge\UiProcessBundle\Tests\Security;

use CleverAge\ProcessBundle\Configuration\ProcessConfiguration;
use CleverAge\ProcessBundle\Registry\ProcessConfigurationRegistryInterface;
use CleverAge\UiProcessBundle\Entity\LogRecord;
use CleverAge\UiProcessBundle\Entity\ProcessExecution;
use CleverAge\UiProcessBundle\Entity\ProcessSchedule;
use CleverAge\UiProcessBundle\Manager\ProcessConfigurationsManager;
use CleverAge\UiProcessBundle\Security\ProcessVoter;
use Monolog\Level;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManager;
use Symfony\Component\Security\Core\Authorization\Voter\RoleHierarchyVoter;
use Symfony\Component\Security\Core\Authorization\Voter\RoleVoter;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;
use Symfony\Component\Security\Core\Role\RoleHierarchy;
use Symfony\Component\Security\Core\User\InMemoryUser;

#[CoversClass(ProcessVoter::class)]
#[UsesClass(ProcessConfigurationsManager::class)]
#[UsesClass(ProcessExecution::class)]
#[UsesClass(LogRecord::class)]
#[UsesClass(ProcessSchedule::class)]
class ProcessVoterTest extends TestCase
{
    private const array PERMISSIONS = [
        [
            'processes' => ['import.*', 'export.products'],
            'view' => ['ROLE_IMPORT'],
            'execute' => ['ROLE_IMPORT_RUN', 'ROLE_OPERATOR'],
            'schedule' => ['ROLE_USER'],
        ],
        // Not applied to "import.*": the first matching rule applies
        ['processes' => ['import.products', 'internal.*'], 'view' => ['ROLE_USER'], 'execute' => [], 'schedule' => []],
    ];

    /**
     * @return iterable<string, array{list<string>, string, string, int}>
     */
    public static function provideVotes(): iterable
    {
        $granted = VoterInterface::ACCESS_GRANTED;
        $denied = VoterInterface::ACCESS_DENIED;

        yield 'no matching rule: every user' => [[], ProcessVoter::EXECUTE, 'demo.other', $granted];
        yield 'no matching rule: view' => [[], ProcessVoter::VIEW, 'demo.other', $granted];
        yield 'pattern, role missing' => [[], ProcessVoter::VIEW, 'import.products', $denied];
        yield 'pattern, role given' => [['ROLE_IMPORT'], ProcessVoter::VIEW, 'import.products', $granted];
        yield 'pattern matches several dots' => [['ROLE_IMPORT'], ProcessVoter::VIEW, 'import.products.daily', $granted];
        yield 'pattern does not match the prefix only' => [[], ProcessVoter::VIEW, 'import', $granted];
        yield 'pattern is anchored' => [[], ProcessVoter::VIEW, 'my.import.products', $granted];
        yield 'exact code' => [[], ProcessVoter::VIEW, 'export.products', $denied];
        yield 'exact code is not a prefix' => [[], ProcessVoter::VIEW, 'export.products2', $granted];
        yield 'one of the roles' => [['ROLE_OPERATOR'], ProcessVoter::EXECUTE, 'import.products', $granted];
        yield 'roles of another attribute' => [['ROLE_IMPORT'], ProcessVoter::EXECUTE, 'import.products', $denied];
        yield 'ROLE_USER in a rule' => [[], ProcessVoter::VIEW, 'internal.purge', $granted];
        yield 'schedule requires the roles of execute' => [[], ProcessVoter::SCHEDULE, 'import.products', $denied];
        yield 'schedule with the roles of execute' => [['ROLE_OPERATOR'], ProcessVoter::SCHEDULE, 'import.products', $granted];
        yield 'empty list' => [['ROLE_IMPORT_RUN'], ProcessVoter::EXECUTE, 'internal.purge', $denied];
        yield 'ROLE_ADMIN is always granted' => [['ROLE_ADMIN'], ProcessVoter::EXECUTE, 'internal.purge', $granted];
        yield 'regex characters are literal' => [[], ProcessVoter::VIEW, 'importXproducts', $granted];
    }

    /**
     * @param list<string> $roles
     */
    #[DataProvider('provideVotes')]
    public function testVote(array $roles, string $attribute, string $code, int $expected): void
    {
        self::assertSame($expected, $this->createVoter()->vote($this->createToken($roles), $code, [$attribute]));
    }

    public function testUnsupportedAttributeOrSubject(): void
    {
        $voter = $this->createVoter();
        $token = $this->createToken([]);

        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $voter->vote($token, 'import.products', ['ROLE_IMPORT']));
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $voter->vote($token, new \stdClass(), [ProcessVoter::VIEW]));
        self::assertTrue($voter->supportsAttribute(ProcessVoter::SCHEDULE));
        self::assertFalse($voter->supportsAttribute('ROLE_USER'));
        self::assertTrue($voter->supportsType('string'));
        self::assertTrue($voter->supportsType('null'));
        self::assertTrue($voter->supportsType(ProcessExecution::class));
        self::assertTrue($voter->supportsType(LogRecord::class));
        self::assertTrue($voter->supportsType(ProcessSchedule::class));
        self::assertFalse($voter->supportsType(\stdClass::class));
    }

    /**
     * An execution, a log record or a schedule: the code of its process.
     */
    public function testEntitySubjects(): void
    {
        $voter = $this->createVoter();
        $token = $this->createToken([]);
        $execution = new ProcessExecution('import.products', 'import.log', []);
        $logRecord = new LogRecord(new \Monolog\LogRecord(new \DateTimeImmutable(), 'cleverage_process', Level::Info, 'message'), $execution);
        $schedule = (new ProcessSchedule())->setProcess('import.products');

        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($token, $execution, [ProcessVoter::VIEW]));
        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($token, $logRecord, [ProcessVoter::VIEW]));
        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($token, $schedule, [ProcessVoter::SCHEDULE]));
        self::assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote($this->createToken(['ROLE_IMPORT_RUN']), $schedule, [ProcessVoter::SCHEDULE]));
        self::assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote($this->createToken(['ROLE_IMPORT']), $execution, [ProcessVoter::VIEW]));
    }

    /**
     * Without subject (e.g. the "new" page of the scheduler): granted on one of the public processes at least.
     */
    public function testWithoutSubject(): void
    {
        $voter = $this->createVoter(['import.products', 'internal.purge']);

        self::assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote($this->createToken([]), null, [ProcessVoter::VIEW]));
        self::assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote($this->createToken(['ROLE_IMPORT_RUN']), null, [ProcessVoter::EXECUTE]));
        $vote = new Vote();
        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($this->createToken([]), null, [ProcessVoter::EXECUTE], $vote));
        self::assertSame(['No public process is granted.'], $vote->reasons);
        // The private processes are not considered
        $voter = $this->createVoter(['import.products'], ['internal.purge']);
        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($this->createToken([]), null, [ProcessVoter::EXECUTE]));
    }

    public function testReasonOfADeniedVote(): void
    {
        $vote = new Vote();

        $this->createVoter()->vote($this->createToken([]), 'import.products', [ProcessVoter::EXECUTE], $vote);

        self::assertSame(['The process "import.products" requires one of the roles "ROLE_IMPORT_RUN", "ROLE_OPERATOR" (PROCESS_EXECUTE).'], $vote->reasons);
    }

    public function testWithoutPermissionsEveryUserIsGranted(): void
    {
        $voter = $this->createVoter(permissions: []);

        foreach ([ProcessVoter::VIEW, ProcessVoter::EXECUTE, ProcessVoter::SCHEDULE] as $attribute) {
            self::assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote($this->createToken([]), 'import.products', [$attribute]));
        }
    }

    /**
     * The roles are checked by the access decision manager: the role hierarchy of the application applies, to the
     * roles of the rules and to ROLE_ADMIN.
     */
    public function testRoleHierarchy(): void
    {
        $hierarchy = new RoleHierarchy(['ROLE_IMPORT_MANAGER' => ['ROLE_IMPORT', 'ROLE_IMPORT_RUN'], 'ROLE_SUPER_ADMIN' => ['ROLE_ADMIN']]);
        $voter = $this->createVoter(roleVoter: new RoleHierarchyVoter($hierarchy));

        self::assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote($this->createToken(['ROLE_IMPORT_MANAGER']), 'import.products', [ProcessVoter::VIEW]));
        self::assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote($this->createToken(['ROLE_IMPORT_MANAGER']), 'import.products', [ProcessVoter::EXECUTE]));
        self::assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote($this->createToken(['ROLE_SUPER_ADMIN']), 'internal.purge', [ProcessVoter::EXECUTE]));
        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($this->createToken(['ROLE_IMPORT_MANAGER']), 'internal.purge', [ProcessVoter::EXECUTE]));
    }

    /**
     * @param list<string>                                                                                            $publicCodes
     * @param list<string>                                                                                            $privateCodes
     * @param list<array{processes: list<string>, view: list<string>, execute: list<string>, schedule: list<string>}> $permissions
     */
    private function createVoter(array $publicCodes = [], array $privateCodes = [], array $permissions = self::PERMISSIONS, ?VoterInterface $roleVoter = null): ProcessVoter
    {
        $configurations = [];
        foreach ($publicCodes as $code) {
            $configurations[$code] = new ProcessConfiguration($code, []);
        }
        foreach ($privateCodes as $code) {
            $configurations[$code] = new ProcessConfiguration($code, [], public: false);
        }
        $registry = $this->createStub(ProcessConfigurationRegistryInterface::class);
        $registry->method('getProcessConfigurations')->willReturn($configurations);
        // The voter is one of the voters of its access decision manager (subject without code)
        $voters = new \ArrayObject([$roleVoter ?? new RoleVoter()]);
        $voter = new ProcessVoter(new AccessDecisionManager($voters), new ProcessConfigurationsManager($registry), $permissions);
        $voters->append($voter);

        return $voter;
    }

    /**
     * @param list<string> $roles
     */
    private function createToken(array $roles): UsernamePasswordToken
    {
        // ROLE_USER is always added by the User entity of the bundle
        $roles = array_values(array_unique(['ROLE_USER', ...$roles]));

        return new UsernamePasswordToken(new InMemoryUser('user@example.com', null, $roles), 'main', $roles);
    }
}
