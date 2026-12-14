<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Elemental;

use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\ViewException;
use InvalidArgumentException;

class AlertDialogTest extends TestCase
{
    public function test_it_is_a_native_modal_alert_dialog_that_ignores_outside_clicks_but_honours_escape(): void
    {
        $html = Blade::render('<x-architect::alert-dialog name="delete-x" title="Delete project?" description="This cannot be undone." confirm-label="Delete" action="destroy" />');

        $this->assertStringContainsString('x-data="architectDialog(true, true)"', $html);
        $this->assertStringContainsString('role="alertdialog"', $html);
        $this->assertStringContainsString('aria-describedby="arch-alert-dialog-delete-x-description"', $html);
        $this->assertStringContainsString('id="arch-alert-dialog-delete-x-description"', $html);
        $this->assertStringContainsString('@keydown.escape.stop.prevent="open = false"', $html);
        $this->assertStringNotContainsString('@click.self', $html);
        $this->assertStringNotContainsString('backdrop($event)', $html);
        $this->assertStringContainsString('x-on:architect:modal:open:delete-x.window', $html);
        $this->assertStringContainsString('wire:click="destroy"', $html);
        $this->assertStringContainsString("\$dispatch('architect:alert-dialog:confirm', { name: 'delete-x' })", $html);
    }

    public function test_focus_starts_on_the_safe_choice(): void
    {
        $destructive = Blade::render('<x-architect::alert-dialog name="a" title="T" description="D" confirm-label="Delete" />');
        $this->assertMatchesRegularExpression('/x-on:click="open = false"\s+autofocus\s*>Cancel</', $destructive);
        $this->assertStringContainsString('data-color="danger"', $destructive);

        $safe = Blade::render('<x-architect::alert-dialog name="a" title="T" description="D" confirm-label="OK" :destructive="false" />');
        $this->assertMatchesRegularExpression('/autofocus\s*>OK</', $safe);
        $this->assertDoesNotMatchRegularExpression('/autofocus\s*>Cancel</', $safe);
    }

    public function test_modal_keeps_its_defaults_and_validates_the_new_options(): void
    {
        $modal = Blade::render('<x-architect::modal name="m">Body</x-architect::modal>');
        $this->assertStringContainsString('role="dialog"', $modal);
        $this->assertStringContainsString('@click.self="open = false"', $modal);

        $locked = Blade::render('<x-architect::modal name="m" :outside-dismissable="false">Body</x-architect::modal>');
        $this->assertStringNotContainsString('@click.self', $locked);
        $this->assertStringContainsString('data-dismissable="true"', $locked);

        foreach ([
            '<x-architect::modal name="m" role="menu" />',
            '<x-architect::alert-dialog name="a b" title="T" description="D" confirm-label="OK" />',
            '<x-architect::alert-dialog name="a" title="" description="D" confirm-label="OK" />',
            '<x-architect::alert-dialog name="a" title="T" description="D" confirm-label="OK" action="1bad" />',
        ] as $template) {
            try {
                Blade::render($template);
                $this->fail("Expected failure: {$template}");
            } catch (ViewException $exception) {
                $cause = $exception;
                while ($cause->getPrevious() !== null) {
                    $cause = $cause->getPrevious();
                }
                $this->assertInstanceOf(InvalidArgumentException::class, $cause);
            }
        }
    }
}
