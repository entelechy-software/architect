<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Forms;

use Entelechy\Architect\Forms\ArchitectFormDefinition;
use Entelechy\Architect\Forms\ArchitectWizardDefinition;
use Entelechy\Architect\Forms\Contracts\ProvidesFormDefinition;
use Entelechy\Architect\Forms\Contracts\ProvidesWizardDefinition;
use Entelechy\Architect\Forms\Fields\CheckboxField;
use Entelechy\Architect\Forms\Fields\DateField;
use Entelechy\Architect\Forms\Fields\TextField;
use Entelechy\Architect\Forms\FormBuilder;
use Entelechy\Architect\Forms\Livewire\FormEngine;
use Entelechy\Architect\Forms\Livewire\WizardEngine;
use Entelechy\Architect\Forms\Validation\Preset;
use Entelechy\Architect\Forms\Validation\Rule;
use Entelechy\Architect\Forms\WizardBuilder;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Config;
use Livewire\Livewire;

class CrossFieldValidationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Config::set('app.key', 'base64:'.base64_encode(random_bytes(32)));
    }

    /**
     * @param  array<int, mixed>  $structure
     * @param  array<string, mixed>  $data
     * @return array<int, string>
     */
    private function errorsFor(array $structure, array $data): array
    {
        CrossFieldFormDefinition::$structure = $structure;
        $component = Livewire::test(FormEngine::class, ['definitionClass' => CrossFieldFormDefinition::class]);

        foreach ($data as $field => $value) {
            $component->set("formData.{$field}", $value);
        }

        $component->call('submit');

        return array_map(
            static fn (string $key): string => str_replace('formData.', '', $key),
            array_keys($component->errors()->toArray()),
        );
    }

    public function test_date_rules_compare_against_another_field_by_its_bare_name(): void
    {
        foreach ([
            DateField::make('end')->ruleset([Rule::after('start')]),
            DateField::make('end')->mustBeAfter('start'),
        ] as $end) {
            $structure = [DateField::make('start'), $end];

            $this->assertSame(['end'], $this->errorsFor($structure, ['start' => '10/05/2026', 'end' => '01/05/2026']));
            $this->assertSame([], $this->errorsFor($structure, ['start' => '01/05/2026', 'end' => '20/05/2026']));
        }
    }

    public function test_date_presets_compare_fields_using_the_date_fields_own_format(): void
    {
        $structure = [
            DateField::make('start'),
            DateField::make('end')->validate(Preset::afterField('start')),
            DateField::make('early')->validate(Preset::beforeField('start')),
        ];

        $this->assertSame(['end', 'early'], $this->errorsFor($structure, ['start' => '13/05/2026', 'end' => '12/05/2026', 'early' => '14/05/2026']));
        $this->assertSame([], $this->errorsFor($structure, ['start' => '13/05/2026', 'end' => '25/12/2026', 'early' => '01/05/2026']));
    }

    public function test_before_and_after_or_equal_rules_resolve_the_other_field(): void
    {
        $structure = [
            DateField::make('start'),
            DateField::make('early')->ruleset([Rule::before('start')]),
            DateField::make('same_day')->ruleset([Rule::afterOrEqual('start')]),
        ];

        $this->assertSame(['early'], $this->errorsFor($structure, ['start' => '10/05/2026', 'early' => '20/05/2026']));
        $this->assertSame(['same_day'], $this->errorsFor($structure, ['start' => '10/05/2026', 'same_day' => '09/05/2026']));
        $this->assertSame([], $this->errorsFor($structure, ['start' => '10/05/2026', 'early' => '01/05/2026', 'same_day' => '10/05/2026']));
    }

    public function test_conditional_required_rules_read_the_other_field(): void
    {
        $structure = [
            TextField::make('kind'),
            TextField::make('staff_id')->ruleset([Rule::requiredIf('kind', 'staff')]),
            TextField::make('internal_note')->ruleset([Rule::requiredUnless('kind', 'public')]),
        ];

        $this->assertSame(['staff_id'], $this->errorsFor($structure, ['kind' => 'staff', 'internal_note' => 'x']));
        $this->assertSame(['internal_note'], $this->errorsFor($structure, ['kind' => 'staff', 'staff_id' => '7']));
        $this->assertSame([], $this->errorsFor($structure, ['kind' => 'public']));
    }

    public function test_conditional_required_rules_accept_a_boolean_condition_value(): void
    {
        $structure = [
            CheckboxField::make('is_scheduled'),
            TextField::make('run_at')->ruleset([Rule::requiredIf('is_scheduled', true)]),
            TextField::make('note')->ruleset([Rule::requiredUnless('is_scheduled', false)]),
        ];

        $this->assertSame(['run_at', 'note'], $this->errorsFor($structure, ['is_scheduled' => true]));
        $this->assertSame([], $this->errorsFor($structure, ['is_scheduled' => false]));
        $this->assertSame([], $this->errorsFor($structure, ['is_scheduled' => true, 'run_at' => 'noon', 'note' => 'x']));
    }

    public function test_required_with_and_without_read_the_other_field(): void
    {
        $structure = [
            TextField::make('phone'),
            TextField::make('email')->ruleset([Rule::requiredWithout('phone')]),
            TextField::make('call_time')->ruleset([Rule::requiredWith('phone')]),
        ];

        $this->assertSame(['call_time'], $this->errorsFor($structure, ['phone' => '07700900123', 'email' => 'a@b.test']));
        $this->assertSame(['email'], $this->errorsFor($structure, []));
        $this->assertSame([], $this->errorsFor($structure, ['phone' => '07700900123', 'call_time' => 'am']));
    }

    public function test_same_and_different_compare_with_the_other_field_not_a_missing_one(): void
    {
        $structure = [
            TextField::make('password'),
            TextField::make('repeat')->ruleset([Rule::same('password')]),
            TextField::make('other')->ruleset([Rule::different('password')]),
        ];

        $this->assertSame([], $this->errorsFor($structure, ['password' => 'abc', 'repeat' => 'abc', 'other' => 'xyz']));
        $this->assertSame(['repeat'], $this->errorsFor($structure, ['password' => 'abc', 'repeat' => 'nope', 'other' => 'xyz']));
        $this->assertSame(['other'], $this->errorsFor($structure, ['password' => 'abc', 'repeat' => 'abc', 'other' => 'abc']));
    }

    public function test_formdata_prefixed_references_written_as_a_workaround_keep_working(): void
    {
        $structure = [
            TextField::make('password'),
            TextField::make('repeat')->ruleset([Rule::same('formData.password')]),
        ];

        $this->assertSame([], $this->errorsFor($structure, ['password' => 'abc', 'repeat' => 'abc']));
        $this->assertSame(['repeat'], $this->errorsFor($structure, ['password' => 'abc', 'repeat' => 'xyz']));
    }

    public function test_a_wizard_step_can_depend_on_a_field_from_an_earlier_step(): void
    {
        $run = function (string $end): array {
            $component = Livewire::test(WizardEngine::class, ['definitionClass' => CrossFieldWizardDefinition::class])
                ->set('formData.start', '10/05/2026')
                ->call('nextStep')
                ->set('formData.end', $end)
                ->call('submit');

            return array_keys($component->errors()->toArray());
        };

        $this->assertSame(['formData.end'], $run('01/05/2026'));
        $this->assertSame([], $run('20/05/2026'));
    }
}

final class CrossFieldFormDefinition implements ProvidesFormDefinition
{
    /** @var array<int, mixed> */
    public static array $structure = [];

    public static function definition(): ArchitectFormDefinition
    {
        return FormBuilder::make('cross-field')->structure(self::$structure)->saveUsing(fn (array $data) => null)->build();
    }
}

final class CrossFieldWizardDefinition implements ProvidesWizardDefinition
{
    public static function definition(): ArchitectWizardDefinition
    {
        return WizardBuilder::make('cross-field-wizard')
            ->step(id: 'first', label: 'First', structure: [DateField::make('start')->required()])
            ->step(id: 'second', label: 'Second', structure: [DateField::make('end')->ruleset([Rule::after('start')])])
            ->saveUsing(fn (array $data) => null)
            ->build();
    }
}
