<?php

declare(strict_types=1);

namespace Modules\ChannelNotifications\Tests\Feature\Notifications;

use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Modules\ChannelNotifications\Application\Services\ChannelConfigServiceInterface;
use Modules\ChannelNotifications\Domain\Enums\ContentType;
use Modules\ChannelNotifications\Domain\ValueObjects\NotificationMessage;
use Modules\ChannelNotifications\Notifications\ContentPublishedNotification;
use ReflectionClass;
use ReflectionProperty;
use Tests\Support\Modules\ModuleTestCase;

/**
 * Who signed an article is read when the message is sent, so a queued announcement holds no name.
 */
final class AnnouncedAuthorTest extends ModuleTestCase
{
    protected ?string $moduleName = 'channel-notifications';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        $config = $this->createStub(ChannelConfigServiceInterface::class);
        $config->method('getChannelCredentials')->willReturn(['bot_token' => 't', 'chat_id' => 'c']);
        $config->method('getTemplate')->willReturn('By [{author}]');
        $this->app->instance(ChannelConfigServiceInterface::class, $config);
    }

    public function test_a_queued_announcement_holds_no_name(): void
    {
        $author = UserModel::factory()->create(['name' => 'Ursula Zweig', 'display_name' => 'Quillfeather']);

        $queued = serialize($this->announcementBy((string) $author->id));

        $this->assertStringNotContainsString('Ursula', $queued);
        $this->assertStringNotContainsString('Quillfeather', $queued);
    }

    public function test_the_name_is_the_one_the_account_has_when_the_message_is_sent(): void
    {
        $author = UserModel::factory()->create(['display_name' => 'Quillfeather']);
        $announcement = unserialize(serialize($this->announcementBy((string) $author->id)));

        $author->update(['display_name' => 'Inkwell']);

        $this->assertSame('By [Inkwell]', $announcement->toTelegram()['text']);
    }

    public function test_an_account_without_public_name_is_announced_with_its_name(): void
    {
        $author = UserModel::factory()->create(['name' => 'Ursula Zweig', 'display_name' => null]);

        $this->assertSame('By [Ursula Zweig]', $this->announcementBy((string) $author->id)->toTelegram()['text']);
    }

    public function test_a_deactivated_account_is_not_named(): void
    {
        $author = UserModel::factory()->create(['display_name' => 'Quillfeather']);
        $announcement = $this->announcementBy((string) $author->id);

        $author->delete();

        $this->assertSame('By []', $announcement->toTelegram()['text']);
    }

    public function test_an_anonymized_account_is_not_named(): void
    {
        $author = UserModel::factory()->create(['name' => 'Anónimo', 'display_name' => null, 'anonymized_at' => now()]);

        $this->assertSame('By []', $this->announcementBy((string) $author->id)->toTelegram()['text']);
    }

    public function test_a_bot_that_signs_an_article_is_named(): void
    {
        $bot = UserModel::factory()->create(['bot_key' => 'example.herald', 'display_name' => 'Herald']);

        $this->assertSame('By [Herald]', $this->announcementBy((string) $bot->id)->toTelegram()['text']);
    }

    /**
     * A job queued by an earlier version has no author id at all: the property is left
     * uninitialised when it is read back, and the name it carried is still the one to send.
     */
    public function test_an_announcement_queued_before_the_update_is_still_sent(): void
    {
        $class = new ReflectionClass(NotificationMessage::class);
        $message = $class->newInstanceWithoutConstructor();

        foreach ([
            'title' => 'Old', 'excerpt' => '', 'imageUrl' => null, 'contentUrl' => 'https://example.com/a',
            'contentType' => ContentType::Article, 'extraData' => ['author' => 'Quillfeather'],
        ] as $property => $value) {
            (new ReflectionProperty(NotificationMessage::class, $property))->setValue($message, $value);
        }

        $this->assertSame('By [Quillfeather]', (new ContentPublishedNotification($message))->toTelegram()['text']);
    }

    private function announcementBy(string $authorId): ContentPublishedNotification
    {
        return new ContentPublishedNotification(new NotificationMessage(
            title: 'A chronicle',
            excerpt: '',
            imageUrl: null,
            contentUrl: 'https://example.com/articulos/a-chronicle',
            contentType: ContentType::Article,
            authorId: $authorId,
        ));
    }
}
