<?php

declare(strict_types=1);

namespace Modules\ChannelNotifications\Tests\Feature\Infrastructure\PersonalData;

use App\Application\PersonalData\Contracts\PersonalDataSourceInterface;
use App\Application\Services\SettingsServiceInterface;
use App\Domain\PersonalData\PersonalDataErasureOutcome;
use App\Domain\PersonalData\ValueObjects\PersonalDataSubject;
use App\Infrastructure\Persistence\Eloquent\Models\ArticleModel;
use Modules\ChannelNotifications\Infrastructure\PersonalData\AnnouncementsPersonalDataSource;
use Tests\Support\PersonalData\PersonalDataPerson;
use Tests\Support\PersonalData\PersonalDataSourceTestCase;

final class AnnouncementsPersonalDataSourceTest extends PersonalDataSourceTestCase
{
    protected ?string $moduleName = 'channel-notifications';

    protected function personalDataSource(): PersonalDataSourceInterface
    {
        return $this->app->make(AnnouncementsPersonalDataSource::class);
    }

    protected function seedPersonalData(PersonalDataSubject $subject, PersonalDataPerson $person): void
    {
        // Saving the settings page once writes every channel, on or off
        $this->saveSetting('notifications_telegram_enabled', '0');
        $this->article((string) $subject->userId(), ['is_published' => true, 'published_at' => now()->subDay()]);
    }

    protected function personalDataTables(): array
    {
        // The core's table: the module has none, and what it sends out is who signed an article
        return ['articles'];
    }

    public function test_it_lists_the_articles_that_were_or_are_published(): void
    {
        $this->saveSetting('notifications_telegram_enabled', '1');
        $subject = $this->personalDataAccountSubject(PersonalDataPerson::make());
        $author = (string) $subject->userId();

        $published = $this->article($author, ['title' => 'Publicado', 'is_published' => true, 'published_at' => now()->subDays(3)]);
        $takenDown = $this->article($author, ['title' => 'Retirado', 'is_published' => false, 'published_at' => now()->subDays(2)]);
        $this->article($author, ['title' => 'Borrador', 'is_published' => false, 'published_at' => null]);
        $this->article($author, ['title' => 'Programado', 'is_published' => false, 'published_at' => now()->addWeek()]);

        $export = $this->personalDataSource()->exportFor($subject);

        $this->assertSame(
            [(string) $published->id, (string) $takenDown->id],
            array_column($export->data['articles'], 'id'),
        );
        $this->assertFalse($export->data['sendsRecorded']);
        $this->assertStringContainsString('"Publicado"', $export->records[0]->fields['Artículos']);
        $this->assertStringContainsString('"Retirado"', $export->records[0]->fields['Artículos']);
        $this->assertStringNotContainsString('Borrador', $export->records[0]->fields['Artículos']);
        $this->assertStringContainsString('no guarda registro', $export->records[0]->fields['Si se envió']);
        $this->assertStringContainsString('a mano', $export->records[0]->fields['Cómo retirarlo']);
    }

    public function test_it_hands_over_nothing_until_the_settings_are_saved_once(): void
    {
        $subject = $this->personalDataAccountSubject(PersonalDataPerson::make());
        $this->article((string) $subject->userId(), ['is_published' => true, 'published_at' => now()->subDay()]);

        $this->assertTrue($this->personalDataSource()->exportFor($subject)->isEmpty());
        $this->assertSame(PersonalDataErasureOutcome::Erased, $this->personalDataSource()->eraseFor($subject)->outcome);
    }

    /** Saving the page with every channel off counts: something may have been on before */
    public function test_saving_the_settings_with_everything_off_is_enough(): void
    {
        $this->saveSetting('notifications_telegram_enabled', '0');
        $subject = $this->personalDataAccountSubject(PersonalDataPerson::make());
        $this->article((string) $subject->userId(), ['is_published' => true, 'published_at' => now()->subDay()]);

        $this->assertFalse($this->personalDataSource()->exportFor($subject)->isEmpty());
    }

    /**
     * An article published without a date and taken down looks like a draft: the copy cannot
     * list it, so it says why the list may be short instead of coming back empty.
     */
    public function test_an_article_with_no_trace_of_its_publication_still_gets_an_explanation(): void
    {
        $this->saveSetting('notifications_telegram_enabled', '1');
        $subject = $this->personalDataAccountSubject(PersonalDataPerson::make());
        $this->article((string) $subject->userId(), ['is_published' => false, 'published_at' => null]);

        $export = $this->personalDataSource()->exportFor($subject);

        $this->assertSame([], $export->data['articles']);
        $this->assertTrue($export->data['listMayBeIncomplete']);
        $this->assertSame('Ninguno con constancia de haberse publicado', $export->records[0]->fields['Artículos']);
        $this->assertStringContainsString('publicado sin fecha y retirado', $export->records[0]->fields['Qué puede faltar o sobrar']);
        $this->assertSame(PersonalDataErasureOutcome::Anonymized, $this->personalDataSource()->eraseFor($subject)->outcome);
    }

    public function test_it_describes_the_images_that_go_out(): void
    {
        $labels = array_column($this->personalDataSource()->describe(), 'label');

        $this->assertCount(4, $labels);
        $this->assertStringContainsString('Imágenes', implode(' ', $labels));
    }

    public function test_it_hands_over_nothing_to_somebody_who_signed_no_article(): void
    {
        $this->saveSetting('notifications_telegram_enabled', '1');
        $subject = $this->personalDataAccountSubject(PersonalDataPerson::make());

        $this->assertTrue($this->personalDataSource()->exportFor($subject)->isEmpty());
        $this->assertSame(PersonalDataErasureOutcome::Erased, $this->personalDataSource()->eraseFor($subject)->outcome);
    }

    public function test_the_articles_stay_and_the_erasure_says_so(): void
    {
        $this->saveSetting('notifications_discord_enabled', '1');
        $subject = $this->personalDataAccountSubject(PersonalDataPerson::make());
        $article = $this->article((string) $subject->userId(), ['is_published' => true, 'published_at' => now()->subDay()]);

        $this->assertSame(PersonalDataErasureOutcome::Anonymized, $this->personalDataSource()->eraseFor($subject)->outcome);
        $this->assertModelExists($article);
    }

    public function test_phone_numbers_of_recipients_are_never_handed_over_nor_erased(): void
    {
        $person = PersonalDataPerson::make();
        $subject = $this->personalDataAccountSubject($person);
        $this->saveSetting('notifications_whatsapp_enabled', '1');
        $this->saveSetting('notifications_whatsapp_recipients', $person->phoneDigits());
        $this->article((string) $subject->userId(), ['is_published' => true, 'published_at' => now()->subDay()]);

        $export = $this->personalDataSource()->exportFor($subject);
        $this->personalDataSource()->eraseFor($subject);

        $this->assertStringNotContainsString($person->phoneDigits(), (string) json_encode([$export->data, $export->records]));
        $this->assertSame($person->phoneDigits(), (string) app(SettingsServiceInterface::class)->get('notifications_whatsapp_recipients'));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function article(string $authorId, array $attributes): ArticleModel
    {
        return ArticleModel::factory()->create([...$attributes, 'author_id' => $authorId]);
    }

    private function saveSetting(string $key, string $value): void
    {
        app(SettingsServiceInterface::class)->set($key, $value);
    }
}
