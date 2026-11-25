<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Forms;

use Entelechy\Architect\Forms\ArchitectWizardDefinition;
use Entelechy\Architect\Forms\Contracts\ProvidesWizardDefinition;
use Entelechy\Architect\Forms\Fields\TextField;
use Entelechy\Architect\Forms\Livewire\WizardEngine;
use Entelechy\Architect\Forms\WizardBuilder;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Config;
use Livewire\Livewire;

class WizardSubmitValidationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Config::set('app.key', 'base64:'.base64_encode(random_bytes(32)));
        PathWizardDefinition::$saved = null;
    }

    public function test_a_client_cannot_skip_an_earlier_step_by_rewriting_the_current_step(): void
    {
        Livewire::test(WizardEngine::class, ['definitionClass' => PathWizardDefinition::class])
            ->set('currentStepId', 'last')
            ->set('formData.note', 'hi')
            ->call('submit')
            ->assertHasErrors(['formData.name' => 'required']);

        $this->assertNull(PathWizardDefinition::$saved);
    }

    public function test_a_failing_earlier_step_sends_the_wizard_back_to_it(): void
    {
        Livewire::test(WizardEngine::class, ['definitionClass' => PathWizardDefinition::class])
            ->set('currentStepId', 'last')
            ->set('formData.note', 'hi')
            ->call('submit')
            ->assertSet('currentStepId', 'first')
            ->assertSet('history', ['first']);
    }

    public function test_the_earliest_failing_step_is_reported_first(): void
    {
        Livewire::test(WizardEngine::class, ['definitionClass' => PathWizardDefinition::class])
            ->set('formData.name', 'Ada')
            ->set('currentStepId', 'last')
            ->call('submit')
            ->assertSet('currentStepId', 'middle')
            ->assertHasErrors(['formData.email' => 'required'])
            ->assertHasNoErrors(['formData.note']);
    }

    public function test_a_complete_wizard_submits_and_saves(): void
    {
        Livewire::test(WizardEngine::class, ['definitionClass' => PathWizardDefinition::class])
            ->set('formData.name', 'Ada')
            ->set('formData.email', 'ada@example.test')
            ->set('formData.note', 'hi')
            ->set('currentStepId', 'last')
            ->call('submit')
            ->assertHasNoErrors();

        $this->assertSame('Ada', PathWizardDefinition::$saved['name'] ?? null);
    }

    public function test_wizard_navigation_buttons_have_a_size_so_they_are_not_squashed(): void
    {
        $html = Livewire::test(WizardEngine::class, ['definitionClass' => PathWizardDefinition::class])->html();

        $this->assertMatchesRegularExpression('/<button[^>]*class="arch-button"[^>]*data-size="md"[^>]*wire:click="nextStep"/', $html);
        $this->assertStringContainsString('arch-wizard__progress', $html);
        $this->assertStringContainsString('arch-wizard__connector', $html);
    }

    public function test_a_completed_wizard_shows_a_message_instead_of_the_form(): void
    {
        Livewire::test(WizardEngine::class, ['definitionClass' => PathWizardDefinition::class])
            ->set('formData.name', 'Ada')
            ->set('formData.email', 'ada@example.test')
            ->set('formData.note', 'hi')
            ->set('currentStepId', 'last')
            ->assertSee('Finish')
            ->call('submit')
            ->assertSet('completed', true)
            ->assertSee('All done, thanks!')
            ->assertDontSee('Finish')
            ->assertSeeHtml('role="status"');
    }

    public function test_a_completed_wizard_falls_back_to_a_default_message(): void
    {
        Livewire::test(WizardEngine::class, ['definitionClass' => BranchingWizardDefinition::class])
            ->set('formData.kind', 'a')
            ->call('nextStep')
            ->set('formData.a_detail', 'x')
            ->call('nextStep')
            ->call('submit')
            ->assertSee('your submission is complete');
    }

    public function test_steps_on_an_untaken_branch_are_not_validated(): void
    {
        Livewire::test(WizardEngine::class, ['definitionClass' => BranchingWizardDefinition::class])
            ->set('formData.kind', 'a')
            ->call('nextStep')
            ->set('formData.a_detail', 'x')
            ->call('nextStep')
            ->call('submit')
            ->assertHasNoErrors();
    }

    public function test_a_taken_branch_step_is_validated_at_submit(): void
    {
        Livewire::test(WizardEngine::class, ['definitionClass' => BranchingWizardDefinition::class])
            ->set('formData.kind', 'b')
            ->set('currentStepId', 'done')
            ->call('submit')
            ->assertSet('currentStepId', 'b_step')
            ->assertHasErrors(['formData.b_detail' => 'required']);
    }

    public function test_a_wizard_with_a_cyclic_graph_still_terminates(): void
    {
        Livewire::test(WizardEngine::class, ['definitionClass' => CyclicWizardDefinition::class])
            ->set('formData.y', 'y')
            ->call('submit')
            ->assertHasNoErrors();
    }
}

final class PathWizardDefinition implements ProvidesWizardDefinition
{
    /** @var array<string, mixed>|null */
    public static ?array $saved = null;

    public static function definition(): ArchitectWizardDefinition
    {
        return WizardBuilder::make('path-wizard')
            ->step(id: 'first', label: 'First', structure: [TextField::make('name')->required()])
            ->step(id: 'middle', label: 'Middle', structure: [TextField::make('email')->required()])
            ->step(id: 'last', label: 'Last', structure: [TextField::make('note')->required()])
            ->completedMessage('All done, thanks!')
            ->saveUsing(function (array $data): void {
                self::$saved = $data;
            })
            ->build();
    }
}

final class BranchingWizardDefinition implements ProvidesWizardDefinition
{
    public static function definition(): ArchitectWizardDefinition
    {
        return WizardBuilder::make('branching-wizard')
            ->step(id: 'start', label: 'Start', structure: [TextField::make('kind')->required()])
            ->step(id: 'a_step', label: 'A', structure: [TextField::make('a_detail')->required()])
            ->step(id: 'b_step', label: 'B', structure: [TextField::make('b_detail')->required()])
            ->step(id: 'done', label: 'Done', structure: [TextField::make('finish')])
            ->branch('start', ['a' => 'a_step', 'b' => 'b_step'], 'kind')
            ->then('done')
            ->saveUsing(fn (array $data) => null)
            ->build();
    }
}

final class CyclicWizardDefinition implements ProvidesWizardDefinition
{
    public static function definition(): ArchitectWizardDefinition
    {
        return WizardBuilder::make('cyclic-wizard')
            ->step(id: 'one', label: 'One', structure: [TextField::make('x')])
            ->step(id: 'two', label: 'Two', structure: [TextField::make('y')])
            ->branch('two', ['y' => 'one'], 'y')
            ->saveUsing(fn (array $data) => null)
            ->build();
    }
}
