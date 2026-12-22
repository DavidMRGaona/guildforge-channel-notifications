<?php

declare(strict_types=1);

namespace Modules\ChannelNotifications\Infrastructure\Services;

use App\Application\Bots\Services\BotsInterface;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;

/**
 * The name an article's author is announced with, read when the message is sent. Nobody is named
 * once their account is deactivated (which includes waiting to be deleted), anonymized or gone.
 */
final readonly class AnnouncedAuthorName
{
    public function __construct(private BotsInterface $bots) {}

    public function of(string $userId): string
    {
        // A bot signs articles too, and is named as the site shows it, never by the label of its account
        $bot = $this->bots->describe([$userId])[strtolower($userId)] ?? null;

        if ($bot !== null) {
            return $bot->name;
        }

        $author = UserModel::query()->find($userId, ['id', 'name', 'display_name', 'anonymized_at']);

        if (! $author instanceof UserModel || $author->anonymized_at !== null) {
            return '';
        }

        return $author->display_name ?? $author->name;
    }
}
