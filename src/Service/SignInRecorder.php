<?php

declare(strict_types=1);

namespace Stijnhau\SignInHistoryBundle\Service;

use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Stijnhau\SignInHistoryBundle\Model\AbstractSignInRecord;
use Stijnhau\SignInHistoryBundle\Model\SignInUserInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Records where users sign in from: on every login (EventListener\SignInListener)
 * and, with the device's fingerprint, once per browser session
 * (Controller\DeviceCheckController). The same user, IP address and device within
 * the dedupe window is one record, so signing in ten times a day from home costs
 * one row, not ten.
 */
final readonly class SignInRecorder
{
    /**
     * @param class-string<AbstractSignInRecord> $recordClass
     */
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
        private string $recordClass,
        private string $dedupeWindow,
    ) {
    }

    public function recordLogin(SignInUserInterface $user, Request $request): void
    {
        $this->record($user, AbstractSignInRecord::SOURCE_LOGIN, $request, null);
    }

    /**
     * @param string $fingerprint SHA-256, in hexadecimal
     */
    public function recordDeviceCheck(SignInUserInterface $user, Request $request, string $fingerprint): void
    {
        $this->record($user, AbstractSignInRecord::SOURCE_DEVICE_CHECK, $request, strtolower($fingerprint));
    }

    private function record(SignInUserInterface $user, string $source, Request $request, ?string $fingerprint): void
    {
        $ip = $request->getClientIp();
        $now = $this->clock->now();
        if (null === $ip || $this->isKnown($user, $ip, $fingerprint, $now->modify('-'.$this->dedupeWindow))) {
            return;
        }

        $this->entityManager->persist(new $this->recordClass($user, $source, $ip, $request->headers->get('User-Agent'), $fingerprint, $now));
        $this->entityManager->flush();
    }

    private function isKnown(SignInUserInterface $user, string $ip, ?string $fingerprint, \DateTimeImmutable $since): bool
    {
        $query = $this->entityManager->createQueryBuilder()
            ->select('r.id')
            ->from($this->recordClass, 'r')
            ->where('r.user = :user')
            ->andWhere('r.ipAddress = :ip')
            ->andWhere('r.createdAt >= :since')
            ->setParameter('user', $user)
            ->setParameter('ip', $ip)
            ->setParameter('since', $since)
            ->setMaxResults(1);

        null === $fingerprint
            ? $query->andWhere('r.fingerprint IS NULL')
            : $query->andWhere('r.fingerprint = :fingerprint')->setParameter('fingerprint', $fingerprint);

        return [] !== $query->getQuery()->getScalarResult();
    }
}
