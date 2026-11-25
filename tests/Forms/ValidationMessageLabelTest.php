<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Forms;

use Entelechy\Architect\Forms\ArchitectFormDefinition;
use Entelechy\Architect\Forms\ArchitectWizardDefinition;
use Entelechy\Architect\Forms\Contracts\ProvidesFormDefinition;
use Entelechy\Architect\Forms\Contracts\ProvidesWizardDefinition;
use Entelechy\Architect\Forms\Fields\DateRangeField;
use Entelechy\Architect\Forms\Fields\TextField;
use Entelechy\Architect\Forms\FormBuilder;
use Entelechy\Architect\Forms\Livewire\FormEngine;
use Entelechy\Architect\Forms\Livewire\WizardEngine;
use Entelechy\Architect\Forms\Validation\Rule;
use Entelechy\Architect\Forms\WizardBuilder;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Config;
use Livewire\Livewire;

class ValidationMessageLabelTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Config::set('app.key', 'base64:'.base64_encode(random_bytes(32)));
    }

    public function test_form_errors_name_the_field_by_its_label(): void
    {
        $component = Livewire::test(FormEngine::class, ['definitionClass' => LabelledFormDefinition::class])
            ->call('submit');

        $this->assertSame('The Full Name field is required.', $component->errors()->first('formData.full_name'));
    }

    public function test_cross_field_messages_name_the_other_field_by_its_label(): void
    {
        $component = Livewire::test(FormEngine::class, ['definitionClass' => LabelledFormDefinition::class])
            ->set('formData.full_name', 'Ada')
            ->set('formData.password', 'abc')
            ->set('formData.repeat', 'xyz')
            ->call('submit');

        $this->assertSame('The Repeat Password field must match Choose Password.', $component->errors()->first('formData.repeat'));
    }

    public function test_date_range_messages_use_the_field_label(): void
    {
        $component = Livewire::test(FormEngine::class, ['definitionClass' => LabelledFormDefinition::class])
            ->set('formData.full_name', 'Ada')
            ->set('formData.stay', ['start' => '10/05/2026', 'end' => '01/05/2026'])
            ->call('submit');

        $this->assertSame('The Holiday Dates start must not be after its end.', $component->errors()->first('formData.stay'));
    }

    public function test_wizard_errors_name_the_field_by_its_label(): void
    {
        $component = Livewire::test(WizardEngine::class, ['definitionClass' => LabelledWizardDefinition::class])
            ->call('nextStep');

        $this->assertSame('The Full Name field is required.', $component->errors()->first('formData.full_name'));
    }
}

final class LabelledFormDefinition implements ProvidesFormDefinition
{
    public static function definition(): ArchitectFormDefinition
    {
        return FormBuilder::make('labelled')->structure([
            TextField::make('full_name')->label('Full Name')->required(),
            TextField::make('password')->label('Choose Password'),
            TextField::make('repeat')->label('Repeat Password')->ruleset([Rule::same('password')]),
            DateRangeField::make('stay')->label('Holiday Dates'),
        ])->saveUsing(fn (array $data) => null)->build();
    }
}

final class LabelledWizardDefinition implements ProvidesWizardDefinition
{
    public static function definition(): ArchitectWizardDefinition
    {
        return WizardBuilder::make('labelled-wizard')
            ->step(id: 'one', label: 'One', structure: [TextField::make('full_name')->label('Full Name')->required()])
            ->step(id: 'two', label: 'Two', structure: [TextField::make('x')])
            ->saveUsing(fn (array $data) => null)
            ->build();
    }
}
