<?php

declare(strict_types=1);

namespace Modules\ChannelNotifications\Infrastructure\Services;

use App\Application\Bots\Services\BotsInterface;
use App\Application\Services\SiteBrandingServiceInterface;
use App\Domain\Profiles\PublicName;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;

/**
 * The name an article's author is announced with, read when the message is sent, by the rule of the
 * site's own pages (core#1164): the public name of an active account, never the account's own name.
 * The site signs for whoever has no public name and for an account deactivated (which includes
 * waiting to be deleted) or gone. An anonymized one keeps in `name` the stand-in chosen in the
 * settings, which names nobody.
 */
final readonly class AnnouncedAuthorName
{
    public function __construct(
        private BotsInterface $bots,
        private SiteBrandingServiceInterface $branding,
    ) {}

    public function of(string $userId): string
    {
        // A bot signs articles too, and is named as the site shows it, never by the label of its account
        $bot = $this->bots->describe([$userId])[strtolower($userId)] ?? null;

        if ($bot !== null) {
            return $bot->name;
        }

        $author = UserModel::query()->withTrashed()->find($userId, ['id', 'name', 'display_name', 'anonymized_at', 'deleted_at']);

        return $this->signatureOf($author) ?? $this->branding->siteName();
    }

    private function signatureOf(?UserModel $author): ?string
    {
        $name = match (true) {
            ! $author instanceof UserModel => null,
            $author->anonymized_at !== null => $author->name,
            $author->trashed() => null,
            default => $author->display_name,
        };

        return $name === null || PublicName::isMissing($name) ? null : trim($name);
    }
}
