<?php

declare(strict_types=1);

namespace Modules\ChannelNotifications\Tests\Feature\Notifications;

use App\Application\AnnouncedContent\Enums\AnnouncedContentStatus;
use App\Application\AnnouncedContent\Services\AnnouncedContentInterface;
use App\Domain\Forum\Events\ForumDiscussionStarted;
use App\Domain\Surveys\Events\GeneralSurveyOpened;
use App\Infrastructure\Persistence\Eloquent\Models\ArticleModel;
use App\Infrastructure\Persistence\Eloquent\Models\EventModel;
use App\Infrastructure\Persistence\Eloquent\Models\GalleryModel;
use Closure;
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
use Tests\Support\AnnouncedContent\FakeAnnouncedContent;
use Tests\Support\Modules\ModuleTestCase;

/**
 * Content withdrawn or deleted between its publication and the moment its announcement goes out
 * is not announced: its link would lead nowhere.
 */
final class WithdrawnContentTest extends ModuleTestCase
{
    private const string CONTENT_ID = '0b5c3a1e-8f7d-4c2b-9a6e-1d2f3a4b5c6d';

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
     * A survey or a discussion is another module's: whoever announced it answers for it.
     */
    #[DataProvider('announcedByOtherModules')]
    public function test_content_of_another_module_goes_out_only_while_its_source_says_so(string $source, Closure $announce): void
    {
        $content = $this->answers($source, AnnouncedContentStatus::Announceable);
        event($announce($source));
        $this->runQueue();

        $this->assertSame(['Sample content'], $this->announcedTitles());
        $this->assertSame([[$source, self::CONTENT_ID, 'https://example.com/sample']], $content->asked);
    }

    #[DataProvider('announcedByOtherModules')]
    public function test_content_of_another_module_withdrawn_while_queued_is_not_announced(string $source, Closure $announce): void
    {
        $this->answers($source, AnnouncedContentStatus::Withdrawn);
        event($announce($source));
        $this->runQueue();

        $this->assertSame([], $this->announcedTitles());
    }

    /** Its module was disabled before the message went out */
    #[DataProvider('announcedByOtherModules')]
    public function test_content_nobody_answers_for_any_more_is_not_announced(string $source, Closure $announce): void
    {
        $this->app->instance(AnnouncedContentInterface::class, new FakeAnnouncedContent);
        event($announce($source));
        $this->runQueue();

        $this->assertSame([], $this->announcedTitles());
    }

    #[DataProvider('announcedByOtherModules')]
    public function test_content_that_cannot_be_asked_about_waits_and_goes_out_once_it_can(string $source, Closure $announce): void
    {
        $content = $this->answers($source, AnnouncedContentStatus::Failed);
        event($announce($source));

        $this->workOnce();
        $this->assertSame([], $this->announcedTitles());
        $this->assertDatabaseCount('jobs', 1);

        $content->set($source, self::CONTENT_ID, AnnouncedContentStatus::Announceable);
        $this->workOnce();
        $this->assertSame([], $this->announcedTitles(), 'The next attempt waits.');

        $this->travel(31)->seconds();
        $this->runQueue();

        $this->assertSame(['Sample content'], $this->announcedTitles());
    }

    public function test_content_that_never_can_be_asked_about_is_given_up_without_sending_it(): void
    {
        $this->answers('forum.discussion', AnnouncedContentStatus::Failed);
        event(self::discussion('forum.discussion'));

        for ($attempt = 1; $attempt <= 3; $attempt++) {
            $this->workOnce();
            $this->travel(3)->minutes();
        }

        $this->assertSame([], $this->announcedTitles());
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('failed_jobs', 1);
    }

    /**
     * A forum or surveys module released before the contract says nobody to ask: its announcements go
     * out as they did, whoever is updated first.
     */
    #[DataProvider('announcedByOtherModules')]
    public function test_what_an_earlier_version_of_another_module_announces_goes_out_unchecked(string $source, Closure $announce): void
    {
        $content = new FakeAnnouncedContent;
        $this->app->instance(AnnouncedContentInterface::class, $content);
        event($announce(null));
        $this->runQueue();

        $this->assertSame(['Sample content'], $this->announcedTitles());
        $this->assertSame([], $content->asked);
    }

    /** As a queued listener would get it back from a job an earlier core wrote */
    public function test_an_event_serialized_by_an_earlier_core_goes_out_unchecked(): void
    {
        $event = new ReflectionClass(ForumDiscussionStarted::class)->newInstanceWithoutConstructor();
        foreach (['discussionId' => self::CONTENT_ID, 'title' => 'Sample content', 'url' => 'https://example.com/sample', 'excerpt' => '', 'tags' => []] as $property => $value) {
            new ReflectionProperty(ForumDiscussionStarted::class, $property)->setValue($event, $value);
        }

        event($event);
        $this->runQueue();

        $this->assertSame(['Sample content'], $this->announcedTitles());
    }

    /**
     * @return iterable<string, array{string, Closure(?string): object}>
     */
    public static function announcedByOtherModules(): iterable
    {
        yield 'survey' => ['surveys.survey', self::survey(...)];
        yield 'forum discussion' => ['forum.discussion', self::discussion(...)];
    }

    /**
     * A job queued by an earlier version leaves what it did not know uninitialised when it is read
     * back: what it announces cannot be looked up, so it goes out as it did then.
     *
     * @param  array<string, string>  $known
     */
    #[DataProvider('earlierJobs')]
    public function test_an_announcement_queued_before_the_update_still_goes_out(ContentType $type, array $known): void
    {
        $notification = new ReflectionClass(ContentPublishedNotification::class)->newInstanceWithoutConstructor();
        foreach (['message' => $this->message($type), ...$known] as $property => $value) {
            new ReflectionProperty(ContentPublishedNotification::class, $property)->setValue($notification, $value);
        }

        Notification::send(new NotificationTarget, $notification);
        $this->runQueue();

        $this->assertSame(['Sample content'], $this->announcedTitles());
    }

    /**
     * @return iterable<string, array{ContentType, array<string, string>}>
     */
    public static function earlierJobs(): iterable
    {
        yield 'an event without its id' => [ContentType::Event, []];
        yield 'a survey without its id' => [ContentType::Survey, []];
        yield 'a discussion without its id' => [ContentType::ForumDiscussion, []];
        yield 'a discussion without who answers for it' => [ContentType::ForumDiscussion, ['contentId' => self::CONTENT_ID]];
    }

    private static function survey(?string $sourceType): GeneralSurveyOpened
    {
        return new GeneralSurveyOpened(self::CONTENT_ID, 'Sample content', null, false, null, 'https://example.com/sample', $sourceType);
    }

    private static function discussion(?string $sourceType): ForumDiscussionStarted
    {
        return new ForumDiscussionStarted(self::CONTENT_ID, 'Sample content', 'https://example.com/sample', sourceType: $sourceType);
    }

    private function answers(string $source, AnnouncedContentStatus $status): FakeAnnouncedContent
    {
        $content = new FakeAnnouncedContent;
        $content->set($source, self::CONTENT_ID, $status);
        $this->app->instance(AnnouncedContentInterface::class, $content);

        return $content;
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
            $this->workOnce();
        }

        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('failed_jobs', 0);
    }

    /** With the attempts the site's worker gives a job */
    private function workOnce(): void
    {
        Artisan::call('queue:work', ['connection' => 'database', '--once' => true, '--tries' => 3]);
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
