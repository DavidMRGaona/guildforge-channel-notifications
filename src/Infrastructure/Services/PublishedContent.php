<?php

declare(strict_types=1);

namespace Modules\ChannelNotifications\Infrastructure\Services;

use Modules\ChannelNotifications\Domain\Enums\ContentType;

/**
 * Whether content is still published, by the same flag every public page reads.
 */
final readonly class PublishedContent
{
    /**
     * Content without a model (a survey, a forum discussion) cannot be looked up from here, so it
     * counts as published. A failing query is left to throw: the queued job is tried again.
     */
    public function has(ContentType $type, string $id): bool
    {
        $model = $type->modelClass();

        return $model === null
            || $model::query()->whereKey($id)->where('is_published', true)->exists();
    }
}
