<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Forms;

use Entelechy\Architect\Contracts\PermissionResolver;
use Entelechy\Architect\Forms\ArchitectFormDefinition;
use Entelechy\Architect\Forms\ArchitectWizardDefinition;
use Entelechy\Architect\Forms\Contracts\ProvidesFormDefinition;
use Entelechy\Architect\Forms\Contracts\ProvidesWizardDefinition;
use Entelechy\Architect\Forms\Fields\DecimalField;
use Entelechy\Architect\Forms\Fields\DisplayField;
use Entelechy\Architect\Forms\Fields\Hidden;
use Entelechy\Architect\Forms\Fields\IntegerField;
use Entelechy\Architect\Forms\Fields\TextField;
use Entelechy\Architect\Forms\FormBuilder;
use Entelechy\Architect\Forms\Livewire\FormEngine;
use Entelechy\Architect\Forms\Livewire\WizardEngine;
use Entelechy\Architect\Forms\WizardBuilder;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Config;
use Livewire\Livewire;

class ComputedFieldsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Config::set('app.key', 'base64:'.base64_encode(random_bytes(32)));
        ComputedFormDefinition::$saved = null;
        ComputedFormDefinition::$fields = [];
    }

    private function engine(object ...$fields)
    {
        ComputedFormDefinition::$fields = $fields;

        return Livewire::test(FormEngine::class, ['definitionClass' => ComputedFormDefinition::class]);
    }

    private function orderFields(): array
    {
        return [
            IntegerField::make('qty')->default(2),
            DecimalField::make('price')->default(2.5),
            Hidden::make('total')->computedFrom(['qty', 'price'], fn (array $v) => ($v['qty'] ?? 0) * ($v['price'] ?? 0)),
        ];
    }

    public function test_a_computed_field_is_calculated_from_the_named_fields(): void
    {
        $field = TextField::make('full_name')->computedFrom(['first', 'last'], fn (array $v) => trim("{$v['first']} {$v['last']}"));

        $this->assertTrue($field->isComputed());
        $this->assertSame(['first', 'last'], $field->getComputedDependencies());
        $this->assertSame('Ada Lovelace', $field->computeValue(['first' => 'Ada', 'last' => 'Lovelace', 'other' => 'x']));
        $this->assertSame('', $field->computeValue([]), 'missing dependencies arrive as null');
        $this->assertFalse(TextField::make('plain')->isComputed());
    }

    public function test_a_computed_field_needs_dependencies_and_cannot_depend_on_itself(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        TextField::make('total')->computedFrom(['qty', 'total'], fn () => 1);
    }

    public function test_it_needs_at_least_one_dependency(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        TextField::make('total')->computedFrom([], fn () => 1);
    }

    public function test_the_value_is_calculated_when_the_form_mounts(): void
    {
        $this->engine(...$this->orderFields())->assertSet('formData.total', 5.0);
    }

    public function test_it_is_recalculated_when_a_dependency_changes(): void
    {
        $this->engine(...$this->orderFields())
            ->set('formData.qty', 4)
            ->assertSet('formData.total', 10.0)
            ->set('formData.price', 1.5)
            ->assertSet('formData.total', 6.0);
    }

    public function test_a_forged_value_from_the_browser_is_overwritten_before_saving(): void
    {
        $this->engine(...$this->orderFields())
            ->set('formData.qty', 3)
            ->set('formData.total', 999)
            ->call('submit')
            ->assertHasNoErrors();

        $this->assertSame(7.5, ComputedFormDefinition::$saved['total']);
    }

    public function test_the_computed_value_is_validated_like_any_other(): void
    {
        $this->engine(
            IntegerField::make('qty')->default(1),
            TextField::make('code')->computedFrom(['qty'], fn (array $v) => str_repeat('x', (int) $v['qty']))->maxLength(3),
        )
            ->set('formData.qty', 5)
            ->call('submit')
            ->assertHasErrors(['formData.code']);
    }

    public function test_computed_fields_can_depend_on_each_other_in_any_order(): void
    {
        $this->engine(
            IntegerField::make('base')->default(2),
            IntegerField::make('quadruple')->computedFrom(['double'], fn (array $v) => $v['double'] * 2),
            IntegerField::make('double')->computedFrom(['base'], fn (array $v) => $v['base'] * 2),
        )
            ->assertSet('formData.double', 4)
            ->assertSet('formData.quadruple', 8)
            ->set('formData.base', 5)
            ->assertSet('formData.quadruple', 20);
    }

    public function test_a_circular_definition_does_not_loop_forever(): void
    {
        $this->engine(
            IntegerField::make('a')->default(1)->computedFrom(['b'], fn (array $v) => ($v['b'] ?? 0) + 1),
            IntegerField::make('b')->default(1)->computedFrom(['a'], fn (array $v) => ($v['a'] ?? 0) + 1),
        )->assertOk();
    }

    public function test_a_permission_denied_computed_field_never_reaches_the_browser(): void
    {
        $this->app->bind(PermissionResolver::class, fn () => new class implements PermissionResolver
        {
            public function can(?Authenticatable $user, string $node): bool
            {
                return $node !== 'hr.salary';
            }

            public function canOnRecord(?Authenticatable $user, string $action, mixed $record): bool
            {
                return true;
            }
        });

        $component = $this->engine(
            IntegerField::make('hours')->default(10),
            IntegerField::make('pay')->permission('hr.salary')->computedFrom(['hours'], fn (array $v) => $v['hours'] * 100),
        );

        $this->assertArrayNotHasKey('pay', $component->get('formData'));
        $this->assertStringNotContainsString('1000', $component->html());
    }

    public function test_display_field_shows_and_formats_the_calculated_value(): void
    {
        $html = $this->engine(
            IntegerField::make('qty')->default(3),
            DisplayField::make('total')->label('Order total')->default('n/a')
                ->computedFrom(['qty'], fn (array $v) => $v['qty'] * 4.5)
                ->formatUsing(fn ($v) => '£'.number_format((float) $v, 2)),
        )->html();

        $this->assertStringContainsString('£13.50', $html);
        $this->assertStringNotContainsString('n/a', $html);
    }

    public function test_display_field_formats_a_static_default_too(): void
    {
        $field = DisplayField::make('x')->formatUsing(fn ($v) => strtoupper((string) $v));

        $this->assertSame('ABC', $field->formatValue('abc'));
        $this->assertSame('a, b', DisplayField::make('y')->formatValue(['a', 'b']));
        $this->assertSame('', DisplayField::make('z')->formatValue(null));
    }

    public function test_a_computed_input_is_read_only_for_the_user(): void
    {
        $html = $this->engine(
            IntegerField::make('qty')->default(1),
            TextField::make('label')->computedFrom(['qty'], fn (array $v) => "x{$v['qty']}"),
        )->html();

        $this->assertStringContainsString('data-disabled="true"', $html);
    }

    public function test_the_form_asks_the_browser_to_watch_the_dependencies(): void
    {
        $with = $this->engine(...$this->orderFields())->html();
        $this->assertStringContainsString('architectComputed', $with);
        $this->assertStringContainsString('qty', $with);

        $without = $this->engine(TextField::make('name'))->html();
        $this->assertStringNotContainsString('architectComputed', $without);
    }

    public function test_a_wizard_computes_across_steps(): void
    {
        Livewire::test(WizardEngine::class, ['definitionClass' => ComputedWizardDefinition::class])
            ->assertSet('formData.total', 0)
            ->set('formData.qty', 3)
            ->call('nextStep')
            ->assertSet('formData.total', 6)
            ->set('formData.total', 1)
            ->call('submit');

        $this->assertSame(6, ComputedWizardDefinition::$saved['total']);
    }
}

final class ComputedFormDefinition implements ProvidesFormDefinition
{
    /** @var array<int, object> */
    public static array $fields = [];

    /** @var array<string, mixed>|null */
    public static ?array $saved = null;

    public static function definition(): ArchitectFormDefinition
    {
        return FormBuilder::make('computed')
            ->structure(self::$fields)
            ->saveUsing(function (array $data): void {
                self::$saved = $data;
            })
            ->build();
    }
}

final class ComputedWizardDefinition implements ProvidesWizardDefinition
{
    /** @var array<string, mixed>|null */
    public static ?array $saved = null;

    public static function definition(): ArchitectWizardDefinition
    {
        return WizardBuilder::make('computed-wizard')
            ->step(id: 'one', label: 'One', structure: [IntegerField::make('qty')->default(0)])
            ->step(id: 'two', label: 'Two', structure: [
                IntegerField::make('total')->computedFrom(['qty'], fn (array $v) => ($v['qty'] ?? 0) * 2),
            ])
            ->saveUsing(function (array $data): void {
                self::$saved = $data;
            })
            ->build();
    }
}
