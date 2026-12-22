<?php

declare(strict_types=1);

namespace Modules\ChannelNotifications\Infrastructure\Channels;

use RuntimeException;

/**
 * A provider refused a test message. Its text is for the screen alone: the log takes the status and
 * the provider's error code, since the text may repeat the recipient's number.
 */
final class RefusedTestMessage extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $status,
        public readonly ?int $errorCode,
    ) {
        parent::__construct($message);
    }
}
