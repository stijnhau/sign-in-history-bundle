<?php

declare(strict_types=1);

namespace Stijnhau\SignInHistoryBundle\Messenger;

/** Deletes records older than the retention period. Dispatch it daily, for example from the app's schedule. */
final readonly class PurgeSignInRecords
{
}
