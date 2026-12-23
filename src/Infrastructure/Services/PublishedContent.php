<?php

declare(strict_types=1);

namespace Modules\ChannelNotifications\Infrastructure\Services;

use App\Application\AnnouncedContent\Enums\AnnouncedContentStatus;
use App\Application\AnnouncedContent\Services\AnnouncedContentInterface;
use Modules\ChannelNotifications\Domain\Enums\ContentType;
use RuntimeException;

/**
 * Whether content can still be announced: the core's own by the flag every public page reads,
 * another module's (a survey, a forum discussion) by whoever answers for it (core#1169).
 */
final readonly class PublishedContent
{
    public function __construct(private AnnouncedContentInterface $announced) {}

    /**
     * Content without a model nor a source was announced by a module that offers no way to ask, so
     * it counts as published. Nobody answering for its source (its module was disabled) does not. A
     * failure throws: the queued job is tried again.
     *
     * @param  string  $url  the address in the announcement, which may no longer lead to it
     *
     * @throws RuntimeException when its source could not be asked
     */
    public function has(ContentType $type, string $id, string $url, ?string $sourceType = null): bool
    {
        $model = $type->modelClass();

        if ($model !== null) {
            return $model::query()->whereKey($id)->where('is_published', true)->exists();
        }

        if ($sourceType === null) {
            return true;
        }

        $status = $this->announced->statusOf($sourceType, $id, $url);

        if ($status === AnnouncedContentStatus::Failed) {
            throw new RuntimeException("Whether content of type '{$sourceType}' can still be announced could not be asked.");
        }

        return $status->mayGoOut();
    }
}
