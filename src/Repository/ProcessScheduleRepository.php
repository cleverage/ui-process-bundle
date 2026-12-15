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

use CleverAge\UiProcessBundle\Entity\ProcessSchedule;
use CleverAge\UiProcessBundle\Entity\ProcessScheduleInterface;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Query;

/**
 * @extends EntityRepository<ProcessSchedule>
 *
 * @method ProcessSchedule|null find($id, $lockMode = null, $lockVersion = null)
 * @method ProcessSchedule|null findOneBy(mixed[] $criteria, string[] $orderBy = null)
 * @method ProcessSchedule[]    findAll()
 * @method ProcessSchedule[]    findBy(mixed[] $criteria, string[] $orderBy = null, $limit = null, $offset = null)
 */
final class ProcessScheduleRepository extends EntityRepository
{
    public function __construct(EntityManagerInterface $em)
    {
        // The configured class of the schedules (resolve_target_entities)
        /** @var ClassMetadata<ProcessSchedule> $metadata */
        $metadata = $em->getClassMetadata(ProcessScheduleInterface::class);
        parent::__construct($em, $metadata);
    }

    /**
     * @return list<ProcessSchedule>
     */
    public function findEnabled(): array
    {
        /** @var list<ProcessSchedule> $processSchedules */
        $processSchedules = $this->findBy(['enabled' => true]);

        return $processSchedules;
    }

    /**
     * The distinct processes of the stored schedules.
     *
     * @return list<string>
     */
    public function getProcesses(): array
    {
        /** @var list<string> $processes */
        $processes = $this->createQueryBuilder('ps')
            ->select('DISTINCT ps.process')
            ->where('ps.process IS NOT NULL')
            ->getQuery()
            ->getSingleColumnResult();

        return $processes;
    }

    /**
     * The schedule as currently stored: the scheduler worker keeps the schedules loaded when it started, which may
     * have been updated, disabled or deleted since.
     */
    public function findFresh(int $id): ?ProcessSchedule
    {
        /** @var ProcessSchedule|null $processSchedule */
        $processSchedule = $this->createQueryBuilder('ps')
            ->where('ps.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->setHint(Query::HINT_REFRESH, true)
            ->getOneOrNullResult();

        return $processSchedule;
    }
}
