<?php

declare(strict_types=1);

namespace Modules\ChannelNotifications\Tests\Feature\Infrastructure\Channels;

use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Modules\ChannelNotifications\Application\Services\ChannelConfigServiceInterface;
use Modules\ChannelNotifications\Domain\Enums\ContentType;
use Modules\ChannelNotifications\Domain\Enums\NotificationChannel;
use Modules\ChannelNotifications\Domain\ValueObjects\NotificationMessage;
use Modules\ChannelNotifications\Notifications\ContentPublishedNotification;
use Modules\ChannelNotifications\Notifications\NotificationTarget;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Modules\ModuleTestCase;

/**
 * The address a message is sent to is what lets anybody post in the channel (#56): the token of the bot
 * or the secret of the webhook is part of it. The log says which channel failed and how, never where.
 */
final class FailedDeliveryLogTest extends ModuleTestCase
{
    private const string SECRET = 'S3cr3t';

    protected ?string $moduleName = 'channel-notifications';

    protected bool $autoEnableModule = true;

    /**
     * @param  array<string, string>  $credentials
     */
    #[DataProvider('channels')]
    public function test_a_connection_that_fails_is_logged_without_the_address(NotificationChannel $channel, array $credentials): void
    {
        // As curl says it: with the whole address
        $logged = $this->loggedWhenSending($channel, $credentials, static fn (Request $request): never => throw new ConnectionException(
            "cURL error 28: Connection timed out for {$request->url()}",
        ));

        $this->assertStringContainsString($channel->value, $logged);
        $this->assertStringContainsString('ConnectionException', $logged);
        $this->assertStringNotContainsString(self::SECRET, $logged);
        $this->assertStringNotContainsString('https:', $logged);
    }

    /**
     * @param  array<string, string>  $credentials
     */
    #[DataProvider('channels')]
    public function test_a_message_the_service_refuses_is_logged_without_its_answer(NotificationChannel $channel, array $credentials): void
    {
        $logged = $this->loggedWhenSending($channel, $credentials, static fn (Request $request) => Http::response(
            ['code' => 10015, 'error_code' => 10015, 'error' => ['code' => 10015], 'message' => "Unknown address {$request->url()}"],
            404,
        ));

        $this->assertStringContainsString($channel->value, $logged);
        $this->assertStringContainsString('"status":404', $logged);
        $this->assertStringContainsString('"error_code":10015', $logged);
        $this->assertStringNotContainsString(self::SECRET, $logged);
        $this->assertStringNotContainsString('Unknown address', $logged);
    }

    /**
     * @return iterable<string, array{NotificationChannel, array<string, string>}>
     */
    public static function channels(): iterable
    {
        yield 'telegram' => [NotificationChannel::Telegram, ['bot_token' => '123:'.self::SECRET, 'chat_id' => '-100456']];
        yield 'discord' => [NotificationChannel::Discord, ['webhook_url' => 'https://discord.test/api/webhooks/1/'.self::SECRET]];
        yield 'slack' => [NotificationChannel::Slack, ['webhook_url' => 'https://hooks.slack.test/services/T/B/'.self::SECRET]];
        yield 'whatsapp through a webhook' => [NotificationChannel::WhatsApp, [
            'access_token' => '', 'phone_number_id' => '', 'recipients' => '',
            'webhook_url' => 'https://bot.test/hook/'.self::SECRET,
        ]];
        yield 'whatsapp through its API' => [NotificationChannel::WhatsApp, [
            'access_token' => self::SECRET, 'phone_number_id' => '1234567890', 'recipients' => '34600000001', 'webhook_url' => '',
        ]];
    }

    /**
     * @param  array<string, string>  $credentials
     * @param  Closure(Request): mixed  $answer
     */
    private function loggedWhenSending(NotificationChannel $channel, array $credentials, Closure $answer): string
    {
        $config = $this->createStub(ChannelConfigServiceInterface::class);
        $config->method('getChannelCredentials')->willReturn($credentials);
        $config->method('getTemplate')->willReturn('{title}');
        $this->app->instance(ChannelConfigServiceInterface::class, $config);

        $logged = [];
        Log::listen(static function (MessageLogged $entry) use (&$logged): void {
            $logged[] = $entry->message.' '.json_encode($entry->context, JSON_UNESCAPED_SLASHES);
        });
        Http::fake($answer);

        $this->app->make($channel->channelClass())->send(new NotificationTarget, new ContentPublishedNotification(new NotificationMessage(
            title: 'Test event',
            excerpt: 'Test description',
            imageUrl: null,
            contentUrl: 'http://localhost/eventos/test',
            contentType: ContentType::Event,
        )));

        $this->assertCount(1, $logged);

        return $logged[0];
    }
}
