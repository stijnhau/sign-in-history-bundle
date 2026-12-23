<?php

declare(strict_types=1);

namespace Stijnhau\SignInHistoryBundle\Model;

/** Two accounts that signed in from the same IP address or device. */
final readonly class AccountPair
{
    /**
     * @param int $score from the app's own query, see LinkedAccounts::pairs(); 0 without one
     */
    public function __construct(
        public SignInUserInterface $a,
        public SignInUserInterface $b,
        public int $sharedIps,
        public int $sharedDevices,
        public int $score,
    ) {
    }
}
