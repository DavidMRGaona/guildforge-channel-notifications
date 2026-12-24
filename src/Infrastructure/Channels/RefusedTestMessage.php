<?php

declare(strict_types=1);

namespace Modules\ChannelNotifications\Infrastructure\Channels;

use Illuminate\Http\Client\Response;
use RuntimeException;

/**
 * A provider refused a test message. Its text is for the screen alone: the log takes the status and
 * the provider's error code, since the text may repeat the recipient's number.
 */
final class RefusedTestMessage extends RuntimeException
{
    private function __construct(
        string $message,
        public readonly int $status,
        public readonly ?int $errorCode,
    ) {
        parent::__construct($message);
    }

    /**
     * @param  mixed  $reason  what the provider says, when it says something
     */
    public static function from(Response $response, mixed $reason = null): self
    {
        return new self(
            is_string($reason) && $reason !== '' ? $reason : "HTTP {$response->status()}",
            $response->status(),
            FailedDelivery::errorCodeOf($response),
        );
    }
}
