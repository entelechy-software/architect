<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Notifications;

use Entelechy\Architect\Architect;
use Entelechy\Architect\Notifications\Models\ArchitectNotification;
use Entelechy\Architect\Notifications\Models\ArchitectProgress;
use Entelechy\Architect\Notifications\ProgressBuilder;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Auth\GenericUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Config;
use InvalidArgumentException;

class ProgressBuilderTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        ProgressBuilder::resetThrottle();
        Config::set('architect.progress.throttle_ms', 0);
    }

    private function row(string $key = 'job', int $recipient = 1): ?ArchitectProgress
    {
        return ArchitectProgress::query()->where('recipient_id', $recipient)->where('key', $key)->first();
    }

    public function test_it_creates_a_running_row_for_the_recipient(): void
    {
        $saved = Architect::progress('export-1')->for(7)->label('Exporting members…')->update(340, 1200)->send();

        $this->assertNotNull($saved);
        $row = $this->row('export-1', 7);
        $this->assertSame('Exporting members…', $row->label);
        $this->assertSame(340, $row->current);
        $this->assertSame(1200, $row->total);
        $this->assertTrue($row->isRunning());
        $this->assertSame(28, $row->percent());
    }

    public function test_keys_must_be_usable(): void
    {
        foreach (['', str_repeat('x', 192)] as $bad) {
            try {
                ProgressBuilder::make($bad);
                $this->fail('Expected an InvalidArgumentException.');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_a_queued_job_must_say_who_the_progress_is_for(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('->for($user)');

        Architect::progress('orphan')->update(1, 2)->send();
    }

    public function test_it_defaults_to_the_signed_in_user(): void
    {
        $this->actingAs(new GenericUser(['id' => 5]));

        Architect::progress('mine')->update(1, 4)->send();

        $this->assertNotNull($this->row('mine', 5));
    }

    public function test_the_recipient_can_be_a_model_an_id_or_a_numeric_string(): void
    {
        $model = new class extends Model
        {
            protected $attributes = ['id' => 11];
        };

        Architect::progress('a')->for($model)->update(1, 2)->send();
        Architect::progress('b')->for('12')->update(1, 2)->send();
        Architect::progress('c')->for(13)->update(1, 2)->send();

        $this->assertNotNull($this->row('a', 11));
        $this->assertNotNull($this->row('b', 12));
        $this->assertNotNull($this->row('c', 13));
    }

    public function test_one_row_per_recipient_and_key(): void
    {
        Architect::progress('job')->for(1)->update(1, 10)->send();
        Architect::progress('job')->for(1)->update(5, 10)->send();
        Architect::progress('job')->for(2)->update(9, 10)->send();

        $this->assertSame(2, ArchitectProgress::query()->count());
        $this->assertSame(5, $this->row('job', 1)->current);
        $this->assertSame(9, $this->row('job', 2)->current);
    }

    public function test_the_total_is_kept_and_the_amount_never_exceeds_it(): void
    {
        Architect::progress('job')->for(1)->update(1, 100)->send();
        Architect::progress('job')->for(1)->update(40)->send();
        $this->assertSame(100, $this->row()->total);
        $this->assertSame(40, $this->row()->current);

        Architect::progress('job')->for(1)->update(500)->send();
        $this->assertSame(100, $this->row()->current);

        Architect::progress('job')->for(1)->update(-3)->send();
        $this->assertSame(0, $this->row()->current);
    }

    public function test_an_unknown_total_has_no_percentage(): void
    {
        Architect::progress('job')->for(1)->update(12)->send();
        $this->assertNull($this->row()->percent());

        Architect::progress('job')->for(1)->update(50, 100)->send();
        $this->assertSame(50, $this->row()->percent());

        Architect::progress('job')->for(1)->indeterminate()->send();
        $this->assertNull($this->row()->total);
        $this->assertNull($this->row()->percent());
    }

    public function test_completing_fills_the_bar_stamps_the_time_and_keeps_the_link(): void
    {
        Architect::progress('job')->for(1)->label('Export')->update(30, 100)->send();
        Architect::progress('job')->for(1)->complete('Export ready')->url('/downloads/x.csv', 'Download')->send();

        $row = $this->row();
        $this->assertTrue($row->isCompleted());
        $this->assertSame(100, $row->current);
        $this->assertSame(100, $row->percent());
        $this->assertSame('Export ready', $row->message);
        $this->assertSame('/downloads/x.csv', $row->action_url);
        $this->assertSame('Download', $row->action_label);
        $this->assertNotNull($row->finished_at);
        $this->assertSame('Export', $row->label, 'unmentioned fields are kept');
    }

    public function test_failing_records_the_reason_and_resurfaces_a_dismissed_entry(): void
    {
        Architect::progress('job')->for(1)->update(1, 10)->send();
        $this->row()->update(['dismissed_at' => now()]);

        Architect::progress('job')->for(1)->fail('Disk full')->send();

        $row = $this->row();
        $this->assertTrue($row->isFailed());
        $this->assertSame('Disk full', $row->message);
        $this->assertNull($row->dismissed_at);
        $this->assertNotNull($row->finished_at);
    }

    public function test_updates_to_a_dismissed_running_job_stay_dismissed(): void
    {
        Architect::progress('job')->for(1)->update(1, 10)->send();
        $this->row()->update(['dismissed_at' => now()]);

        Architect::progress('job')->for(1)->update(2, 10)->send();

        $this->assertNotNull($this->row()->dismissed_at);
    }

    public function test_starting_a_finished_key_again_shows_it_afresh(): void
    {
        Architect::progress('job')->for(1)->label('Run')->message('old')->update(10, 10)->send();
        Architect::progress('job')->for(1)->complete()->send();
        $this->row()->update(['dismissed_at' => now()]);

        Architect::progress('job')->for(1)->update(1, 50)->send();

        $row = $this->row();
        $this->assertTrue($row->isRunning());
        $this->assertSame(1, $row->current);
        $this->assertNull($row->finished_at);
        $this->assertNull($row->dismissed_at);
        $this->assertNull($row->message, 'the old message does not leak into the new run');
    }

    public function test_message_can_be_updated_alongside_progress(): void
    {
        Architect::progress('job')->for(1)->update(1, 10)->message('Chunk 1 of 10')->send();
        Architect::progress('job')->for(1)->update(2, 10)->message('Chunk 2 of 10')->send();

        $this->assertSame('Chunk 2 of 10', $this->row()->message);
    }

    public function test_running_updates_are_throttled_but_finishing_never_is(): void
    {
        Config::set('architect.progress.throttle_ms', 60000);

        $this->assertNotNull(Architect::progress('job')->for(1)->update(1, 10)->send(), 'the first write always goes through');
        $this->assertNull(Architect::progress('job')->for(1)->update(2, 10)->send());
        $this->assertSame(1, $this->row()->current);

        $this->assertNotNull(Architect::progress('job')->for(1)->complete()->send());
        $this->assertTrue($this->row()->isCompleted());

        $this->assertNotNull(Architect::progress('job')->for(1)->update(1, 10)->send(), 'finishing resets the throttle for the next run');
    }

    public function test_the_throttle_is_per_recipient_and_key_and_can_be_overridden(): void
    {
        Config::set('architect.progress.throttle_ms', 60000);

        Architect::progress('a')->for(1)->update(1, 10)->send();

        $this->assertNotNull(Architect::progress('b')->for(1)->update(1, 10)->send());
        $this->assertNotNull(Architect::progress('a')->for(2)->update(1, 10)->send());
        $this->assertNotNull(Architect::progress('a')->for(1)->update(2, 10)->throttle(0)->send());
        $this->assertSame(2, $this->row('a')->current);
    }

    public function test_it_does_nothing_when_disabled(): void
    {
        Config::set('architect.progress.enabled', false);

        $this->assertNull(Architect::progress('job')->for(1)->update(1, 2)->send());
        $this->assertSame(0, ArchitectProgress::query()->count());
    }

    public function test_the_builder_is_immutable(): void
    {
        $base = Architect::progress('job')->for(1);
        $base->label('Changed')->update(9, 10);

        $base->update(1, 10)->send();

        $this->assertNull($this->row()->label);
        $this->assertSame(1, $this->row()->current);
    }

    public function test_it_can_also_leave_an_inbox_notification_when_done(): void
    {
        Architect::progress('job')->for(1)->label('Export')->update(1, 2)->notifyWhenDone()->send();
        $this->assertSame(0, ArchitectNotification::query()->count(), 'nothing while it is still running');

        Architect::progress('job')->for(1)->complete('ready')->url('/d', 'Get it')->notifyWhenDone()->send();

        $notification = ArchitectNotification::query()->first();
        $this->assertSame('progress.completed', $notification->type);
        $this->assertSame(1, $notification->recipient_id);
        $this->assertSame('/d', $notification->action_url);
        $this->assertSame('success', $notification->data['severity']);
        $this->assertStringContainsString('Export', $notification->data['message']);

        Architect::progress('other')->for(1)->label('Import')->fail('bad file')->notifyWhenDone()->send();
        $failed = ArchitectNotification::query()->where('type', 'progress.failed')->first();
        $this->assertSame('danger', $failed->data['severity']);
        $this->assertStringContainsString('bad file', $failed->data['message']);
    }

    public function test_no_inbox_notification_unless_asked(): void
    {
        Architect::progress('job')->for(1)->complete()->send();

        $this->assertSame(0, ArchitectNotification::query()->count());
    }

    public function test_stale_and_prunable_rows(): void
    {
        Architect::progress('old')->for(1)->update(1, 2)->send();
        $row = $this->row('old');
        $this->assertFalse($row->isStale());

        ArchitectProgress::query()->update(['updated_at' => now()->subMinutes(30)]);
        $this->assertTrue($row->fresh()->isStale());
        $this->assertSame(0, ArchitectProgress::query()->where('updated_at', '<', now()->subHours(24))->count());

        ArchitectProgress::query()->update(['updated_at' => now()->subHours(30)]);
        Architect::progress('new')->for(1)->update(1, 2)->send();

        $this->assertSame(['old'], (new ArchitectProgress)->prunable()->pluck('key')->all());
    }
}
