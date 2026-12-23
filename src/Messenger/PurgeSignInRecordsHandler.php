<?php

declare(strict_types=1);

namespace Stijnhau\SignInHistoryBundle\Messenger;

use Stijnhau\SignInHistoryBundle\Service\SignInHistory;

final readonly class PurgeSignInRecordsHandler
{
    public function __construct(
        private SignInHistory $history,
    ) {
    }

    public function __invoke(PurgeSignInRecords $message): void
    {
        $this->history->purgeExpired();
    }
}
