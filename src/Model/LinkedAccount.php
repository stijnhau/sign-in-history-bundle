<?php

declare(strict_types=1);

namespace Stijnhau\SignInHistoryBundle\Model;

/** Another account that signed in from the same IP address or device. */
final readonly class LinkedAccount
{
    /**
     * @param list<string> $sharedIps
     * @param int          $accountsOnBusiestIp how many accounts use the busiest of $sharedIps; many means a shared network rather than one person. 0 without a shared IP
     */
    public function __construct(
        public SignInUserInterface $user,
        public array $sharedIps,
        public int $sharedDevices,
        public int $accountsOnBusiestIp,
        public \DateTimeImmutable $lastSeen,
    ) {
    }
}
