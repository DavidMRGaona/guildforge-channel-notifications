<?php

declare(strict_types=1);

namespace Modules\ChannelNotifications\Filament\Pages;

use App\Application\Impersonation\Services\ImpersonationContextInterface;
use App\Application\Services\SettingsServiceInterface;
use App\Application\Services\SiteBrandingServiceInterface;
use App\Application\Services\TimezoneServiceInterface;
use App\Filament\Clusters\SettingsCluster;
use App\Filament\Concerns\ChecksPermissions;
use App\Filament\Concerns\HasKnowledgeGuideAction;
use App\Filament\Concerns\ManagesPageSettings;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Http;
use Modules\ChannelNotifications\Domain\Enums\ContentType;
use Modules\ChannelNotifications\Domain\Enums\NotificationChannel;
use Modules\ChannelNotifications\Domain\ValueObjects\NotificationMessage;
use Modules\ChannelNotifications\Infrastructure\Channels\FailedDelivery;
use Modules\ChannelNotifications\Infrastructure\Channels\RefusedTestMessage;
use Modules\ChannelNotifications\Infrastructure\Services\TemplateRenderer;
use Throwable;

/**
 * @property Schema $form
 */
final class NotificationChannelSettings extends Page implements HasForms
{
    use ChecksPermissions;
    use HasKnowledgeGuideAction;
    use InteractsWithForms;
    use ManagesPageSettings;

    /**
     * Permission registered by the module provider ("notifications.manage"),
     * stored by the core with the module prefix.
     */
    public const string MANAGE_PERMISSION = 'channel-notifications:notifications.manage';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-bell-alert';

    protected static ?string $cluster = SettingsCluster::class;

    protected static ?int $navigationSort = 140;

    protected string $view = 'channel-notifications::filament.pages.notification-channel-settings';

    /**
     * @var array<string, mixed>
     */
    public ?array $data = [];

    public static function getNavigationLabel(): string
    {
        return __('channel-notifications::messages.settings.navigation_label');
    }

    public function getTitle(): string
    {
        return __('channel-notifications::messages.settings.title');
    }

    public static function canAccess(): bool
    {
        return self::userCan(self::MANAGE_PERMISSION);
    }

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return array_filter([$this->knowledgeGuideAction('channel-notifications.panel.overview')]);
    }

    /**
     * @return array<string>
     */
    protected function getSettingsKeys(): array
    {
        $keys = [];

        foreach (NotificationChannel::cases() as $channel) {
            $prefix = $channel->settingsPrefix();
            $keys[] = "{$prefix}_enabled";
            $keys[] = "{$prefix}_content_types";

            $keys = array_merge($keys, match ($channel) {
                NotificationChannel::Telegram => ["{$prefix}_bot_token", "{$prefix}_chat_id"],
                NotificationChannel::Discord => ["{$prefix}_webhook_url"],
                NotificationChannel::Slack => ["{$prefix}_webhook_url"],
                NotificationChannel::WhatsApp => ["{$prefix}_access_token", "{$prefix}_phone_number_id", "{$prefix}_recipients", "{$prefix}_webhook_url"],
            });

            foreach (ContentType::cases() as $contentType) {
                $keys[] = "notifications_template_{$channel->value}_{$contentType->value}";
            }
        }

        return $keys;
    }

    /**
     * @return array<string>
     */
    protected function getJsonFields(): array
    {
        return array_map(
            static fn (NotificationChannel $ch): string => $ch->settingsPrefix().'_content_types',
            NotificationChannel::cases(),
        );
    }

    /**
     * @return array<string>
     */
    protected function getImageFields(): array
    {
        return [];
    }

    /**
     * @return array<string>
     */
    protected function getEncryptedFields(): array
    {
        return [
            'notifications_telegram_bot_token',
            'notifications_discord_webhook_url',
            'notifications_slack_webhook_url',
            'notifications_whatsapp_access_token',
            'notifications_whatsapp_webhook_url',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function getDefaultSettings(): array
    {
        $defaults = [];

        foreach (NotificationChannel::cases() as $channel) {
            $prefix = $channel->settingsPrefix();
            $defaults["{$prefix}_enabled"] = false;
            $defaults["{$prefix}_content_types"] = [];

            foreach (ContentType::cases() as $contentType) {
                $defaults["notifications_template_{$channel->value}_{$contentType->value}"] = '';
            }
        }

        return $defaults;
    }

    public function mount(SettingsServiceInterface $settingsService): void
    {
        $this->form->fill($this->loadSettings($settingsService));
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Tabs::make('Channels')
                    ->tabs([
                        $this->buildChannelTab(NotificationChannel::Telegram),
                        $this->buildChannelTab(NotificationChannel::Discord),
                        $this->buildChannelTab(NotificationChannel::Slack),
                        $this->buildChannelTab(NotificationChannel::WhatsApp),
                    ])
                    ->columnSpanFull(),
            ])
            ->statePath('data');
    }

    public function save(SettingsServiceInterface $settingsService): void
    {
        $formData = $this->form->getState();
        $this->saveSettings($settingsService, $formData);

        Notification::make()
            ->title(__('channel-notifications::messages.settings.actions.saved'))
            ->success()
            ->send();
    }

    public function sendTest(string $channelValue, string $contentTypeValue): void
    {
        // The core's safety net undoes the database, not a message posted to an external service:
        // while an administrator impersonates someone, nothing leaves the application (any mode)
        if (app(ImpersonationContextInterface::class)->isActive()) {
            Notification::make()
                ->title(__('channel-notifications::messages.settings.actions.test_impersonating'))
                ->warning()
                ->send();

            return;
        }

        $channel = NotificationChannel::from($channelValue);
        $contentType = ContentType::from($contentTypeValue);
        $prefix = $channel->settingsPrefix();
        $state = $this->form->getState();

        if (($state["{$prefix}_enabled"] ?? false) !== true && $state["{$prefix}_enabled"] !== '1') {
            Notification::make()
                ->title(__('channel-notifications::messages.settings.actions.test_disabled'))
                ->warning()
                ->send();

            return;
        }

        $missing = $this->missingTestFields($channel, $state);

        if ($missing !== []) {
            $messageKey = $channel === NotificationChannel::WhatsApp
                ? 'test_missing_whatsapp'
                : 'test_missing_fields';

            Notification::make()
                ->title(__("channel-notifications::messages.settings.actions.{$messageKey}", ['fields' => implode(', ', $missing)]))
                ->warning()
                ->send();

            return;
        }

        try {
            $this->dispatchTestNotification($channel, $contentType, $state);

            Notification::make()
                ->title(__('channel-notifications::messages.settings.actions.test_success'))
                ->success()
                ->send();
        } catch (RefusedTestMessage $refused) {
            // A provider may repeat the recipient's number in its error text: on screen, never in the log
            FailedDelivery::refusedWith($channel, $refused->status, $refused->errorCode, ['test' => true]);

            Notification::make()
                ->title(__('channel-notifications::messages.settings.actions.test_error', ['error' => $refused->getMessage()]))
                ->danger()
                ->send();
        } catch (Throwable $e) {
            // Not even on screen: the message repeats the address, with the token or the secret the form hides
            FailedDelivery::unsent($channel, $e, ['test' => true]);

            Notification::make()
                ->title(__('channel-notifications::messages.settings.actions.test_failed'))
                ->danger()
                ->send();
        }
    }

    private function buildChannelTab(NotificationChannel $channel): Tab
    {
        $prefix = $channel->settingsPrefix();

        return Tab::make(__("channel-notifications::messages.settings.tabs.{$channel->value}"))
            ->icon($this->getChannelIcon($channel))
            ->schema([
                Toggle::make("{$prefix}_enabled")
                    ->label(__('channel-notifications::messages.settings.fields.enabled'))
                    ->live(),

                Section::make(__('channel-notifications::messages.settings.fields.credentials'))
                    ->schema($this->getCredentialFields($channel))
                    ->visible(fn (Get $get): bool => (bool) $get("{$prefix}_enabled")),

                CheckboxList::make("{$prefix}_content_types")
                    ->label(__('channel-notifications::messages.settings.fields.content_types'))
                    ->helperText(__('channel-notifications::messages.settings.fields.content_types_helper'))
                    ->options(array_combine(
                        array_map(static fn (ContentType $ct): string => $ct->value, ContentType::cases()),
                        array_map(static fn (ContentType $ct): string => $ct->label(), ContentType::cases()),
                    ))
                    ->visible(fn (Get $get): bool => (bool) $get("{$prefix}_enabled")),

                Section::make(__('channel-notifications::messages.settings.fields.templates_section'))
                    ->description(__('channel-notifications::messages.settings.fields.templates_helper'))
                    ->schema($this->getTemplateFields($channel))
                    ->visible(fn (Get $get): bool => (bool) $get("{$prefix}_enabled"))
                    ->collapsed(),

                Actions::make([
                    Action::make("test_{$channel->value}")
                        ->label(__('channel-notifications::messages.settings.actions.test'))
                        ->icon('heroicon-o-paper-airplane')
                        ->color('gray')
                        ->schema([
                            Select::make('content_type')
                                ->label(__('channel-notifications::messages.settings.fields.test_content_type'))
                                ->options(array_combine(
                                    array_map(static fn (ContentType $ct): string => $ct->value, ContentType::cases()),
                                    array_map(static fn (ContentType $ct): string => $ct->label(), ContentType::cases()),
                                ))
                                ->default(ContentType::Event->value)
                                ->required(),
                        ])
                        ->action(fn (array $data) => $this->sendTest($channel->value, $data['content_type'])),
                ])->visible(fn (Get $get): bool => (bool) $get("{$prefix}_enabled")),
            ]);
    }

    /**
     * @return array<Component>
     */
    private function getCredentialFields(NotificationChannel $channel): array
    {
        $prefix = $channel->settingsPrefix();

        return match ($channel) {
            NotificationChannel::Telegram => [
                TextInput::make("{$prefix}_bot_token")
                    ->label(__('channel-notifications::messages.settings.fields.bot_token'))
                    ->helperText(__('channel-notifications::messages.settings.helpers.telegram_bot_token'))
                    ->password()
                    ->revealable(),
                TextInput::make("{$prefix}_chat_id")
                    ->label(__('channel-notifications::messages.settings.fields.chat_id'))
                    ->helperText(__('channel-notifications::messages.settings.helpers.telegram_chat_id')),
            ],
            NotificationChannel::Discord => [
                TextInput::make("{$prefix}_webhook_url")
                    ->label(__('channel-notifications::messages.settings.fields.webhook_url'))
                    ->helperText(__('channel-notifications::messages.settings.helpers.discord_webhook_url'))
                    ->password()
                    ->revealable(),
            ],
            NotificationChannel::Slack => [
                TextInput::make("{$prefix}_webhook_url")
                    ->label(__('channel-notifications::messages.settings.fields.webhook_url'))
                    ->helperText(__('channel-notifications::messages.settings.helpers.slack_webhook_url'))
                    ->password()
                    ->revealable(),
            ],
            NotificationChannel::WhatsApp => [
                TextInput::make("{$prefix}_access_token")
                    ->label(__('channel-notifications::messages.settings.fields.access_token'))
                    ->helperText(__('channel-notifications::messages.settings.helpers.whatsapp_access_token'))
                    ->password()
                    ->revealable(),
                TextInput::make("{$prefix}_phone_number_id")
                    ->label(__('channel-notifications::messages.settings.fields.phone_number_id'))
                    ->helperText(__('channel-notifications::messages.settings.helpers.whatsapp_phone_number_id')),
                Textarea::make("{$prefix}_recipients")
                    ->label(__('channel-notifications::messages.settings.fields.recipients'))
                    ->helperText(__('channel-notifications::messages.settings.helpers.whatsapp_recipients'))
                    ->rows(2),
                TextInput::make("{$prefix}_webhook_url")
                    ->label(__('channel-notifications::messages.settings.fields.whatsapp_webhook_url'))
                    ->helperText(__('channel-notifications::messages.settings.helpers.whatsapp_webhook_url'))
                    ->password()
                    ->revealable(),
            ],
        };
    }

    /**
     * @return array<Textarea>
     */
    private function getTemplateFields(NotificationChannel $channel): array
    {
        $fields = [];

        foreach (ContentType::cases() as $contentType) {
            $key = "notifications_template_{$channel->value}_{$contentType->value}";
            $placeholderText = implode(', ', array_keys($contentType->placeholders()));

            $fields[] = Textarea::make($key)
                ->label(__("channel-notifications::messages.settings.fields.template_{$contentType->value}"))
                ->helperText($placeholderText)
                ->placeholder(
                    __("channel-notifications::messages.defaults.{$channel->value}.{$contentType->value}")
                )
                ->rows(4);
        }

        return $fields;
    }

    private function getChannelIcon(NotificationChannel $channel): string
    {
        return match ($channel) {
            NotificationChannel::Telegram => 'heroicon-o-paper-airplane',
            NotificationChannel::Discord => 'heroicon-o-chat-bubble-left-right',
            NotificationChannel::Slack => 'heroicon-o-hashtag',
            NotificationChannel::WhatsApp => 'heroicon-o-phone',
        };
    }

    /**
     * Labels of the form fields the test needs and the form leaves blank.
     *
     * The test reads the form as it is, saved or not, so this is what the user has to fill in.
     * WhatsApp is satisfied by the webhook alone; without it the API needs all of its data.
     *
     * @param  array<string, mixed>  $state
     * @return list<string>
     */
    private function missingTestFields(NotificationChannel $channel, array $state): array
    {
        $prefix = $channel->settingsPrefix();
        $filled = static fn (string $key): bool => trim((string) ($state[$key] ?? '')) !== '';

        $required = match ($channel) {
            NotificationChannel::Telegram => [
                "{$prefix}_bot_token" => 'bot_token',
                "{$prefix}_chat_id" => 'chat_id',
            ],
            NotificationChannel::Discord, NotificationChannel::Slack => [
                "{$prefix}_webhook_url" => 'webhook_url',
            ],
            NotificationChannel::WhatsApp => [
                "{$prefix}_recipients" => 'recipients',
                "{$prefix}_access_token" => 'access_token',
                "{$prefix}_phone_number_id" => 'phone_number_id',
            ],
        };

        if ($channel === NotificationChannel::WhatsApp && $filled("{$prefix}_webhook_url")) {
            return [];
        }

        $missing = [];

        foreach ($required as $key => $field) {
            $value = (string) ($state[$key] ?? '');

            // Recipients are a comma-separated list: only separators count as empty
            if ($field === 'recipients') {
                $value = trim(str_replace(',', '', $value));
            }

            if (trim($value) === '') {
                $missing[] = (string) __("channel-notifications::messages.settings.fields.{$field}");
            }
        }

        return $missing;
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function dispatchTestNotification(NotificationChannel $channel, ContentType $contentType, array $state): void
    {
        $guildName = app(SiteBrandingServiceInterface::class)->siteName();

        $message = $this->getTestMessage($contentType);
        $template = $this->getTemplateFromState($state, $channel, $contentType);

        $renderer = new TemplateRenderer;
        // Telegram parses the message as HTML: its values are escaped, as in the real notification
        $text = $renderer->render($template, $message, $guildName, escapeHtml: $channel === NotificationChannel::Telegram);

        match ($channel) {
            NotificationChannel::Telegram => $this->sendTelegramTest($state, $text),
            NotificationChannel::Discord => $this->sendDiscordTest($state, $text, $message->title),
            NotificationChannel::Slack => $this->sendSlackTest($state, $text, $message->title),
            NotificationChannel::WhatsApp => $this->sendWhatsAppTest($state, $text, $message->title),
        };
    }

    private function getTestMessage(ContentType $contentType): NotificationMessage
    {
        $prefix = "channel-notifications::messages.test.{$contentType->value}";

        $extraData = match ($contentType) {
            ContentType::Event => [
                'date' => __("{$prefix}.date"),
                'end_date' => __("{$prefix}.end_date"),
                'location' => __("{$prefix}.location"),
                'price' => __("{$prefix}.price"),
                'tags' => __("{$prefix}.tags"),
            ],
            ContentType::Article => [
                'author' => __("{$prefix}.author"),
                'tags' => __("{$prefix}.tags"),
            ],
            ContentType::Gallery => [
                'photo_count' => __("{$prefix}.photo_count"),
                'tags' => __("{$prefix}.tags"),
            ],
            ContentType::Survey => [
                'close_date' => __("{$prefix}.close_date"),
                'survey_kind' => __('channel-notifications::messages.surveys.kind.survey'),
            ],
            ContentType::ForumDiscussion => [
                'tags' => __("{$prefix}.tags"),
            ],
        };

        return new NotificationMessage(
            title: __("{$prefix}.title"),
            excerpt: __("{$prefix}.excerpt"),
            imageUrl: null,
            contentUrl: url('/'),
            contentType: $contentType,
            extraData: $extraData,
        );
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function getTemplateFromState(array $state, NotificationChannel $channel, ContentType $contentType): string
    {
        $key = "notifications_template_{$channel->value}_{$contentType->value}";
        $template = trim((string) ($state[$key] ?? ''));

        if ($template === '') {
            return __("channel-notifications::messages.defaults.{$channel->value}.{$contentType->value}");
        }

        return $template;
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function sendTelegramTest(array $state, string $text): void
    {
        $token = $state['notifications_telegram_bot_token'] ?? '';
        $chatId = $state['notifications_telegram_chat_id'] ?? '';

        $response = Http::timeout(10)->post("https://api.telegram.org/bot{$token}/sendMessage", [
            'chat_id' => $chatId,
            'text' => $text,
            'parse_mode' => 'HTML',
        ]);

        if ($response->failed()) {
            throw RefusedTestMessage::from($response, $response->json('description'));
        }
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function sendDiscordTest(array $state, string $text, string $title): void
    {
        $webhookUrl = $state['notifications_discord_webhook_url'] ?? '';

        $response = Http::timeout(10)->post($webhookUrl, [
            'embeds' => [[
                'title' => $title,
                'description' => $text,
                'color' => 0xD97706,
            ]],
        ]);

        if ($response->failed()) {
            throw RefusedTestMessage::from($response);
        }
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function sendSlackTest(array $state, string $text, string $title): void
    {
        $webhookUrl = $state['notifications_slack_webhook_url'] ?? '';

        $response = Http::timeout(10)->post($webhookUrl, [
            'blocks' => [
                ['type' => 'header', 'text' => ['type' => 'plain_text', 'text' => $title]],
                ['type' => 'section', 'text' => ['type' => 'mrkdwn', 'text' => $text]],
            ],
        ]);

        if ($response->failed()) {
            throw RefusedTestMessage::from($response);
        }
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function sendWhatsAppTest(array $state, string $text, string $title): void
    {
        $token = $state['notifications_whatsapp_access_token'] ?? '';
        $phoneId = $state['notifications_whatsapp_phone_number_id'] ?? '';
        $recipientsRaw = $state['notifications_whatsapp_recipients'] ?? '';
        $webhookUrl = $state['notifications_whatsapp_webhook_url'] ?? '';

        $recipients = array_values(array_filter(
            array_map(trim(...), explode(',', $recipientsRaw)),
            static fn (string $r): bool => $r !== '',
        ));

        $firstRecipient = $recipients[0] ?? '';

        if ($firstRecipient !== '' && $token !== '' && $phoneId !== '') {
            $response = Http::timeout(10)
                ->withToken($token)
                ->post("https://graph.facebook.com/v21.0/{$phoneId}/messages", [
                    'messaging_product' => 'whatsapp',
                    'to' => $firstRecipient,
                    'type' => 'text',
                    'text' => ['body' => $text],
                ]);

            if ($response->failed()) {
                throw RefusedTestMessage::from($response, $response->json('error.message'));
            }
        }

        if ($webhookUrl !== '') {
            $response = Http::timeout(10)->post($webhookUrl, [
                'channel' => 'whatsapp',
                'timestamp' => app(TimezoneServiceInterface::class)->iso(now()),
                'message' => ['text' => $text, 'image_url' => null],
                'metadata' => [
                    'content_type' => 'test',
                    'title' => $title,
                    'content_url' => url('/'),
                    'guild_name' => app(SiteBrandingServiceInterface::class)->siteName(),
                ],
            ]);

            if ($response->failed()) {
                throw RefusedTestMessage::from($response, "Webhook HTTP {$response->status()}");
            }
        }
    }
}
