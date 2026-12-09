<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Elemental;

use Entelechy\Architect\Architect;
use Entelechy\Architect\Elemental\Popover;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\HtmlString;
use InvalidArgumentException;

class PopoverTest extends TestCase
{
    public function test_it_has_sensible_defaults(): void
    {
        $popover = Popover::make('help');

        $this->assertSame('help', $popover->getName());
        $this->assertSame('arch-popover-help', $popover->getId());
        $this->assertSame('button', $popover->getTriggerType());
        $this->assertSame('bottom', $popover->getPlacement());
        $this->assertSame('click', $popover->getOpenOn());
        $this->assertTrue($popover->dismissesOnClickOutside());
        $this->assertTrue($popover->dismissesOnEscape());
        $this->assertTrue($popover->hasArrow());
        $this->assertFalse($popover->hasCloseButton());
        $this->assertNull($popover->getTitle());
    }

    public function test_the_builder_is_immutable(): void
    {
        $base = Popover::make('help');
        $configured = $base->placement('top')->title('Hi')->closeButton()->openOn('hover');

        $this->assertSame('bottom', $base->getPlacement());
        $this->assertNull($base->getTitle());
        $this->assertFalse($base->hasCloseButton());
        $this->assertSame('click', $base->getOpenOn());
        $this->assertSame('top', $configured->getPlacement());
    }

    public function test_the_name_is_used_in_ids_and_event_names_so_it_is_restricted(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Popover::make('has space"');
    }

    public function test_an_empty_name_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Popover::make('');
    }

    public function test_unknown_placements_triggers_and_modes_are_rejected(): void
    {
        foreach ([
            fn () => Popover::make('a')->placement('middle'),
            fn () => Popover::make('a')->trigger('link'),
            fn () => Popover::make('a')->openOn('focus'),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('Expected an InvalidArgumentException.');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_every_documented_placement_is_accepted(): void
    {
        foreach (Popover::PLACEMENTS as $placement) {
            $this->assertSame($placement, Popover::make('a')->placement($placement)->getPlacement());
        }
    }

    public function test_icon_names_are_normalised_to_font_awesome_classes(): void
    {
        $icon = fn (?string $name) => Popover::make('a')->trigger('icon', icon: $name)->getTriggerIcon();

        $this->assertSame('fas fa-circle-info', $icon(null));
        $this->assertSame('fas fa-info-circle', $icon('info-circle'));
        $this->assertSame('fas fa-circle-info', $icon('fas fa-circle-info'));
        $this->assertSame('fa-regular fa-circle-question', $icon('fa-regular fa-circle-question'));
    }

    public function test_the_icon_trigger_has_an_accessible_name(): void
    {
        app('translator')->addLines([
            'architect.popover_more_information' => 'More information',
        ], 'en', 'architect');

        $default = Popover::make('a')->trigger('icon')->render();
        $custom = Popover::make('a')->trigger('icon', label: 'Field help')->render();

        $this->assertStringContainsString('aria-label="More information"', $default);
        $this->assertStringContainsString('aria-label="Field help"', $custom);
    }

    public function test_it_renders_a_trigger_and_a_native_popover_panel(): void
    {
        $html = Popover::make('field-help')
            ->trigger('icon', icon: 'info-circle')
            ->placement('top')
            ->content('Explains what this field is for.')
            ->dismissOnClickOutside()
            ->render();

        $this->assertStringContainsString('x-data="architectPopover(', $html);
        $this->assertStringContainsString('data-trigger="icon"', $html);
        $this->assertStringContainsString('fas fa-info-circle', $html);
        $this->assertStringContainsString('id="arch-popover-field-help"', $html);
        $this->assertStringContainsString('popover="manual"', $html);
        $this->assertStringContainsString('role="dialog"', $html);
        $this->assertStringContainsString('Explains what this field is for.', $html);
        $this->assertStringContainsString("placement: 'top'", $html);
    }

    public function test_it_can_be_opened_and_closed_by_name_from_anywhere(): void
    {
        $html = Popover::make('tour')->render();

        $this->assertStringContainsString('x-on:architect:popover:open:tour.window', $html);
        $this->assertStringContainsString('x-on:architect:popover:close:tour.window', $html);
        $this->assertStringContainsString('x-on:architect:popover:toggle:tour.window', $html);
    }

    public function test_it_is_protected_from_livewire_morphing(): void
    {
        $this->assertStringContainsString('wire:ignore', Popover::make('a')->render());
    }

    public function test_icon_and_text_triggers_stay_operable_inside_a_disabled_fieldset(): void
    {
        foreach (['icon', 'text'] as $type) {
            $html = Popover::make('a')->trigger($type, 'Label')->render();

            $this->assertStringContainsString('role="button" tabindex="0" aria-disabled="false" data-keep-focusable', $html);
            $this->assertStringNotContainsString('<button type="button" class="arch-popover__trigger"', $html);
        }

        $this->assertStringContainsString('<button type="button" class="arch-button arch-popover__trigger"', Popover::make('a')->trigger('button', 'Go')->render());
    }

    public function test_the_other_trigger_types(): void
    {
        $button = Popover::make('a')->trigger('button', 'Open')->render();
        $text = Popover::make('a')->trigger('text', 'What is this?')->render();

        $this->assertStringContainsString('data-trigger="button"', $button);
        $this->assertStringContainsString('>Open</button>', $button);
        $this->assertStringContainsString('data-trigger="text"', $text);
        $this->assertStringContainsString('What is this?', $text);
    }

    public function test_plain_string_content_is_escaped(): void
    {
        $html = Popover::make('a')->content('<script>alert(1)</script><b>bold</b>')->render();

        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringNotContainsString('<b>bold</b>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
    }

    public function test_htmlable_content_is_rendered_as_markup(): void
    {
        $html = Popover::make('a')->content(new HtmlString('<a href="/docs">Read the docs</a>'))->render();

        $this->assertStringContainsString('<a href="/docs">Read the docs</a>', $html);
    }

    public function test_closure_and_view_content(): void
    {
        $fromClosure = Popover::make('a')->content(fn () => new HtmlString('<em>lazy</em>'))->render();
        $fromView = Popover::make('a')->content(view()->make('architect::components.icon', ['name' => 'fas fa-star']))->render();

        $this->assertStringContainsString('<em>lazy</em>', $fromClosure);
        $this->assertStringContainsString('fa-star', $fromView);
    }

    public function test_the_closure_is_only_called_when_rendering(): void
    {
        $calls = 0;
        $popover = Popover::make('a')->content(function () use (&$calls) {
            $calls++;

            return 'x';
        });

        $this->assertSame(0, $calls);
        $popover->render();
        $this->assertSame(1, $calls);
    }

    public function test_a_title_labels_the_dialog_and_the_close_button_is_optional(): void
    {
        $plain = Popover::make('a')->render();
        $titled = Popover::make('a')->title('Delivery times')->closeButton()->render();

        $this->assertStringNotContainsString('arch-popover__title', $plain);
        $this->assertStringNotContainsString('arch-popover__close', $plain);
        $this->assertStringContainsString('aria-labelledby="arch-popover-a-title"', $titled);
        $this->assertStringContainsString('id="arch-popover-a-title"', $titled);
        $this->assertStringContainsString('Delivery times', $titled);
        $this->assertStringContainsString('arch-popover__close', $titled);
    }

    public function test_the_arrow_can_be_turned_off(): void
    {
        $this->assertStringContainsString('arch-popover__arrow', Popover::make('a')->render());
        $this->assertStringNotContainsString('arch-popover__arrow', Popover::make('a')->arrow(false)->render());
    }

    public function test_behaviour_options_reach_the_browser_component(): void
    {
        $html = Popover::make('a')->openOn('hover')->dismissOnClickOutside(false)->dismissOnEscape(false)->offset(14)->render();
        $decoded = html_entity_decode($html);

        $this->assertStringContainsString("openOn: 'hover'", $this->jsArgs($decoded));
        $this->assertStringContainsString('dismissOutside: false', $this->jsArgs($decoded));
        $this->assertStringContainsString('dismissEscape: false', $this->jsArgs($decoded));
        $this->assertStringContainsString('offset: 14', $this->jsArgs($decoded));
    }

    public function test_the_width_is_capped_to_the_viewport(): void
    {
        $html = Popover::make('a')->width(400)->render();

        $this->assertStringContainsString('max-width:min(400px, calc(100vw - 1rem))', $html);
        $this->assertSame(120, Popover::make('a')->width(10)->getWidth(), 'a nonsense width is raised to a usable minimum');
    }

    public function test_it_can_be_echoed_and_converted_to_html(): void
    {
        $popover = Popover::make('a')->content('x');

        $this->assertSame($popover->render(), (string) $popover);
        $this->assertSame($popover->render(), $popover->toHtml());
        $this->assertStringContainsString('arch-popover', Blade::render('{{ $p }}', ['p' => $popover]));
    }

    public function test_two_popovers_on_a_page_have_distinct_ids(): void
    {
        $html = Popover::make('one')->render().Popover::make('two')->render();

        $this->assertStringContainsString('id="arch-popover-one"', $html);
        $this->assertStringContainsString('id="arch-popover-two"', $html);
    }

    public function test_the_facade_entry_point_returns_a_popover(): void
    {
        $this->assertInstanceOf(Popover::class, Architect::popover('x'));
        $this->assertSame('x', Architect::popover('x')->getName());
    }

    public function test_the_blade_component_renders_the_same_markup_with_slots(): void
    {
        $html = Blade::render(<<<'BLADE'
            <x-architect::popover name="inline" placement="right" title="Hello" trigger-type="text" label="Open it" :close-button="true">
                <p>Body <strong>markup</strong></p>
            </x-architect::popover>
            BLADE);

        $this->assertStringContainsString('id="arch-popover-inline"', $html);
        $this->assertStringContainsString('data-trigger="text"', $html);
        $this->assertStringContainsString('Open it', $html);
        $this->assertStringContainsString('Hello', $html);
        $this->assertStringContainsString('<strong>markup</strong>', $html);
        $this->assertStringContainsString('arch-popover__close', $html);
        $this->assertStringContainsString('right', $html);
    }

    public function test_the_blade_component_accepts_a_custom_trigger_slot(): void
    {
        $html = Blade::render(<<<'BLADE'
            <x-architect::popover name="custom">
                <x-slot:trigger><button type="button" class="mine">Custom trigger</button></x-slot:trigger>
                Content
            </x-architect::popover>
            BLADE);

        $this->assertStringContainsString('arch-popover__trigger-slot', $html);
        $this->assertStringContainsString('class="mine"', $html);
        $this->assertStringNotContainsString('data-trigger="button"', $html);
    }

    public function test_the_blade_component_rejects_a_bad_placement(): void
    {
        $this->expectException(\Throwable::class);

        Blade::render('<x-architect::popover name="bad" placement="sideways">x</x-architect::popover>');
    }

    private function jsArgs(string $html): string
    {
        preg_match('/architectPopover\(\{(.*?)\}\)"/s', $html, $m);

        return $m[1] ?? '';
    }
}
