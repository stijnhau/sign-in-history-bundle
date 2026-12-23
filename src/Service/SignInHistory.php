<?php

declare(strict_types=1);

namespace Stijnhau\SignInHistoryBundle\Service;

use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Stijnhau\SignInHistoryBundle\Model\AbstractSignInRecord;
use Stijnhau\SignInHistoryBundle\Model\SignInUserInterface;

/** Reads the records SignInRecorder makes, and deletes them again. */
final readonly class SignInHistory
{
    /**
     * @param class-string<AbstractSignInRecord> $recordClass
     */
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
        private string $recordClass,
        private string $retention,
    ) {
    }

    /**
     * @param int|null $limit null: all of them, for a data export
     *
     * @return list<AbstractSignInRecord> newest first
     */
    public function recentFor(SignInUserInterface $user, ?int $limit = 20): array
    {
        return $this->entityManager->getRepository($this->recordClass)
            ->findBy(['user' => $user], ['createdAt' => 'DESC', 'id' => 'DESC'], $limit);
    }

    /**
     * Deletes everything about one user, for an account that is erased but
     * whose row stays. (Deleting the row deletes its records by itself.)
     *
     * @return int how many records were deleted
     */
    public function forget(SignInUserInterface $user): int
    {
        return $this->entityManager->createQuery(\sprintf('DELETE FROM %s r WHERE r.user = :user', $this->recordClass))
            ->setParameter('user', $user)
            ->execute();
    }

    /**
     * Deletes records older than the retention period.
     *
     * @return int how many records were deleted
     */
    public function purgeExpired(): int
    {
        return $this->entityManager->createQuery(\sprintf('DELETE FROM %s r WHERE r.createdAt < :cutoff', $this->recordClass))
            ->setParameter('cutoff', $this->clock->now()->modify('-'.$this->retention))
            ->execute();
    }
}
