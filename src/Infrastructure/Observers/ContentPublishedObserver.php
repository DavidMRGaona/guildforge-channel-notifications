<?php

declare(strict_types=1);

namespace Modules\ChannelNotifications\Infrastructure\Observers;

use App\Application\Services\TimezoneServiceInterface;
use App\Infrastructure\Persistence\Eloquent\Models\ArticleModel;
use App\Infrastructure\Persistence\Eloquent\Models\EventModel;
use App\Infrastructure\Persistence\Eloquent\Models\GalleryModel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use LogicException;
use Modules\ChannelNotifications\Domain\Enums\ContentType;
use Modules\ChannelNotifications\Domain\ValueObjects\NotificationMessage;
use Modules\ChannelNotifications\Notifications\ContentPublishedNotification;
use Modules\ChannelNotifications\Notifications\NotificationTarget;

final readonly class ContentPublishedObserver
{
    public function __construct(private TimezoneServiceInterface $timezone) {}

    public function created(Model $model): void
    {
        if ($model->getAttribute('is_published') === true) {
            $this->dispatchNotification($model);
        }
    }

    public function updated(Model $model): void
    {
        if ($model->wasChanged('is_published') && $model->getAttribute('is_published') === true) {
            $this->dispatchNotification($model);
        }
    }

    /**
     * The panel saves tags and photos after the record itself, and the core runs no
     * transaction around it that could be waited for, so the announcement is prepared once
     * the request (or command, or job) is done, from what is stored by then: nothing, when it
     * was withdrawn or deleted meanwhile.
     */
    private function dispatchNotification(Model $model): void
    {
        defer(function () use ($model): void {
            $stored = $model->newQuery()->find($model->getKey());

            if (! $stored instanceof Model || $stored->getAttribute('is_published') !== true) {
                return;
            }

            $contentType = ContentType::fromModelClass($stored::class);
            $message = $this->buildMessage($stored, $contentType);

            Notification::send(new NotificationTarget, new ContentPublishedNotification($message, (string) $stored->getKey()));
        });
    }

    private function buildMessage(Model $model, ContentType $contentType): NotificationMessage
    {
        return new NotificationMessage(
            title: (string) $model->getAttribute('title'),
            excerpt: $this->getExcerpt($model, $contentType),
            imageUrl: $this->getImageUrl($model, $contentType),
            contentUrl: $this->getContentUrl($model, $contentType),
            contentType: $contentType,
            extraData: $this->getExtraData($model, $contentType),
            // The id alone: the name is read when the message is sent, so no queued job holds it
            authorId: $contentType === ContentType::Article ? (string) $model->getAttribute('author_id') : null,
        );
    }

    private function getExcerpt(Model $model, ContentType $contentType): string
    {
        return match ($contentType) {
            ContentType::Event => Str::limit(strip_tags((string) $model->getAttribute('description')), 200),
            ContentType::Article => Str::limit(strip_tags((string) ($model->getAttribute('excerpt') ?: $model->getAttribute('content'))), 200),
            ContentType::Gallery => Str::limit(strip_tags((string) $model->getAttribute('description')), 200),
            ContentType::Survey, ContentType::ForumDiscussion => throw $this->contentHasNoModel(),
        };
    }

    private function getImageUrl(Model $model, ContentType $contentType): ?string
    {
        $publicId = match ($contentType) {
            ContentType::Event => $model->getAttribute('image_public_id'),
            ContentType::Article => $model->getAttribute('featured_image_public_id'),
            ContentType::Gallery => $model instanceof GalleryModel ? $model->cover_image_public_id : null,
            ContentType::Survey, ContentType::ForumDiscussion => throw $this->contentHasNoModel(),
        };

        if ($publicId === null || $publicId === '') {
            return null;
        }

        return Storage::disk('images')->url($publicId);
    }

    private function getContentUrl(Model $model, ContentType $contentType): string
    {
        $slug = $model->getAttribute('slug') ?? $model->getAttribute('id');

        return match ($contentType) {
            ContentType::Event => url("/eventos/{$slug}"),
            ContentType::Article => url("/articulos/{$slug}"),
            ContentType::Gallery => url("/galeria/{$slug}"),
            ContentType::Survey, ContentType::ForumDiscussion => throw $this->contentHasNoModel(),
        };
    }

    /**
     * @return array<string, string>
     */
    private function getExtraData(Model $model, ContentType $contentType): array
    {
        return match ($contentType) {
            ContentType::Event => $this->getEventData($model),
            ContentType::Article => $this->getArticleData($model),
            ContentType::Gallery => $this->getGalleryData($model),
            ContentType::Survey, ContentType::ForumDiscussion => throw $this->contentHasNoModel(),
        };
    }

    private function getTagNames(Model $model): string
    {
        if (! method_exists($model, 'tags')) {
            return '';
        }

        /** @var EventModel|ArticleModel|GalleryModel $model */
        return $model->tags->pluck('name')->join(', ');
    }

    /**
     * @return array<string, string>
     */
    private function getEventData(Model $model): array
    {
        /** @var EventModel $model */
        return [
            'tags' => $this->getTagNames($model),
            'date' => $this->timezone->format($model->start_date),
            'end_date' => $this->timezone->format($model->end_date),
            'location' => (string) ($model->location ?? ''),
            'price' => $this->formatPrice($model),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function getArticleData(Model $model): array
    {
        return [
            'tags' => $this->getTagNames($model),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function getGalleryData(Model $model): array
    {
        /** @var GalleryModel $model */
        return [
            'tags' => $this->getTagNames($model),
            'photo_count' => (string) $model->photos()->count(),
        ];
    }

    /**
     * What the event costs, and for whom, as its page says it: no member price means free for
     * members, but no non-member price is only left out, since it may be a members-only event.
     */
    private function formatPrice(Model $model): string
    {
        /** @var EventModel $model */
        $memberPrice = $model->member_price;
        $nonMemberPrice = $model->non_member_price;

        return match (true) {
            $memberPrice === null && $nonMemberPrice === null => __('channel-notifications::messages.prices.free'),
            $memberPrice === null => __('channel-notifications::messages.prices.free_for_members', [
                'non_member_price' => $this->formatAmount((string) $nonMemberPrice),
            ]),
            $nonMemberPrice === null => __('channel-notifications::messages.prices.member_only', [
                'member_price' => $this->formatAmount($memberPrice),
            ]),
            $memberPrice === $nonMemberPrice => __('channel-notifications::messages.prices.single', [
                'price' => $this->formatAmount($memberPrice),
            ]),
            default => __('channel-notifications::messages.prices.member_and_non_member', [
                'member_price' => $this->formatAmount($memberPrice),
                'non_member_price' => $this->formatAmount($nonMemberPrice),
            ]),
        };
    }

    /**
     * Decimal separator and symbol position follow the site's language, as on the website.
     */
    private function formatAmount(string $amount): string
    {
        return (string) Number::currency((float) $amount, in: 'EUR', locale: app()->getLocale());
    }

    /**
     * Only core models reach the observer (ContentType::fromModelClass()): a survey is announced
     * from the core's GeneralSurveyOpened event by AnnounceGeneralSurvey, a forum discussion from
     * ForumDiscussionStarted by AnnounceForumDiscussion.
     */
    private function contentHasNoModel(): LogicException
    {
        return new LogicException('Surveys and forum discussions have no model to observe: they are announced from their core events.');
    }
}
