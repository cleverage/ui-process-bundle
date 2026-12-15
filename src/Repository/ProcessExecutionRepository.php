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

namespace CleverAge\UiProcessBundle\Repository;

use CleverAge\UiProcessBundle\Entity\LogRecordInterface;
use CleverAge\UiProcessBundle\Entity\ProcessExecution;
use CleverAge\UiProcessBundle\Entity\ProcessExecutionInterface;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends EntityRepository<ProcessExecution>
 *
 * @method ProcessExecution|null find($id, $lockMode = null, $lockVersion = null)
 * @method ProcessExecution|null findOneBy(mixed[] $criteria, string[] $orderBy = null)
 * @method ProcessExecution[]    findAll()
 * @method ProcessExecution[]    findBy(mixed[] $criteria, string[] $orderBy = null, $limit = null, $offset = null)
 */
class ProcessExecutionRepository extends EntityRepository
{
    /**
     * @param string|null $managerName name of the entity manager $em in the registry, reset when it is closed (the default
     *                                 one if null)
     */
    public function __construct(
        EntityManagerInterface $em,
        private readonly ?ManagerRegistry $registry = null,
        private readonly ?string $managerName = null,
    ) {
        // The configured class of the process executions (resolve_target_entities)
        /** @var ClassMetadata<ProcessExecution> $metadata */
        $metadata = $em->getClassMetadata(ProcessExecutionInterface::class);
        parent::__construct($em, $metadata);
    }

    public function save(ProcessExecution $processExecution): void
    {
        $this->getEntityManager()->persist($processExecution);
        $this->getEntityManager()->flush();
    }

    /**
     * Detach the process execution from the entity manager if it manages it: its pending changes are not written.
     */
    public function detach(ProcessExecution $processExecution): void
    {
        if ($this->getEntityManager()->isOpen() && $this->getEntityManager()->contains($processExecution)) {
            $this->getEntityManager()->detach($processExecution);
        }
    }

    /**
     * The process execution managed by the entity manager: the given one, or the persisted one, updated with the state
     * of the given one, when it has been detached (e.g. the entity manager, shared with the process tasks, has been
     * cleared). Persisting a detached process execution would insert it again.
     *
     * A closed entity manager (e.g. closed by Doctrine after an error during a flush of a process task) is reset
     * first: the process execution could not be saved anymore.
     */
    public function getManaged(ProcessExecution $processExecution): ProcessExecution
    {
        if (!$this->getEntityManager()->isOpen()) {
            // Reset in place (lazy service): the services holding the entity manager get an open one
            $this->registry?->resetManager($this->managerName);
        }
        $id = $processExecution->getId();
        if (null === $id || $this->getEntityManager()->contains($processExecution)) {
            return $processExecution;
        }
        $managed = $this->find($id);
        if (!$managed instanceof ProcessExecution) {
            return $processExecution;
        }
        $managed->status = $processExecution->status;
        $managed->endDate = $processExecution->endDate;
        foreach ($processExecution->getReport() as $key => $value) {
            $managed->addReport($key, $value);
        }
        $managed->setContext($processExecution->getContext() ?? []);

        return $managed;
    }

    public function getLastProcessExecution(string $code): ?ProcessExecution
    {
        $qb = $this->createQueryBuilder('pe');
        /** @var ProcessExecution|null $processExecution */
        $processExecution = $qb->select('pe')
            ->where($qb->expr()->eq('pe.code', $qb->expr()->literal($code)))
            ->orderBy('pe.startDate', $this->descending())
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        return $processExecution;
    }

    /**
     * The distinct codes of the stored process executions (indexed column).
     *
     * @return list<string>
     */
    public function getCodes(): array
    {
        /** @var list<string> $codes */
        $codes = $this->createQueryBuilder('pe')
            ->select('DISTINCT pe.code')
            ->getQuery()
            ->getSingleColumnResult();

        return $codes;
    }

    public function hasLogs(ProcessExecution $processExecution): bool
    {
        // The first log record only: counting all of them took seconds for an execution with millions of log records,
        // for each row of the executions list
        $qb = $this->getEntityManager()->createQueryBuilder()
            ->select('lr.id')
            ->from(LogRecordInterface::class, 'lr')
            ->where('lr.processExecution = :processExecution')
            ->setParameter('processExecution', $processExecution->getId())
            ->setMaxResults(1);

        return [] !== $qb->getQuery()->getScalarResult();
    }

    /**
     * doctrine/orm 3.7 deprecates the string sort directions in favor of the \SortDirection enum (PHP 8.6, polyfilled),
     * which the previous versions do not accept (the enum may exist with them, e.g. on PHP 8.6).
     */
    private function descending(): \SortDirection|string
    {
        static $acceptsSortDirection = null;
        $acceptsSortDirection ??= str_contains((string) (new \ReflectionMethod(QueryBuilder::class, 'orderBy'))->getParameters()[1]->getType(), 'SortDirection');

        return $acceptsSortDirection ? \SortDirection::Descending : 'DESC';
    }
}
