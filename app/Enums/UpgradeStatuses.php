<?php

namespace App\Enums;

/**
 * The steps of the life of an upgrade of the server: it waits in the queue, runs, and ends well or not.
 */
enum UpgradeStatuses: string
{
    case PENDING = 'pending';
    case RUNNING = 'running';
    case SUCCEEDED = 'succeeded';
    case FAILED = 'failed';

    /**
     * Whether it has not ended yet: only one upgrade can be on the way.
     */
    public function isActive(): bool
    {
        return in_array($this, [self::PENDING, self::RUNNING], true);
    }
}
