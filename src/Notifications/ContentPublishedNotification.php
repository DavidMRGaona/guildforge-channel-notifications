<?php

declare(strict_types=1);

namespace Modules\ChannelNotifications\Notifications;

use App\Application\Services\SiteBrandingServiceInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Modules\ChannelNotifications\Application\Services\ChannelConfigServiceInterface;
use Modules\ChannelNotifications\Domain\Enums\ContentType;
use Modules\ChannelNotifications\Domain\Enums\NotificationChannel;
use Modules\ChannelNotifications\Domain\ValueObjects\NotificationMessage;
use Modules\ChannelNotifications\Infrastructure\Services\AnnouncedAuthorName;
use Modules\ChannelNotifications\Infrastructure\Services\PublishedContent;
use Modules\ChannelNotifications\Infrastructure\Services\TemplateRenderer;

final class ContentPublishedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * Seconds before each new attempt: without a wait the queue uses them all up at once, and a
     * database or a channel that is away for a moment would lose the announcement.
     *
     * @var list<int>
     */
    public array $backoff = [30, 120];

    /**
     * @param  string|null  $contentId  The announced record, asked about again before sending; null
     *                                  when nobody can be asked
     * @param  string|null  $sourceType  Who answers for it when it is another module's: the
     *                                   `sourceType` of the core event that announced it. Null for
     *                                   the core's own models
     */
    public function __construct(
        private readonly NotificationMessage $message,
        private readonly ?string $contentId = null,
        private readonly ?string $sourceType = null,
    ) {}

    public function getMessage(): NotificationMessage
    {
        return $this->message;
    }

    /**
     * @return array<int, class-string>
     */
    public function via(object $notifiable): array
    {
        $config = app(ChannelConfigServiceInterface::class);
        $channels = [];

        foreach (NotificationChannel::cases() as $channel) {
            if ($config->isChannelEnabled($channel)
                && in_array($this->message->contentType, $config->getEnabledContentTypes($channel), true)) {
                $channels[] = $channel->channelClass();
            }
        }

        return $channels;
    }

    /**
     * Asked in the queue, once per channel and attempt, right before sending: content withdrawn
     * or deleted since it was queued is not announced, as its link would lead nowhere. When it
     * cannot be asked this throws: the queue tries again, and nothing is sent once its attempts are
     * over. A job queued by an earlier version has no id or no type (`??` covers the properties such
     * a job leaves uninitialised), and neither has what an earlier version of another module
     * announces: it goes out unchecked.
     */
    public function shouldSend(object $notifiable, string $channel): bool
    {
        $contentId = $this->contentId ?? null;

        return $contentId === null
            || app(PublishedContent::class)->has($this->message->contentType, $contentId, $this->message->contentUrl, $this->sourceType ?? null);
    }

    /**
     * @return array{bot_token: string, chat_id: string, text: string, image_url: ?string}
     */
    public function toTelegram(): array
    {
        $config = app(ChannelConfigServiceInterface::class);
        $credentials = $config->getChannelCredentials(NotificationChannel::Telegram);
        $template = $config->getTemplate(NotificationChannel::Telegram, $this->message->contentType);
        $text = $this->renderTemplate($template, escapeHtml: true);

        return [
            'bot_token' => $credentials['bot_token'],
            'chat_id' => $credentials['chat_id'],
            'text' => $text,
            'image_url' => $this->message->imageUrl,
        ];
    }

    /**
     * @return array{webhook_url: string, title: string, text: string, content_url: string, image_url: ?string}
     */
    public function toDiscord(): array
    {
        $config = app(ChannelConfigServiceInterface::class);
        $credentials = $config->getChannelCredentials(NotificationChannel::Discord);
        $template = $config->getTemplate(NotificationChannel::Discord, $this->message->contentType);
        $text = $this->renderTemplate($template);

        return [
            'webhook_url' => $credentials['webhook_url'],
            'title' => $this->message->title,
            'text' => $text,
            'content_url' => $this->message->contentUrl,
            'image_url' => $this->message->imageUrl,
        ];
    }

    /**
     * @return array{webhook_url: string, title: string, text: string, content_url: string, image_url: ?string}
     */
    public function toSlack(): array
    {
        $config = app(ChannelConfigServiceInterface::class);
        $credentials = $config->getChannelCredentials(NotificationChannel::Slack);
        $template = $config->getTemplate(NotificationChannel::Slack, $this->message->contentType);
        $text = $this->renderTemplate($template);

        return [
            'webhook_url' => $credentials['webhook_url'],
            'title' => $this->message->title,
            'text' => $text,
            'content_url' => $this->message->contentUrl,
            'image_url' => $this->message->imageUrl,
        ];
    }

    /**
     * @return array{access_token: string, phone_number_id: string, recipients: string, webhook_url: string, text: string, image_url: ?string, title: string, content_url: string, content_type: string, guild_name: string}
     */
    public function toWhatsApp(): array
    {
        $config = app(ChannelConfigServiceInterface::class);
        $credentials = $config->getChannelCredentials(NotificationChannel::WhatsApp);
        $template = $config->getTemplate(NotificationChannel::WhatsApp, $this->message->contentType);
        $guildName = app(SiteBrandingServiceInterface::class)->siteName();
        $renderer = app(TemplateRenderer::class);
        $text = $renderer->render($template, $this->messageToSend(), $guildName);

        return [
            'access_token' => $credentials['access_token'],
            'phone_number_id' => $credentials['phone_number_id'],
            'recipients' => $credentials['recipients'],
            'webhook_url' => $credentials['webhook_url'],
            'text' => $text,
            'image_url' => $this->message->imageUrl,
            'title' => $this->message->title,
            'content_url' => $this->message->contentUrl,
            'content_type' => $this->message->contentType->value,
            'guild_name' => $guildName,
        ];
    }

    private function renderTemplate(string $template, bool $escapeHtml = false): string
    {
        $renderer = app(TemplateRenderer::class);
        $guildName = app(SiteBrandingServiceInterface::class)->siteName();

        return $renderer->render($template, $this->messageToSend(), $guildName, $escapeHtml);
    }

    /**
     * The queued message with the article's author, as the account is named now. An article
     * queued by an earlier version has no author id (`??` covers the property such a job leaves
     * uninitialised) but carries a name, which may be of an account deleted since: it goes
     * without one.
     */
    private function messageToSend(): NotificationMessage
    {
        if ($this->message->contentType !== ContentType::Article) {
            return $this->message;
        }

        $authorId = $this->message->authorId ?? null;

        return $this->message->withExtra('author', $authorId === null ? '' : app(AnnouncedAuthorName::class)->of($authorId));
    }
}
