<?php

declare(strict_types=1);

namespace Modules\ChannelNotifications\Infrastructure\Channels;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Log;
use Modules\ChannelNotifications\Domain\Enums\NotificationChannel;
use Throwable;

/**
 * What the log says of a message that did not go out: the channel and how it failed. Never the address,
 * which carries the bot's token or the webhook's secret, nor the message of an exception, which repeats
 * it, nor the text of the service's answer, which may repeat a phone number.
 */
final class FailedDelivery
{
    /**
     * @param  array<string, bool|int|string>  $details  nothing secret nor about anybody
     */
    public static function refused(NotificationChannel $channel, Response $response, array $details = []): void
    {
        self::refusedWith($channel, $response->status(), self::errorCodeOf($response), $details);
    }

    /**
     * @param  array<string, bool|int|string>  $details  nothing secret nor about anybody
     */
    public static function refusedWith(NotificationChannel $channel, int $status, ?int $errorCode, array $details = []): void
    {
        Log::warning('Channel notifications: the service refused a message', [
            'channel' => $channel->value,
            ...$details,
            'status' => $status,
            'error_code' => $errorCode,
        ]);
    }

    /**
     * @param  array<string, bool|int|string>  $details  nothing secret nor about anybody
     */
    public static function unsent(NotificationChannel $channel, Throwable $exception, array $details = []): void
    {
        Log::error('Channel notifications: a message could not be sent', [
            'channel' => $channel->value,
            ...$details,
            'exception' => $exception::class,
        ]);
    }

    /** The service's own number for the error: Telegram, Discord and Meta each keep it in a place */
    public static function errorCodeOf(Response $response): ?int
    {
        $code = $response->json('error_code') ?? $response->json('code') ?? $response->json('error.code');

        return is_numeric($code) ? (int) $code : null;
    }
}
