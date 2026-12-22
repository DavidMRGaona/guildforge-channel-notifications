<?php

declare(strict_types=1);

namespace Modules\ChannelNotifications\Tests\Feature\Notifications;

use App\Infrastructure\Persistence\Eloquent\Models\ArticleModel;
use App\Infrastructure\Persistence\Eloquent\Models\EventModel;
use App\Infrastructure\Persistence\Eloquent\Models\GalleryModel;
use Illuminate\Http\Client\Request;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Defer\DeferredCallbackCollection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Modules\ChannelNotifications\Application\Services\ChannelConfigServiceInterface;
use Modules\ChannelNotifications\Domain\Enums\ContentType;
use Modules\ChannelNotifications\Domain\Enums\NotificationChannel;
use Modules\ChannelNotifications\Domain\ValueObjects\NotificationMessage;
use Modules\ChannelNotifications\Notifications\ContentPublishedNotification;
use Modules\ChannelNotifications\Notifications\NotificationTarget;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use ReflectionProperty;
use Tests\Support\Modules\ModuleTestCase;

/**
 * Content withdrawn or deleted between its publication and the moment its announcement goes out
 * is not announced: its link would lead nowhere.
 */
final class WithdrawnContentTest extends ModuleTestCase
{
    private const string WEBHOOK = 'https://discord.example.com/webhook';

    protected ?string $moduleName = 'channel-notifications';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        $config = $this->createStub(ChannelConfigServiceInterface::class);
        $config->method('isChannelEnabled')->willReturnCallback(
            static fn (NotificationChannel $channel): bool => $channel === NotificationChannel::Discord,
        );
        $config->method('getEnabledContentTypes')->willReturn(ContentType::cases());
        $config->method('getChannelCredentials')->willReturn(['webhook_url' => self::WEBHOOK]);
        $config->method('getTemplate')->willReturn('{title}');
        $this->app->instance(ChannelConfigServiceInterface::class, $config);

        Http::fake();
        config(['queue.default' => 'database']);
    }

    /**
     * @param  class-string<EventModel|ArticleModel|GalleryModel>  $model
     */
    #[DataProvider('contents')]
    public function test_published_content_is_announced_once_the_queue_runs(string $model): void
    {
        $model::factory()->create(['is_published' => true, 'title' => 'Sample content']);
        $this->finishRequest();
        $this->assertSame([], $this->announcedTitles());

        $this->runQueue();

        $this->assertSame(['Sample content'], $this->announcedTitles());
    }

    /**
     * @param  class-string<EventModel|ArticleModel|GalleryModel>  $model
     */
    #[DataProvider('contents')]
    public function test_content_withdrawn_while_queued_is_not_announced(string $model): void
    {
        $content = $model::factory()->create(['is_published' => true]);
        $this->finishRequest();

        $content->update(['is_published' => false]);
        $this->runQueue();

        $this->assertSame([], $this->announcedTitles());
    }

    /**
     * @param  class-string<EventModel|ArticleModel|GalleryModel>  $model
     */
    #[DataProvider('contents')]
    public function test_content_deleted_while_queued_is_not_announced(string $model): void
    {
        $content = $model::factory()->create(['is_published' => true]);
        $this->finishRequest();

        $content->delete();
        $this->runQueue();

        $this->assertSame([], $this->announcedTitles());
    }

    /**
     * @param  class-string<EventModel|ArticleModel|GalleryModel>  $model
     */
    #[DataProvider('contents')]
    public function test_content_withdrawn_before_the_request_ends_is_not_even_queued(string $model): void
    {
        // Not Notification::fake(), which asks shouldSend() too and would hide what is queued
        Queue::fake([SendQueuedNotifications::class]);
        $content = $model::factory()->create(['is_published' => true]);

        $content->update(['is_published' => false]);
        $this->finishRequest();

        Queue::assertNotPushed(SendQueuedNotifications::class);
    }

    /**
     * @return iterable<string, array{class-string<EventModel|ArticleModel|GalleryModel>}>
     */
    public static function contents(): iterable
    {
        yield 'event' => [EventModel::class];
        yield 'article' => [ArticleModel::class];
        yield 'gallery' => [GalleryModel::class];
    }

    /**
     * Surveys and forum discussions are told by a core event, with nothing here to look up.
     */
    #[DataProvider('contentsWithoutModel')]
    public function test_content_without_a_model_is_announced(ContentType $type): void
    {
        Notification::send(new NotificationTarget, new ContentPublishedNotification($this->message($type)));

        $this->runQueue();

        $this->assertSame(['Sample content'], $this->announcedTitles());
    }

    /**
     * @return iterable<string, array{ContentType}>
     */
    public static function contentsWithoutModel(): iterable
    {
        yield 'survey' => [ContentType::Survey];
        yield 'forum discussion' => [ContentType::ForumDiscussion];
    }

    /**
     * A job queued by an earlier version leaves the id uninitialised when it is read back: what
     * it announces cannot be looked up, so it goes out as it did then.
     */
    public function test_an_announcement_queued_before_the_update_still_goes_out(): void
    {
        $notification = new ReflectionClass(ContentPublishedNotification::class)->newInstanceWithoutConstructor();
        new ReflectionProperty(ContentPublishedNotification::class, 'message')
            ->setValue($notification, $this->message(ContentType::Event));

        Notification::send(new NotificationTarget, $notification);
        $this->runQueue();

        $this->assertSame(['Sample content'], $this->announcedTitles());
    }

    private function message(ContentType $type): NotificationMessage
    {
        return new NotificationMessage(
            title: 'Sample content',
            excerpt: '',
            imageUrl: null,
            contentUrl: 'https://example.com/sample',
            contentType: $type,
        );
    }

    /** What the kernel does once the response has been sent. */
    private function finishRequest(): void
    {
        $this->app->make(DeferredCallbackCollection::class)->invoke();
    }

    /**
     * One job at a time: a worker that loops is stopped by the core as soon as the enabled
     * modules are not the ones it booted with, as here. That every job was run is checked, or
     * "nothing was announced" would hold with the queue untouched.
     */
    private function runQueue(): void
    {
        for ($jobs = 0; $jobs < 50 && DB::table('jobs')->exists(); $jobs++) {
            Artisan::call('queue:work', ['connection' => 'database', '--once' => true]);
        }

        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('failed_jobs', 0);
    }

    /**
     * @return list<string>
     */
    private function announcedTitles(): array
    {
        return array_values(Http::recorded(static fn (Request $request): bool => $request->url() === self::WEBHOOK)
            ->map(static fn (array $exchange): string => $exchange[0]['embeds'][0]['title'])
            ->all());
    }
}
