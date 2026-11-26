<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Notifications;

use Entelechy\Architect\Architect;
use Entelechy\Architect\Notifications\Livewire\ProgressNotifications;
use Entelechy\Architect\Notifications\Models\ArchitectProgress;
use Entelechy\Architect\Notifications\ProgressBuilder;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Auth\GenericUser;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Config;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

class ProgressNotificationsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        ProgressBuilder::resetThrottle();
        Config::set('architect.progress.throttle_ms', 0);
        $this->actingAs(new GenericUser(['id' => 1]));
    }

    private function progress(string $key, int $recipient = 1): ProgressBuilder
    {
        return Architect::progress($key)->for($recipient);
    }

    public function test_it_shows_a_running_job_with_a_labelled_progress_bar(): void
    {
        $this->progress('export')->label('Exporting members…')->update(340, 1200)->send();

        $html = Livewire::test(ProgressNotifications::class)->html();

        $this->assertStringContainsString('Exporting members…', $html);
        $this->assertStringContainsString('role="progressbar"', $html);
        $this->assertStringContainsString('aria-valuenow="28"', $html);
        $this->assertStringContainsString('aria-valuetext="28%"', $html);
        $this->assertStringContainsString('aria-label="Exporting members…"', $html);
        $this->assertStringContainsString('width: 28%', $html);
        $this->assertStringContainsString('340 / 1,200', $html);
        $this->assertStringContainsString('data-state="running"', $html);
    }

    public function test_it_falls_back_to_the_key_when_there_is_no_label(): void
    {
        $this->progress('export-9')->update(1, 2)->send();

        $this->assertStringContainsString('export-9', Livewire::test(ProgressNotifications::class)->html());
    }

    public function test_an_unknown_total_shows_a_moving_bar_and_no_percentage(): void
    {
        $this->progress('scan')->label('Scanning')->update(120)->send();

        $html = Livewire::test(ProgressNotifications::class)->html();

        $this->assertStringContainsString('arch-progress__fill--indeterminate', $html);
        $this->assertStringNotContainsString('aria-valuenow', $html);
        $this->assertStringContainsString('120 so far', $html);
    }

    public function test_the_message_is_shown(): void
    {
        $this->progress('job')->label('Import')->update(1, 4)->message('Chunk 1 of 4')->send();

        $this->assertStringContainsString('Chunk 1 of 4', Livewire::test(ProgressNotifications::class)->html());
    }

    public function test_it_only_ever_shows_the_signed_in_users_jobs(): void
    {
        $this->progress('mine')->label('My job')->update(1, 2)->send();
        $this->progress('theirs', 2)->label('Their job')->update(1, 2)->send();

        $html = Livewire::test(ProgressNotifications::class)->html();

        $this->assertStringContainsString('My job', $html);
        $this->assertStringNotContainsString('Their job', $html);
    }

    public function test_the_recipient_keys_and_layout_cannot_be_changed_from_the_browser(): void
    {
        $component = Livewire::test(ProgressNotifications::class);

        foreach (['recipientId' => 2, 'keys' => ['x'], 'layout' => 'inline'] as $property => $value) {
            try {
                $component->set($property, $value);
                $this->fail("{$property} should be locked");
            } catch (CannotUpdateLockedPropertyException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_a_guest_sees_nothing_and_does_not_poll_for_someone_else(): void
    {
        $this->progress('theirs', 2)->update(1, 2)->send();
        auth()->guard()->forgetUser();
        $this->app['auth']->forgetGuards();

        $html = Livewire::test(ProgressNotifications::class)->html();

        $this->assertStringNotContainsString('arch-progress-item"', $html);
    }

    public function test_a_finished_job_shows_its_link_and_fades_out_of_the_tray(): void
    {
        $this->progress('export')->label('Export')->update(1, 2)->send();
        $this->progress('export')->complete('Export ready')->url('/downloads/x.csv', 'Download')->send();

        $html = Livewire::test(ProgressNotifications::class)->html();
        $this->assertStringContainsString('data-state="completed"', $html);
        $this->assertStringContainsString('href="/downloads/x.csv"', $html);
        $this->assertStringContainsString('>Download</a>', $html);
        $this->assertStringContainsString('Export finished', $html, 'announced to screen readers');
        $this->assertStringContainsString('width: 100%', $html);

        $this->travel(31)->seconds();
        $this->assertStringNotContainsString('data-key="export"', Livewire::test(ProgressNotifications::class)->html());
    }

    public function test_a_failure_stays_until_it_is_dismissed_and_is_an_alert(): void
    {
        $this->progress('import')->label('Import')->fail('The file was not a CSV')->send();
        $this->travel(2)->hours();

        $html = Livewire::test(ProgressNotifications::class)->html();

        $this->assertStringContainsString('data-state="failed"', $html);
        $this->assertStringContainsString('role="alert"', $html);
        $this->assertStringContainsString('The file was not a CSV', $html);
        $this->assertStringContainsString('Import failed', $html);
    }

    public function test_dismissing_hides_an_entry_and_only_for_the_owner(): void
    {
        $mine = $this->progress('mine')->label('Mine')->fail('x')->send();
        $theirs = $this->progress('theirs', 2)->label('Theirs')->fail('x')->send();

        Livewire::test(ProgressNotifications::class)->call('dismiss', $theirs->id);
        $this->assertNull($theirs->fresh()->dismissed_at, "another person's entry cannot be dismissed");

        $component = Livewire::test(ProgressNotifications::class)->call('dismiss', $mine->id);
        $this->assertNotNull($mine->fresh()->dismissed_at);
        $this->assertStringNotContainsString('Mine', $component->html());
    }

    public function test_dismiss_all_finished_leaves_running_jobs(): void
    {
        $this->progress('running')->label('Still going')->update(1, 4)->send();
        $this->progress('a')->label('Done A')->complete()->send();
        $this->progress('b')->label('Done B')->fail('no')->send();

        $html = Livewire::test(ProgressNotifications::class)->call('dismissFinished')->html();

        $this->assertStringContainsString('Still going', $html);
        $this->assertStringNotContainsString('Done A', $html);
        $this->assertStringNotContainsString('Done B', $html);
    }

    public function test_the_dismiss_all_button_only_appears_for_several_finished_jobs(): void
    {
        $this->progress('a')->complete()->send();
        $this->assertStringNotContainsString('Dismiss all finished', Livewire::test(ProgressNotifications::class)->html());

        $this->progress('b')->fail('no')->send();
        $this->assertStringContainsString('Dismiss all finished', Livewire::test(ProgressNotifications::class)->html());
    }

    public function test_a_running_job_cannot_be_dismissed_from_the_tray(): void
    {
        $this->progress('job')->label('Busy')->update(1, 4)->send();

        $this->assertStringNotContainsString('arch-progress-item__dismiss', Livewire::test(ProgressNotifications::class)->html());
    }

    public function test_a_job_that_stopped_reporting_is_shown_as_stalled(): void
    {
        $this->progress('job')->label('Lost')->update(1, 4)->send();
        ArchitectProgress::query()->update(['updated_at' => now()->subMinutes(30)]);

        $html = Livewire::test(ProgressNotifications::class)->html();

        $this->assertStringContainsString('data-state="stalled"', $html);
        $this->assertStringContainsString('the job may have stopped', $html);
        $this->assertStringContainsString('arch-progress-item__dismiss', $html);
    }

    public function test_it_polls_quickly_while_something_runs_and_slowly_otherwise(): void
    {
        Config::set('architect.progress.poll_interval', 3);
        Config::set('architect.progress.idle_poll_interval', 20);

        $idle = Livewire::test(ProgressNotifications::class)->html();
        $this->assertStringContainsString('data-active="false"', $idle);
        $this->assertStringContainsString('architectProgressTray({ fast: 3, idle: 20 })', $idle);

        $this->progress('job')->update(1, 4)->send();
        $this->assertStringContainsString('data-active="true"', Livewire::test(ProgressNotifications::class)->html());

        ArchitectProgress::query()->update(['updated_at' => now()->subMinutes(30)]);
        $this->assertStringContainsString('data-active="false"', Livewire::test(ProgressNotifications::class)->html(), 'a stalled job does not keep the fast poll going');
    }

    public function test_a_page_can_ask_for_an_immediate_check_with_a_window_event(): void
    {
        $this->assertStringContainsString('x-on:architect:progress:poll.window="boost()"', Livewire::test(ProgressNotifications::class)->html());
    }

    public function test_the_import_wizard_starts_a_fast_poll_when_committing(): void
    {
        $view = (string) file_get_contents(__DIR__.'/../../resources/views/table/import-wizard.blade.php');

        $this->assertMatchesRegularExpression('/wire:click="commitImport"\s+x-on:click="\$dispatch\(\'architect:progress:poll\'\)"/', $view);
    }

    public function test_the_tray_shows_at_most_max_items_newest_first(): void
    {
        Config::set('architect.progress.max_items', 2);
        foreach (['one', 'two', 'three'] as $i => $key) {
            $this->progress($key)->label(ucfirst($key))->update(1, 4)->send();
            ArchitectProgress::query()->where('key', $key)->update(['updated_at' => now()->addSeconds($i)]);
        }

        $html = Livewire::test(ProgressNotifications::class)->html();

        $this->assertStringContainsString('Three', $html);
        $this->assertStringContainsString('Two', $html);
        $this->assertStringNotContainsString('One', $html);
    }

    public function test_inline_layout_shows_only_the_requested_keys_and_keeps_finished_jobs(): void
    {
        $this->progress('export-42')->label('This export')->complete()->send();
        $this->progress('other')->label('Another job')->update(1, 4)->send();
        $this->travel(5)->minutes();

        $html = Livewire::test(ProgressNotifications::class, ['layout' => 'inline', 'keys' => ['export-42']])->html();

        $this->assertStringContainsString('data-layout="inline"', $html);
        $this->assertStringContainsString('This export', $html);
        $this->assertStringNotContainsString('Another job', $html);
        $this->assertStringNotContainsString('data-position', $html);
    }

    public function test_the_tray_corner_is_configurable(): void
    {
        Config::set('architect.progress.position', 'top-right');

        $this->assertStringContainsString('data-position="top-right"', Livewire::test(ProgressNotifications::class)->html());
    }

    public function test_it_renders_nothing_when_disabled(): void
    {
        $this->progress('job')->label('Hidden')->update(1, 4)->send();
        Config::set('architect.progress.enabled', false);

        $html = Livewire::test(ProgressNotifications::class)->html();

        $this->assertStringNotContainsString('Hidden', $html);
        $this->assertStringNotContainsString('architectProgressTray', $html);
    }

    public function test_labels_are_escaped(): void
    {
        $this->progress('job')->label('<img src=x onerror=alert(1)>')->message('<script>x</script>')->update(1, 2)->send();

        $html = Livewire::test(ProgressNotifications::class)->html();

        $this->assertStringNotContainsString('<img src=x', $html);
        $this->assertStringNotContainsString('<script>x</script>', $html);
    }

    public function test_the_component_is_registered_for_blade_use(): void
    {
        $this->progress('job')->label('Via tag')->update(1, 2)->send();

        $html = Blade::render('<livewire:architect-progress-notifications />');

        $this->assertStringContainsString('arch-progress-notifications', $html);
    }
}
