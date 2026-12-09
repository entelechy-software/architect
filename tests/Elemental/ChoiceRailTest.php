<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Elemental;

use DOMDocument;
use DOMXPath;
use Entelechy\Architect\Mcp\Support\ComponentCatalogue;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\ViewException;
use InvalidArgumentException;

class ChoiceRailTest extends TestCase
{
    public function test_native_radio_group_renders_selection_disabled_values_and_livewire_binding(): void
    {
        $html = Blade::render(<<<'BLADE'
            <x-architect::choice-rail label="View" name="view" :options="$options" value="0"
                :disabled-options="['members']" :required="true" wire:model.live="view" id="view-choice" />
        BLADE, ['options' => ['0' => 'Overview <all>', 'activity' => 'Activity', 'members' => 'Members']]);

        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        try {
            $document->loadHTML($html);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        $xpath = new DOMXPath($document);
        $this->assertSame(1, $xpath->query("//fieldset[@id='view-choice']/legend[text()='View']")->length);
        $this->assertSame(3, $xpath->query("//fieldset//input[@type='radio' and @name='view' and @required and @*[name()='wire:model.live']='view']")->length);
        $this->assertSame(1, $xpath->query("//input[@value='0' and @checked]/following-sibling::span[text()='Overview <all>']")->length);
        $this->assertSame(1, $xpath->query("//input[@value='members' and @disabled]")->length);
        $this->assertStringNotContainsString('wire:model.live="view" id="view-choice"', $html);
        $this->assertContains('<x-architect::choice-rail>', array_column((new ComponentCatalogue)->blade(), 'tag'));
    }

    public function test_loading_and_disabled_groups_are_not_interactive(): void
    {
        app('translator')->addLines(['architect.loading' => 'Preparing choices'], 'test', 'architect');
        app()->setLocale('test');

        $html = Blade::render(<<<'BLADE'
            <x-architect::choice-rail label="View" name="view" :options="['a' => 'A']" :loading="true" />
            <x-architect::choice-rail label="Other" name="other" :options="['a' => 'A']" :disabled="true" />
        BLADE);
        $this->assertStringContainsString('aria-busy="true"', $html);
        $this->assertStringContainsString('role="status"', $html);
        $this->assertStringContainsString('Preparing choices', $html);
        $this->assertSame(2, substr_count($html, 'fieldset class="arch-choice-rail"'));
        $this->assertSame(2, substr_count($html, 'disabled'));
    }

    public function test_invalid_inputs_fail_explicitly(): void
    {
        foreach ([
            '<x-architect::choice-rail label="" name="view" :options="[\'a\' => \'A\']" />',
            '<x-architect::choice-rail label="View" name="view" />',
            '<x-architect::choice-rail label="View" name="view" :options="[\'a\' => \'\']" />',
            '<x-architect::choice-rail label="View" name="view" :options="[\'a\' => \'A\']" value="b" />',
            '<x-architect::choice-rail label="View" name="view" :options="[\'a\' => \'A\']" :disabled-options="[\'b\']" />',
        ] as $template) {
            try {
                Blade::render($template);
                $this->fail('Invalid choice rail configuration should fail.');
            } catch (ViewException $exception) {
                $cause = $exception;
                while ($cause instanceof ViewException && $cause->getPrevious() !== null) {
                    $cause = $cause->getPrevious();
                }
                $this->assertInstanceOf(InvalidArgumentException::class, $cause);
            }
        }
    }
}
