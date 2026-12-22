<?php

declare(strict_types=1);

namespace Modules\ChannelNotifications\Infrastructure\PersonalData;

use App\Application\PersonalData\Contracts\PersonalDataSourceInterface;
use App\Application\PersonalData\DTOs\PersonalDataCategoryDTO;
use App\Application\PersonalData\DTOs\PersonalDataErasureDTO;
use App\Application\PersonalData\DTOs\PersonalDataExportDTO;
use App\Application\PersonalData\DTOs\PersonalDataRecordDTO;
use App\Application\Services\TimezoneServiceInterface;
use App\Domain\PersonalData\PersonalDataLegalBasis;
use App\Domain\PersonalData\ValueObjects\PersonalDataSubject;
use App\Infrastructure\Persistence\Eloquent\Models\ArticleModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Modules\ChannelNotifications\Application\Services\ChannelConfigServiceInterface;

/**
 * What the announcements send out of the site about people. The module has no tables and keeps no
 * record of what it sent, so an account is told which of its articles may have carried its name.
 * The WhatsApp recipients' numbers belong to no account: they are described, never handed over.
 */
final readonly class AnnouncementsPersonalDataSource implements PersonalDataSourceInterface
{
    public function __construct(
        private ChannelConfigServiceInterface $config,
        private TimezoneServiceInterface $timezone,
    ) {}

    public function key(): string
    {
        return 'channel-notifications.announcements';
    }

    public function label(): string
    {
        return __('channel-notifications::messages.personal_data.label');
    }

    public function describe(): array
    {
        $category = static fn (string $name, PersonalDataLegalBasis $basis): PersonalDataCategoryDTO => new PersonalDataCategoryDTO(
            __("channel-notifications::messages.personal_data.categories.{$name}"),
            __("channel-notifications::messages.personal_data.categories.{$name}_purpose"),
            $basis,
        );

        return [
            $category('author', PersonalDataLegalBasis::LegitimateInterests),
            $category('recipients', PersonalDataLegalBasis::Consent),
            $category('forum', PersonalDataLegalBasis::LegitimateInterests),
        ];
    }

    public function exportFor(PersonalDataSubject $subject): PersonalDataExportDTO
    {
        $articles = $this->announcedArticlesOf($subject);

        if ($articles->isEmpty()) {
            return PersonalDataExportDTO::nothing();
        }

        $text = static fn (string $name): string => __("channel-notifications::messages.personal_data.record.{$name}");

        return new PersonalDataExportDTO(
            [
                'articles' => array_values($articles->map(fn (ArticleModel $article): array => [
                    'id' => (string) $article->id,
                    'title' => $article->title,
                    'publishedAt' => $this->timezone->iso($article->published_at),
                ])->all()),
                'sendsRecorded' => false,
            ],
            [new PersonalDataRecordDTO($text('title'), [
                $text('what_label') => $text('what'),
                $text('where_label') => $text('where'),
                $text('sent_label') => $text('sent'),
                $text('withdraw_label') => $text('withdraw'),
                $text('articles_label') => $articles->map(fn (ArticleModel $article): string => $this->line($article))->implode(', '),
            ])],
        );
    }

    /**
     * Nothing to write: the articles are the core's, which anonymizes their author, and what was
     * already posted on a channel cannot be withdrawn from here.
     */
    public function eraseFor(PersonalDataSubject $subject): PersonalDataErasureDTO
    {
        return $this->announcedArticlesOf($subject)->isEmpty()
            ? PersonalDataErasureDTO::erased()
            : PersonalDataErasureDTO::anonymized();
    }

    /**
     * The articles the account signed that are published or were: a publication date already
     * passed is all that is left of one taken down.
     *
     * @return Collection<int, ArticleModel>
     */
    private function announcedArticlesOf(PersonalDataSubject $subject): Collection
    {
        if (! $subject->isAccount() || ! $this->config->wasEverConfigured()) {
            return new Collection;
        }

        return ArticleModel::query()
            ->where('author_id', $subject->userId())
            ->where(static fn (Builder $query) => $query
                ->where('is_published', true)
                ->orWhere('published_at', '<=', now()))
            ->orderBy('published_at')
            ->get();
    }

    private function line(ArticleModel $article): string
    {
        $title = '"'.$article->title.'"';

        return $article->published_at === null ? $title : $title.' ('.$this->timezone->format($article->published_at).')';
    }
}
