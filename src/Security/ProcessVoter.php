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

use CleverAge\UiProcessBundle\Entity\LogRecord;
use CleverAge\UiProcessBundle\Entity\ProcessExecution;
use CleverAge\UiProcessBundle\Entity\ProcessSchedule;
use CleverAge\UiProcessBundle\Manager\ProcessConfigurationsManager;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Permissions on the processes, configured by process code with "cleverage_ui_process.security.permissions": the
 * first rule whose "processes" patterns match the code gives the roles granted each attribute; without a matching
 * rule, ROLE_USER is granted every attribute (every user). ROLE_ADMIN is always granted. A schedule runs its process:
 * PROCESS_SCHEDULE also requires the roles of PROCESS_EXECUTE.
 *
 * The subject is a process code, or an execution, a log record or a schedule (the code of its process). Without
 * subject, the attribute is granted when it is granted on one of the public processes at least (e.g. the "new" page of
 * the scheduler). The roles are checked by the access decision manager: the role hierarchy of the application applies.
 * The application can add its own voters on these attributes.
 *
 * @phpstan-type PermissionRule array{processes: list<string>, view: list<string>, execute: list<string>, schedule: list<string>}
 *
 * @extends Voter<string, string|ProcessExecution|LogRecord|ProcessSchedule|null>
 */
final class ProcessVoter extends Voter
{
    /** See the process in the list, its executions and its logs (with their context) */
    public const string VIEW = 'PROCESS_VIEW';

    /** Launch the process (UI, HTTP API), stop or mark as failed one of its executions */
    public const string EXECUTE = 'PROCESS_EXECUTE';

    /** Create, edit or delete a schedule of the process (also requires the roles of EXECUTE) */
    public const string SCHEDULE = 'PROCESS_SCHEDULE';

    private const array ATTRIBUTES = [self::VIEW, self::EXECUTE, self::SCHEDULE];

    /** Roles of an attribute without matching rule */
    private const array DEFAULT_ROLES = ['ROLE_USER'];

    /** @var array<string, PermissionRule|null> the matching rule (null: none), by process code */
    private array $rulesByCode = [];

    /**
     * @param list<PermissionRule> $permissions
     */
    public function __construct(
        private readonly AccessDecisionManagerInterface $accessDecisionManager,
        private readonly ProcessConfigurationsManager $processConfigurationsManager,
        private readonly array $permissions = [],
    ) {
    }

    #[\Override]
    public function supportsAttribute(string $attribute): bool
    {
        return \in_array($attribute, self::ATTRIBUTES, true);
    }

    #[\Override]
    public function supportsType(string $subjectType): bool
    {
        return \in_array($subjectType, ['string', 'null'], true)
            || is_a($subjectType, ProcessExecution::class, true)
            || is_a($subjectType, LogRecord::class, true)
            || is_a($subjectType, ProcessSchedule::class, true);
    }

    #[\Override]
    protected function supports(string $attribute, mixed $subject): bool
    {
        return $this->supportsAttribute($attribute)
            && (null === $subject || \is_string($subject) || $subject instanceof ProcessExecution || $subject instanceof LogRecord || $subject instanceof ProcessSchedule);
    }

    #[\Override]
    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        if ($this->accessDecisionManager->decide($token, ['ROLE_ADMIN'])) {
            return true;
        }
        $code = match (true) {
            $subject instanceof ProcessExecution => $subject->code,
            $subject instanceof LogRecord => $subject->getProcessExecution()->code,
            $subject instanceof ProcessSchedule => $subject->getProcess(),
            default => $subject,
        };
        if (null === $code) {
            // Through the access decision manager: the voters of the application apply too
            foreach (array_keys($this->processConfigurationsManager->getPublicProcesses()) as $publicCode) {
                if ($this->accessDecisionManager->decide($token, [$attribute], (string) $publicCode)) {
                    return true;
                }
            }
            $vote?->addReason('No public process is granted.');

            return false;
        }
        $rule = $this->getRule($code);
        // A schedule runs its process: the roles to execute it are required too
        $attributes = self::SCHEDULE === $attribute ? [self::SCHEDULE, self::EXECUTE] : [$attribute];
        foreach ($attributes as $required) {
            $roles = null === $rule ? self::DEFAULT_ROLES : $rule[strtolower(substr($required, \strlen('PROCESS_')))];
            if (!$this->hasOneOf($token, $roles)) {
                $vote?->addReason(\sprintf('The process "%s" requires one of the roles "%s" (%s).', $code, implode('", "', $roles), $required));

                return false;
            }
        }

        return true;
    }

    /**
     * @param list<string> $roles
     */
    private function hasOneOf(TokenInterface $token, array $roles): bool
    {
        return array_any($roles, fn ($role) => $this->accessDecisionManager->decide($token, [$role]));
    }

    /**
     * The first rule whose patterns match the code ("*" matches any characters), null when none matches.
     *
     * @return PermissionRule|null
     */
    private function getRule(string $code): ?array
    {
        if (\array_key_exists($code, $this->rulesByCode)) {
            return $this->rulesByCode[$code];
        }
        foreach ($this->permissions as $rule) {
            foreach ($rule['processes'] as $pattern) {
                if (self::matches($pattern, $code)) {
                    return $this->rulesByCode[$code] = $rule;
                }
            }
        }

        return $this->rulesByCode[$code] = null;
    }

    private static function matches(string $pattern, string $code): bool
    {
        $regex = '/^'.str_replace('\*', '.*', preg_quote($pattern, '/')).'$/s';

        return 1 === preg_match($regex, $code);
    }
}
