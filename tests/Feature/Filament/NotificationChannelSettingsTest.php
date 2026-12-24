<?php

declare(strict_types=1);

namespace Modules\ChannelNotifications\Tests\Feature\Filament;

use App\Application\Authorization\Services\PermissionRegistryInterface;
use App\Application\Impersonation\Services\ImpersonationContextInterface;
use App\Application\Services\SettingsServiceInterface;
use App\Domain\Impersonation\Enums\ImpersonationMode;
use App\Filament\Clusters\SettingsCluster;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Livewire\Livewire;
use Modules\ChannelNotifications\Domain\Enums\ContentType;
use Modules\ChannelNotifications\Filament\Pages\NotificationChannelSettings;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Authorization\CreatesUsersWithPermissions;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

final class NotificationChannelSettingsTest extends ModuleTestCase
{
    use CreatesUsersWithPermissions;
    use InteractsWithModulePanel;

    protected ?string $moduleName = 'channel-notifications';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registerOnAdminPanel(pages: [NotificationChannelSettings::class]);
        $this->actingAsPanelAdmin();
    }

    public function test_the_page_lives_in_the_settings_cluster_in_its_slot(): void
    {
        $this->assertSame(SettingsCluster::class, NotificationChannelSettings::getCluster());
        $this->assertSame(140, NotificationChannelSettings::getNavigationSort());
        $this->assertSame('Notificaciones a canales', NotificationChannelSettings::getNavigationLabel());
        $this->assertStringStartsWith(
            '/admin/configuracion/',
            (string) parse_url(NotificationChannelSettings::getUrl(), PHP_URL_PATH),
        );
    }

    public function test_the_page_declares_no_navigation_group_of_its_own(): void
    {
        // The cluster entry sits in the core's «Sistema» group, so the page must not name one
        $this->assertNull(NotificationChannelSettings::getNavigationGroup());
    }

    public function test_an_admin_can_access_the_settings_page(): void
    {
        $this->assertTrue(NotificationChannelSettings::canAccess());
        Livewire::test(NotificationChannelSettings::class)->assertOk();
    }

    public function test_a_user_with_the_manage_permission_can_access_the_settings_page(): void
    {
        $this->actingAs($this->editorWithPermissions(['channel-notifications:notifications.manage']));

        $this->assertTrue(NotificationChannelSettings::canAccess());
        Livewire::test(NotificationChannelSettings::class)->assertOk();
    }

    public function test_a_user_with_the_manage_permission_can_save_the_settings(): void
    {
        $this->actingAs($this->editorWithPermissions(['channel-notifications:notifications.manage']));

        Livewire::test(NotificationChannelSettings::class)
            ->fillForm([
                'notifications_telegram_enabled' => true,
                'notifications_telegram_chat_id' => '-100456',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('-100456', app(SettingsServiceInterface::class)->get('notifications_telegram_chat_id'));
    }

    public function test_a_user_with_the_manage_permission_can_send_a_test_notification(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);
        $this->actingAs($this->editorWithPermissions(['channel-notifications:notifications.manage']));

        Livewire::test(NotificationChannelSettings::class)
            ->fillForm([
                'notifications_telegram_enabled' => true,
                'notifications_telegram_bot_token' => 'test-token',
                'notifications_telegram_chat_id' => '-100456',
            ])
            ->call('sendTest', 'telegram', 'event')
            ->assertNotified(__('channel-notifications::messages.settings.actions.test_success'));

        Http::assertSent(static fn (Request $request): bool => $request->url() === 'https://api.telegram.org/bottest-token/sendMessage'
            && $request['chat_id'] === '-100456');
    }

    /**
     * @return array<string, array{string, array<string, mixed>}>
     */
    public static function channelsWithTheirFilledForm(): array
    {
        return [
            'telegram' => ['telegram', [
                'notifications_telegram_enabled' => true,
                'notifications_telegram_bot_token' => 'test-token',
                'notifications_telegram_chat_id' => '-100456',
            ]],
            'discord' => ['discord', [
                'notifications_discord_enabled' => true,
                'notifications_discord_webhook_url' => 'https://discord.test/api/webhooks/1/abc',
            ]],
            'slack' => ['slack', [
                'notifications_slack_enabled' => true,
                'notifications_slack_webhook_url' => 'https://hooks.slack.test/services/T/B/x',
            ]],
            'whatsapp' => ['whatsapp', [
                'notifications_whatsapp_enabled' => true,
                'notifications_whatsapp_access_token' => 'wa-token',
                'notifications_whatsapp_phone_number_id' => '12345',
                'notifications_whatsapp_recipients' => '34612345678',
                'notifications_whatsapp_webhook_url' => 'https://bridge.test/hook',
            ]],
        ];
    }

    /**
     * @param  array<string, mixed>  $form
     */
    #[DataProvider('channelsWithTheirFilledForm')]
    public function test_no_test_message_is_sent_during_an_impersonation(string $channel, array $form): void
    {
        Http::fake();
        $this->bindImpersonationContext(active: true);

        Livewire::test(NotificationChannelSettings::class)
            ->fillForm($form)
            ->call('sendTest', $channel, 'event')
            ->assertNotified(__('channel-notifications::messages.settings.actions.test_impersonating'));

        Http::assertNothingSent();
    }

    public function test_the_impersonation_notice_is_exactly_the_agreed_text(): void
    {
        $this->assertSame(
            'Durante una impersonación no se envían mensajes de prueba.',
            __('channel-notifications::messages.settings.actions.test_impersonating'),
        );
    }

    public function test_the_test_message_is_sent_as_usual_when_no_impersonation_is_active(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);
        $this->bindImpersonationContext(active: false);

        Livewire::test(NotificationChannelSettings::class)
            ->fillForm([
                'notifications_telegram_enabled' => true,
                'notifications_telegram_bot_token' => 'test-token',
                'notifications_telegram_chat_id' => '-100456',
            ])
            ->call('sendTest', 'telegram', 'event')
            ->assertNotified(__('channel-notifications::messages.settings.actions.test_success'));

        Http::assertSentCount(1);
    }

    private function bindImpersonationContext(bool $active): void
    {
        $this->app->instance(ImpersonationContextInterface::class, new readonly class($active) implements ImpersonationContextInterface
        {
            public function __construct(private bool $active) {}

            public function isActive(): bool
            {
                return $this->active;
            }

            public function impersonator(): ?Authenticatable
            {
                return null;
            }

            public function target(): ?Authenticatable
            {
                return null;
            }

            public function mode(): ?ImpersonationMode
            {
                return $this->active ? ImpersonationMode::Simulate : null;
            }
        });
    }

    public function test_the_telegram_test_message_escapes_the_values_for_html(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);
        $this->app->make(SettingsServiceInterface::class)->set('guild_name', 'Dados & Rol');
        $this->actingAs($this->editorWithPermissions(['channel-notifications:notifications.manage']));

        Livewire::test(NotificationChannelSettings::class)
            ->fillForm([
                'notifications_telegram_enabled' => true,
                'notifications_telegram_bot_token' => 'test-token',
                'notifications_telegram_chat_id' => '-100456',
                'notifications_template_telegram_event' => '<b>{guild_name}</b>',
            ])
            ->call('sendTest', 'telegram', 'event')
            ->assertNotified(__('channel-notifications::messages.settings.actions.test_success'));

        Http::assertSent(static fn (Request $request): bool => $request['text'] === '<b>Dados &amp; Rol</b>');
    }

    public function test_a_survey_test_message_can_be_sent(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);
        $this->actingAs($this->editorWithPermissions(['channel-notifications:notifications.manage']));

        Livewire::test(NotificationChannelSettings::class)
            ->fillForm([
                'notifications_telegram_enabled' => true,
                'notifications_telegram_bot_token' => 'test-token',
                'notifications_telegram_chat_id' => '-100456',
                'notifications_telegram_content_types' => [ContentType::Survey->value],
            ])
            ->call('sendTest', 'telegram', 'survey')
            ->assertNotified(__('channel-notifications::messages.settings.actions.test_success'));

        Http::assertSent(static fn (Request $request): bool => str_contains((string) $request['text'], (string) __('channel-notifications::messages.test.survey.title')));
    }

    /**
     * @return array<string, array{string, array<string, mixed>, string}>
     */
    public static function incompleteChannels(): array
    {
        $on = static fn (string $channel): array => ["notifications_{$channel}_enabled" => true];

        return [
            'telegram without token or chat' => ['telegram', $on('telegram'), 'Token del bot, ID del chat'],
            'telegram without chat' => ['telegram', $on('telegram') + ['notifications_telegram_bot_token' => 'tok'], 'ID del chat'],
            'telegram with blank values' => ['telegram', $on('telegram') + ['notifications_telegram_bot_token' => '  ', 'notifications_telegram_chat_id' => ' '], 'Token del bot, ID del chat'],
            'discord without webhook' => ['discord', $on('discord'), 'URL del webhook'],
            'slack without webhook' => ['slack', $on('slack'), 'URL del webhook'],
        ];
    }

    /**
     * @param  array<string, mixed>  $form
     */
    #[DataProvider('incompleteChannels')]
    public function test_the_test_message_names_the_missing_form_fields(string $channel, array $form, string $missing): void
    {
        Http::fake();

        Livewire::test(NotificationChannelSettings::class)
            ->fillForm($form)
            ->call('sendTest', $channel, 'event')
            ->assertNotified(__('channel-notifications::messages.settings.actions.test_missing_fields', ['fields' => $missing]))
            ->assertNotNotified(__('channel-notifications::messages.settings.actions.test_success'));

        Http::assertNothingSent();
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function incompleteWhatsApp(): array
    {
        $on = ['notifications_whatsapp_enabled' => true];

        return [
            'nothing filled in' => [$on, 'Destinatarios, Token de acceso, ID del número de teléfono'],
            'recipients without token or number id' => [$on + ['notifications_whatsapp_recipients' => '34612345678'], 'Token de acceso, ID del número de teléfono'],
            'recipients and token without number id' => [$on + ['notifications_whatsapp_recipients' => '34612345678', 'notifications_whatsapp_access_token' => 'tok'], 'ID del número de teléfono'],
            'only separators as recipients' => [$on + ['notifications_whatsapp_recipients' => ' , ,', 'notifications_whatsapp_access_token' => 'tok', 'notifications_whatsapp_phone_number_id' => '1'], 'Destinatarios'],
        ];
    }

    /**
     * @param  array<string, mixed>  $form
     */
    #[DataProvider('incompleteWhatsApp')]
    public function test_the_whatsapp_test_does_not_pass_without_the_api_data_or_a_webhook(array $form, string $missing): void
    {
        Http::fake();

        Livewire::test(NotificationChannelSettings::class)
            ->fillForm($form)
            ->call('sendTest', 'whatsapp', 'event')
            ->assertNotified(__('channel-notifications::messages.settings.actions.test_missing_whatsapp', ['fields' => $missing]))
            ->assertNotNotified(__('channel-notifications::messages.settings.actions.test_success'));

        Http::assertNothingSent();
    }

    public function test_the_whatsapp_test_goes_through_a_webhook_alone(): void
    {
        Http::fake(['hooks.example.test/*' => Http::response([], 200)]);

        Livewire::test(NotificationChannelSettings::class)
            ->fillForm([
                'notifications_whatsapp_enabled' => true,
                'notifications_whatsapp_webhook_url' => 'https://hooks.example.test/wa',
            ])
            ->call('sendTest', 'whatsapp', 'event')
            ->assertNotified(__('channel-notifications::messages.settings.actions.test_success'));

        Http::assertSentCount(1);
    }

    public function test_the_whatsapp_test_goes_through_the_api_with_all_its_data(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => []], 200)]);

        Livewire::test(NotificationChannelSettings::class)
            ->fillForm([
                'notifications_whatsapp_enabled' => true,
                'notifications_whatsapp_recipients' => '34612345678, 34698765432',
                'notifications_whatsapp_access_token' => 'tok',
                'notifications_whatsapp_phone_number_id' => '555',
            ])
            ->call('sendTest', 'whatsapp', 'event')
            ->assertNotified(__('channel-notifications::messages.settings.actions.test_success'));

        Http::assertSent(static fn (Request $request): bool => $request->url() === 'https://graph.facebook.com/v21.0/555/messages'
            && $request['to'] === '34612345678');
    }

    public function test_a_refused_whatsapp_test_shows_the_text_on_screen_but_never_logs_it(): void
    {
        $logged = [];
        Log::listen(static function (MessageLogged $entry) use (&$logged): void {
            $logged[] = $entry->message.' '.json_encode($entry->context);
        });
        $error = '34612345678 is not an allowed recipient';
        Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['code' => 131030, 'message' => $error]], 400)]);

        Livewire::test(NotificationChannelSettings::class)
            ->fillForm([
                'notifications_whatsapp_enabled' => true,
                'notifications_whatsapp_recipients' => '34612345678',
                'notifications_whatsapp_access_token' => 'tok',
                'notifications_whatsapp_phone_number_id' => '555',
            ])
            ->call('sendTest', 'whatsapp', 'event')
            ->assertNotified(__('channel-notifications::messages.settings.actions.test_error', ['error' => $error]));

        $this->assertCount(1, $logged);
        $this->assertStringContainsString('"status":400', $logged[0]);
        $this->assertStringContainsString('"error_code":131030', $logged[0]);
        $this->assertStringNotContainsString('34612345678', $logged[0]);
    }

    /**
     * The address carries the token or the secret, which the form hides (#56).
     *
     * @param  array<string, mixed>  $form
     */
    #[DataProvider('addressesThatCarryASecret')]
    public function test_a_test_message_that_cannot_be_sent_tells_no_address(string $channel, array $form, bool $isFake): void
    {
        $logged = [];
        Log::listen(static function (MessageLogged $entry) use (&$logged): void {
            $logged[] = $entry->message.' '.json_encode($entry->context);
        });
        Http::preventStrayRequests();
        if ($isFake) {
            Http::fake(static fn (Request $request): never => throw new ConnectionException("cURL error 28: timed out for {$request->url()}"));
        }

        Livewire::test(NotificationChannelSettings::class)
            ->fillForm($form)
            ->call('sendTest', $channel, 'event')
            // The whole notice: nothing of the error is added to it
            ->assertNotified(__('channel-notifications::messages.settings.actions.test_failed'));

        $this->assertCount(1, $logged);
        $this->assertStringContainsString($channel, $logged[0]);
        $this->assertStringContainsString('Exception', $logged[0]);
        $this->assertStringNotContainsString('S3cr3t', $logged[0]);
    }

    /**
     * @return array<string, array{string, array<string, mixed>, bool}>
     */
    public static function addressesThatCarryASecret(): array
    {
        return [
            'telegram' => ['telegram', [
                'notifications_telegram_enabled' => true,
                'notifications_telegram_bot_token' => '123:S3cr3t',
                'notifications_telegram_chat_id' => '-100456',
            ], true],
            'discord' => ['discord', [
                'notifications_discord_enabled' => true,
                'notifications_discord_webhook_url' => 'https://discord.test/api/webhooks/1/S3cr3t',
            ], true],
            'slack' => ['slack', [
                'notifications_slack_enabled' => true,
                'notifications_slack_webhook_url' => 'https://hooks.slack.test/services/T/B/S3cr3t',
            ], true],
            'whatsapp webhook' => ['whatsapp', [
                'notifications_whatsapp_enabled' => true,
                'notifications_whatsapp_webhook_url' => 'https://bot.test/hook/S3cr3t',
            ], true],
            'an address that is not one' => ['slack', [
                'notifications_slack_enabled' => true,
                'notifications_slack_webhook_url' => 'https:///services/T/B/S3cr3t',
            ], false],
        ];
    }

    public function test_the_test_message_says_the_channel_is_disabled_instead_of_asking_to_save(): void
    {
        Http::fake();

        Livewire::test(NotificationChannelSettings::class)
            ->fillForm(['notifications_telegram_enabled' => false])
            ->call('sendTest', 'telegram', 'event')
            ->assertNotified(__('channel-notifications::messages.settings.actions.test_disabled'));

        Http::assertNothingSent();
    }

    public function test_a_user_without_the_manage_permission_cannot_access_the_settings_page(): void
    {
        $this->actingAs(UserModel::factory()->editor()->create());

        $this->assertFalse(NotificationChannelSettings::canAccess());
        Livewire::test(NotificationChannelSettings::class)->assertForbidden();
    }

    public function test_the_page_checks_the_permission_the_module_registers(): void
    {
        $permission = app(PermissionRegistryInterface::class)->find(NotificationChannelSettings::MANAGE_PERMISSION);

        $this->assertNotNull($permission);
        $this->assertSame('channel-notifications', $permission->module);
        $this->assertSame(['admin'], $permission->defaultRoles);
    }

    public function test_settings_page_renders(): void
    {
        Livewire::test(NotificationChannelSettings::class)->assertOk();
    }

    public function test_saving_stores_the_channel_settings(): void
    {
        Livewire::test(NotificationChannelSettings::class)
            ->fillForm([
                'notifications_telegram_enabled' => true,
                'notifications_telegram_chat_id' => '-100123',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $settings = app(SettingsServiceInterface::class);
        $this->assertSame('-100123', $settings->get('notifications_telegram_chat_id'));
    }
}
