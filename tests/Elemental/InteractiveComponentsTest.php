<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Elemental;

use Entelechy\Architect\Elemental\ChoiceItems;
use Entelechy\Architect\Elemental\MenuItems;
use Entelechy\Architect\Elemental\NavItems;
use Entelechy\Architect\Elemental\QuestionnaireItems;
use Entelechy\Architect\Mcp\Support\ComponentCatalogue;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\ViewException;
use InvalidArgumentException;

class InteractiveComponentsTest extends TestCase
{
    public function test_a_menu_renders_menu_roles_submenus_checkboxes_and_safe_links(): void
    {
        $html = Blade::render('<x-architect::menu label="Actions" name="docs" :items="$items" />', ['items' => [
            ['label' => 'Account', 'heading' => true],
            ['label' => 'Profile', 'href' => '/profile', 'shortcut' => '⇧P'],
            ['label' => 'Share', 'children' => [['label' => 'Copy link', 'value' => 'copy', 'event' => 'docs:copy']]],
            ['label' => 'Archived', 'checked' => true],
            '-',
            ['label' => 'Delete', 'color' => 'danger', 'disabled' => true],
        ]]);

        $this->assertStringContainsString('aria-haspopup="menu"', $html);
        $this->assertStringContainsString('x-on:keyup.space.prevent', $html);
        $this->assertSame(2, substr_count($html, 'role="menu"'));
        $this->assertStringContainsString('role="menuitemcheckbox"', $html);
        $this->assertStringContainsString('aria-checked="true"', $html);
        $this->assertStringContainsString('<a role="menuitem" tabindex="-1" class="arch-menu__item" href="/profile"', $html);
        $this->assertStringContainsString('data-event="docs:copy"', $html);
        $this->assertStringContainsString('role="separator"', $html);
        $this->assertMatchesRegularExpression('/aria-disabled="true"/', $html);
    }

    public function test_a_menubar_wraps_menus_as_menuitems(): void
    {
        $html = Blade::render('<x-architect::menubar label="App" :menus="[[\'label\' => \'File\', \'items\' => [[\'label\' => \'New\']]], [\'label\' => \'Edit\', \'items\' => [[\'label\' => \'Undo\']]]]" />');

        $this->assertStringContainsString('role="menubar" aria-label="App"', $html);
        $this->assertSame(2, substr_count($html, 'data-menubar-trigger'));
        $this->assertStringContainsString('role="menuitem" data-menubar-trigger', $html);
    }

    public function test_item_validators_refuse_unsafe_and_malformed_input(): void
    {
        $bad = [
            fn () => MenuItems::normalise([]),
            fn () => MenuItems::normalise([['label' => 'x', 'href' => 'javascript:alert(1)']]),
            fn () => MenuItems::normalise([['label' => 'x', 'event' => 'a b']]),
            fn () => MenuItems::normalise([['label' => 'x', 'children' => [['label' => 'y']], 'href' => '/z']]),
            fn () => MenuItems::normalise([['label' => 'a', 'children' => [['label' => 'b', 'children' => [['label' => 'c', 'children' => [['label' => 'd']]]]]]]]),
            fn () => MenuItems::normalise([['label' => '']]),
            fn () => ChoiceItems::normalise([['value' => 'a', 'label' => 'A'], ['value' => 'a', 'label' => 'B']]),
            fn () => ChoiceItems::normalise([['value' => 'a', 'label' => 'A', 'href' => 'javascript:x']]),
            fn () => NavItems::normalise([['label' => 'x']]),
            fn () => NavItems::normalise([['label' => 'x', 'href' => '/a', 'children' => [['label' => 'y', 'href' => '/b']]]]),
            fn () => QuestionnaireItems::normalise([['name' => 'q', 'prompt' => 'P', 'choices' => []]]),
            fn () => QuestionnaireItems::normalise([['name' => 'q', 'prompt' => 'P', 'type' => 'text', 'choices' => [['value' => 'a', 'label' => 'A']]]]),
            fn () => QuestionnaireItems::normalise([['name' => 'q', 'prompt' => 'P', 'choices' => [['value' => '__other__', 'label' => 'A']]]]),
        ];
        foreach ($bad as $index => $call) {
            try {
                $call();
                $this->fail("Expected case {$index} to fail.");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame('United Kingdom', ChoiceItems::normalise(['gb' => 'United Kingdom'])[0]['label']);
    }

    public function test_command_menu_and_combobox_expose_the_combobox_pattern_and_post_values(): void
    {
        $command = Blade::render('<x-architect::command-menu label="Commands" name="cmd" :items="[[\'value\' => \'a\', \'label\' => \'New\', \'group\' => \'File\']]" />');
        $this->assertStringContainsString('role="combobox" aria-expanded="true" aria-autocomplete="list"', $command);
        $this->assertStringContainsString('role="listbox"', $command);
        $this->assertStringContainsString('aria-activedescendant', $command);
        $this->assertStringContainsString('role="status" aria-live="polite"', $command);

        $combobox = Blade::render('<x-architect::combobox label="Tags" name="tags" :multiple="true" :allow-custom="true" :options="[\'a\' => \'Alpha\']" :value="[\'a\']" />');
        $this->assertStringContainsString('aria-multiselectable="true"', $combobox);
        $this->assertStringContainsString('role="combobox"', $combobox);
        $this->assertStringContainsString('wire:ignore', $combobox);
        $this->assertStringContainsString('aria-label="Show options"', $combobox);

        foreach (['<x-architect::combobox label="" name="a" :options="[\'a\' => \'A\']" />', '<x-architect::combobox label="L" name="a" :options="[\'a\' => \'A\']" value="zzz" />', '<x-architect::command-menu label="L" name="a b" :items="[]" />'] as $template) {
            $this->assertFails($template);
        }
    }

    public function test_input_group_and_date_picker_render_and_validate(): void
    {
        $group = Blade::render('<x-architect::input-group :invalid="true"><x-slot:prefix>https://</x-slot:prefix><input aria-label="Site"><x-slot:suffix>.com</x-slot:suffix></x-architect::input-group>');
        $this->assertStringContainsString('data-invalid="true"', $group);
        $this->assertStringContainsString('data-position="start"', $group);
        $this->assertStringContainsString('data-position="end"', $group);

        $picker = Blade::render('<x-architect::date-picker label="Stay" name="stay" mode="range" :value="[\'start\' => \'2026-12-03\', \'end\' => \'2026-12-06\']" />');
        $this->assertStringContainsString('aria-haspopup="dialog"', $picker);
        $this->assertStringContainsString('role="dialog"', $picker);
        $this->assertStringContainsString('x-data="architectDateCalendar(', $picker);
        $this->assertStringContainsString('x-data="architectDatePicker(', $picker);

        $this->assertFails('<x-architect::date-picker label="d" name="d" value="2026-02-30" />');
        $this->assertFails('<x-architect::input-group size="huge">x</x-architect::input-group>');
    }

    public function test_sidebar_layout_renders_rail_and_drawer_navigation_with_the_current_page(): void
    {
        $html = Blade::render('<x-architect::sidebar-layout label="Main" name="main" storage-key="app.sidebar" :items="$items">Page</x-architect::sidebar-layout>', ['items' => [
            ['label' => 'Home', 'href' => '/', 'icon' => 'fas fa-house', 'active' => true],
            ['label' => 'Projects', 'children' => [['label' => 'All', 'href' => '/p', 'active' => true], ['label' => 'Archived', 'href' => '/a', 'badge' => '3']]],
            ['label' => 'Billing', 'href' => '/b', 'disabled' => true],
        ]]);

        $this->assertStringContainsString('<nav aria-label="Main" class="arch-sidebar__nav">', $html);
        $this->assertSame(4, substr_count($html, 'aria-current="page"'), 'two current links, each in the rail and the drawer');
        $this->assertMatchesRegularExpression('/<details class="arch-sidebar__group"\s+open\s*>/', $html);
        $this->assertStringContainsString('aria-disabled="true"', $html);
        $this->assertStringContainsString('<dialog class="arch-drawer arch-sidebar-drawer"', $html);
        $this->assertStringContainsString('architect:drawer:open:sidebar-main', $html);
        $this->assertStringContainsString('app.sidebar', $html);
        $this->assertFails('<x-architect::sidebar-layout label="Main" name="main" :items="[[\'label\' => \'x\']]" />');
    }

    public function test_questionnaire_renders_native_choices_progress_and_hidden_fields(): void
    {
        $html = Blade::render('<x-architect::questionnaire label="Feedback" name="fb" :items="$items" />', ['items' => [
            ['name' => 'dir', 'prompt' => 'Next?', 'required' => true, 'choices' => [['value' => 'a', 'label' => 'A', 'description' => 'First']], 'other' => ['label' => 'Another']],
            ['name' => 'ctx', 'prompt' => 'Context?', 'type' => 'multiple', 'choices' => [['value' => 'x', 'label' => 'X']]],
            ['name' => 'note', 'prompt' => 'Notes?', 'type' => 'text', 'maxLength' => 50],
        ]]);

        $this->assertStringContainsString('role="group" aria-label="Feedback"', $html);
        $this->assertStringContainsString('type="radio"', $html);
        $this->assertStringContainsString('type="checkbox"', $html);
        $this->assertStringContainsString('<textarea', $html);
        $this->assertStringContainsString('maxlength="50"', $html);
        $this->assertStringContainsString('aria-hidden="true">1</kbd>', $html);
        $this->assertStringContainsString('role="alert"', $html);
        $this->assertStringContainsString('form="', $html);
        $this->assertStringContainsString('wire:ignore', $html);
        $this->assertStringNotContainsString(' hidden>', $html, 'x-show alone must hide later questions');
        $this->assertFails('<x-architect::questionnaire label="" name="a" :items="[]" />');
    }

    public function test_the_components_are_discoverable(): void
    {
        $tags = array_column((new ComponentCatalogue)->blade(), 'tag');

        foreach (['menu', 'menubar', 'command-menu', 'combobox', 'input-group', 'date-picker', 'sidebar-layout', 'questionnaire', 'chart-data', 'navigation-menu'] as $name) {
            $this->assertContains("<x-architect::{$name}>", $tags);
        }
    }

    public function test_command_menu_and_combobox_accept_a_validated_remote_source(): void
    {
        $command = Blade::render('<x-architect::command-menu label="People" name="p" source="/api/people?team=a" param="term" :min-chars="2" :debounce="100" />');
        $this->assertStringContainsString('people?team=a', $command);
        $this->assertStringContainsString('\u0022param\u0022:\u0022term\u0022', $command);
        $this->assertStringContainsString('x-bind:aria-busy', $command);

        $combobox = Blade::render('<x-architect::combobox label="Assignee" name="a" source="https://example.com/people" value="ada" />');
        $this->assertStringContainsString('role="combobox"', $combobox);

        foreach ([
            '<x-architect::command-menu label="L" name="a" source="javascript:alert(1)" />',
            '<x-architect::command-menu label="L" name="a" source="mailto:a@example.com" />',
            '<x-architect::command-menu label="L" name="a" source="/s" param="a b" />',
            '<x-architect::combobox label="L" name="a" source="/s" :debounce="99999" />',
            '<x-architect::command-menu label="L" name="a" :items="[]" />',
        ] as $template) {
            $this->assertFails($template);
        }
        $this->assertSame([], ChoiceItems::normalise([], true));
    }

    public function test_navigation_menu_renders_disclosure_navigation_and_rejects_unsafe_links(): void
    {
        $html = Blade::render('<x-architect::navigation-menu label="Main" :items="$items" />', ['items' => [
            ['label' => 'Product', 'panel' => [['heading' => 'Build', 'links' => [['label' => 'Forms', 'href' => '/forms', 'description' => 'Fields', 'active' => true]]]]],
            ['label' => 'Pricing', 'href' => '/pricing'],
        ]]);

        $this->assertStringContainsString('<nav', $html);
        $this->assertStringContainsString('aria-label="Main"', $html);
        $this->assertStringContainsString('aria-expanded', $html);
        $this->assertStringContainsString('aria-current="page"', $html);
        $this->assertStringNotContainsString('role="menu"', $html);

        $this->assertFails('<x-architect::navigation-menu label="Main" :items="[[\'label\' => \'A\', \'href\' => \'javascript:alert(1)\']]" />');
        $this->assertFails('<x-architect::navigation-menu label="Main" :items="[[\'label\' => \'A\']]" />');
        $this->assertFails('<x-architect::navigation-menu label="" :items="[[\'label\' => \'A\', \'href\' => \'/a\']]" />');
    }

    public function test_the_date_picker_name_contains_its_visible_text(): void
    {
        // WCAG 2.5.3 (Label in Name): the accessible name must include the words the button shows.
        $html = Blade::render('<x-architect::date-picker label="Delivery date" name="d" placeholder="Pick a date" />');

        $this->assertStringContainsString('aria-label="Delivery date: Pick a date"', $html);
    }

    public function test_sidebar_headings_stay_plain_list_items(): void
    {
        $html = Blade::render('<x-architect::sidebar-layout label="Main" name="s" :items="$items">x</x-architect::sidebar-layout>', ['items' => [
            ['label' => 'Section', 'heading' => true],
            ['label' => 'Home', 'href' => '/'],
        ]]);

        $this->assertStringContainsString('class="arch-sidebar__heading"', $html);
        $this->assertStringNotContainsString('role="presentation"', $html);
    }

    private function assertFails(string $template): void
    {
        try {
            Blade::render($template);
            $this->fail("Expected failure: {$template}");
        } catch (ViewException $exception) {
            $cause = $exception;
            while ($cause->getPrevious() !== null) {
                $cause = $cause->getPrevious();
            }
            $this->assertInstanceOf(InvalidArgumentException::class, $cause, $template);
        }
    }
}
