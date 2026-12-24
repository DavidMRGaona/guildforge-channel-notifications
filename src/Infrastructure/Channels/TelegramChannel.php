<?php

declare(strict_types=1);

namespace Modules\ChannelNotifications\Infrastructure\Channels;

use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Http;
use Modules\ChannelNotifications\Domain\Enums\NotificationChannel;
use Modules\ChannelNotifications\Notifications\ContentPublishedNotification;

final class TelegramChannel
{
    public function send(object $notifiable, Notification $notification): void
    {
        if (! $notification instanceof ContentPublishedNotification) {
            return;
        }

        $data = $notification->toTelegram();

        if ($data['bot_token'] === '' || $data['chat_id'] === '') {
            return;
        }

        $url = "https://api.telegram.org/bot{$data['bot_token']}";

        try {
            if ($data['image_url'] !== null && $data['image_url'] !== '') {
                $response = Http::timeout(10)->post("{$url}/sendPhoto", [
                    'chat_id' => $data['chat_id'],
                    'photo' => $data['image_url'],
                    'caption' => $data['text'],
                    'parse_mode' => 'HTML',
                ]);
            } else {
                $response = Http::timeout(10)->post("{$url}/sendMessage", [
                    'chat_id' => $data['chat_id'],
                    'text' => $data['text'],
                    'parse_mode' => 'HTML',
                ]);
            }

            if ($response->failed()) {
                FailedDelivery::refused(NotificationChannel::Telegram, $response);
            }
        } catch (\Throwable $e) {
            FailedDelivery::unsent(NotificationChannel::Telegram, $e);
        }
    }
}
