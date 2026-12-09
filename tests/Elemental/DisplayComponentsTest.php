<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Elemental;

use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Blade;
use PHPUnit\Framework\Attributes\Test;

final class DisplayComponentsTest extends TestCase
{
    #[Test]
    public function named_avatars_have_one_accessible_image_name(): void
    {
        $initials = Blade::render('<x-architect::avatar name="Jane Doe" size="lg" />');
        $image = Blade::render('<x-architect::avatar src="/jane.jpg" name="Jane Doe" />');

        self::assertStringContainsString('role="img" aria-label="Jane Doe"', $initials);
        self::assertStringContainsString('aria-hidden="true"', $initials);
        self::assertStringContainsString('data-size="lg"', $initials);
        self::assertStringContainsString('role="img" aria-label="Jane Doe"', $image);
        self::assertStringContainsString('alt="" aria-hidden="true"', $image);
    }

    #[Test]
    public function an_unnamed_avatar_image_is_decorative(): void
    {
        $html = Blade::render('<x-architect::avatar src="/anonymous.jpg" />');

        self::assertStringNotContainsString('role="img"', $html);
        self::assertStringContainsString('alt="" aria-hidden="true"', $html);
    }

    #[Test]
    public function timeline_items_are_exposed_as_a_list_and_hide_visual_decoration(): void
    {
        $html = Blade::render(<<<'BLADE'
            <x-architect::timeline aria-label="Recent activity">
                <x-architect::timeline-item title="Created" timestamp="Today" icon="fas fa-plus" />
                <x-architect::timeline-item title="Updated" timestamp="Now" :is-last="true" />
            </x-architect::timeline>
            BLADE);

        self::assertStringContainsString('class="arch-timeline" role="list" aria-label="Recent activity"', $html);
        self::assertSame(2, substr_count($html, 'role="listitem"'));
        self::assertSame(2, substr_count($html, 'class="arch-timeline-item__indicator" aria-hidden="true"'));
        self::assertStringContainsString('class="arch-timeline-item__connector" aria-hidden="true"', $html);
        self::assertStringContainsString('data-last="true"', $html);
    }

    #[Test]
    public function empty_state_announces_its_message_without_making_actions_part_of_the_live_region(): void
    {
        $html = Blade::render(<<<'BLADE'
            <x-architect::empty-state title="No members" description="Add one to get started.">
                <x-slot:action><button type="button">Add member</button></x-slot:action>
            </x-architect::empty-state>
            BLADE);

        self::assertStringContainsString('class="arch-empty-state__message" role="status" aria-live="polite"', $html);
        self::assertStringContainsString('aria-hidden="true"', $html);
        self::assertStringContainsString('No members', $html);
        self::assertStringContainsString('Add member', $html);
        self::assertSame(1, preg_match('/<div class="arch-empty-state__message" role="status" aria-live="polite">(.*?)<\/div>/s', $html, $message));
        self::assertStringNotContainsString('<button', $message[1]);
    }
}
