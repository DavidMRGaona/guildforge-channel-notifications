<?php

declare(strict_types=1);

namespace Modules\ChannelNotifications\Tests\Feature\Legal;

use App\Application\Legal\Services\PrivacyPolicyAssemblerInterface;
use App\Application\Services\SettingsServiceInterface;
use App\Application\Services\UserServiceInterface;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Modules\ChannelNotifications\Application\Services\ChannelConfigServiceInterface;
use Modules\ChannelNotifications\Domain\Enums\ContentType;
use Modules\ChannelNotifications\Domain\ValueObjects\NotificationMessage;
use Modules\ChannelNotifications\Infrastructure\Channels\WhatsAppChannel;
use Modules\ChannelNotifications\Notifications\ContentPublishedNotification;
use Modules\ChannelNotifications\Notifications\NotificationTarget;
use Tests\Support\Legal\PrivacyPolicyPiecesTestCase;

/**
 * What the privacy policy says of the announcements on other platforms (channel-notifications#67), against what the module does.
 */
final class PrivacyPolicyPiecesTest extends PrivacyPolicyPiecesTestCase
{
    protected ?string $moduleName = 'channel-notifications';

    public function test_the_policy_is_written_with_the_text_of_the_module(): void
    {
        $policy = $this->app->make(PrivacyPolicyAssemblerInterface::class)->assemble();

        $this->assertContains('channel-notifications', $policy->ownTextModules);
        $this->assertNotContains('channel-notifications', $policy->reserveModules);
        $this->assertNotContains('channel-notifications', array_map(static fn ($gap): string => $gap->module, $policy->gaps));

        foreach (['<h3>Anuncios en otras plataformas</h3>', 'Destinatarios de los anuncios:', 'cuando publica un artículo, un evento o una galería.'] as $said) {
            $this->assertStringContainsString($said, $policy->html);
        }
    }

    /**
     * «ni se quitan al darse de baja de la web»
     */
    public function test_leaving_the_site_does_not_take_the_telephones_away_as_the_policy_says(): void
    {
        $this->assertStringContainsString('No están unidos a ninguna cuenta, así que no salen al descargar sus datos ni se quitan al darse de baja de la web', $this->policyPieces()->uses[0]->retention);
        $settings = ['notifications_whatsapp_recipients' => '34612345678', 'notifications_telegram_chat_id' => '-100123'];

        foreach ($settings as $key => $value) {
            $this->app->make(SettingsServiceInterface::class)->set($key, $value);
        }

        $this->app->make(UserServiceInterface::class)->anonymize((string) UserModel::factory()->create()->id);

        foreach ($settings as $key => $value) {
            $this->assertDatabaseHas('settings', ['key' => $key, 'value' => $value]);
        }
    }

    /**
     * WhatsApp gets the telephone; the service that passes the announcement on to groups never does
     */
    public function test_only_whatsapp_gets_the_telephone_as_the_policy_says(): void
    {
        $this->assertStringContainsString('WhatsApp recibe además el teléfono', $this->policyPieces()->recipients[0]->text);
        $this->assertStringContainsString('que recibe lo mismo que se anuncia, sin ningún teléfono.', $this->policyPieces()->recipients[1]->text);
        // An account with Meta is needed, so it is told apart from the platforms nobody signs up to
        [$platforms, $whatsapp, $service] = array_map(static fn ($line): string => $line->text, $this->policyPieces()->transfers);
        $this->assertStringNotContainsString('WhatsApp', $platforms);
        $this->assertStringContainsString('con una cuenta de empresa de Meta', $whatsapp);
        $this->assertStringContainsString('puede estar dentro o fuera del Espacio Económico Europeo', $service);
        Http::fake();
        $config = $this->createStub(ChannelConfigServiceInterface::class);
        $config->method('getChannelCredentials')->willReturn(['recipients' => '34612345678', 'access_token' => 'x', 'phone_number_id' => '1', 'webhook_url' => 'https://puente.example.test/grupos']);
        $config->method('getTemplate')->willReturn('{title}');
        $this->app->instance(ChannelConfigServiceInterface::class, $config);

        $this->app->make(WhatsAppChannel::class)->send(new NotificationTarget, new ContentPublishedNotification(
            new NotificationMessage('Un evento', 'Extracto', null, 'https://example.test/eventos/uno', ContentType::Event),
            'uno',
        ));

        Http::assertSent(static fn (Request $request): bool => str_contains($request->url(), 'graph.facebook.com') && str_contains($request->body(), '34612345678'));
        Http::assertSent(static fn (Request $request): bool => str_contains($request->url(), 'puente.example.test') && ! str_contains($request->body(), '34612345678'));
    }
}
