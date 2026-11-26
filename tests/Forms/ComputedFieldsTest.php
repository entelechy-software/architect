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
use Entelechy\Architect\Forms\Fields\Repeater;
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

    private function lineItems(): Repeater
    {
        return Repeater::make('lines')->structure([
            IntegerField::make('qty')->default(1),
            IntegerField::make('price')->default(0),
            IntegerField::make('subtotal')->computedFrom(['qty', 'price'], fn (array $v) => ($v['qty'] ?? 0) * ($v['price'] ?? 0)),
        ]);
    }

    public function test_a_field_inside_a_repeater_row_is_computed_from_its_siblings(): void
    {
        $this->engine($this->lineItems())
            ->set('formData.lines', [['qty' => 2, 'price' => 5, 'subtotal' => null], ['qty' => 3, 'price' => 4, 'subtotal' => 999]])
            ->assertSet('formData.lines.0.subtotal', 10)
            ->assertSet('formData.lines.1.subtotal', 12);
    }

    public function test_row_values_are_overwritten_on_submit_and_a_top_level_field_can_sum_them(): void
    {
        $this->engine(
            $this->lineItems(),
            IntegerField::make('grand_total')->computedFrom(['lines'], fn (array $v) => array_sum(array_column($v['lines'] ?? [], 'subtotal'))),
        )
            ->set('formData.lines', [['qty' => 2, 'price' => 5, 'subtotal' => 1], ['qty' => 1, 'price' => 7, 'subtotal' => 1]])
            ->assertSet('formData.grand_total', 17)
            ->call('submit')
            ->assertHasNoErrors();

        $this->assertSame([10, 7], array_column(ComputedFormDefinition::$saved['lines'], 'subtotal'));
        $this->assertSame(17, ComputedFormDefinition::$saved['grand_total']);
    }

    public function test_computed_fields_in_nested_repeaters_and_chains_within_a_row(): void
    {
        $this->engine(Repeater::make('orders')->structure([
            IntegerField::make('base')->default(1),
            IntegerField::make('triple')->computedFrom(['double'], fn (array $v) => $v['double'] * 3),
            IntegerField::make('double')->computedFrom(['base'], fn (array $v) => $v['base'] * 2),
            Repeater::make('items')->structure([
                IntegerField::make('n')->default(1),
                IntegerField::make('square')->computedFrom(['n'], fn (array $v) => $v['n'] ** 2),
            ]),
        ]))
            ->set('formData.orders', [['base' => 2, 'double' => 0, 'triple' => 0, 'items' => [['n' => 3, 'square' => 0]]]])
            ->assertSet('formData.orders.0.triple', 12)
            ->assertSet('formData.orders.0.items.0.square', 9);
    }

    public function test_the_form_watches_a_repeater_that_holds_computed_rows(): void
    {
        $html = $this->engine($this->lineItems())->html();

        $this->assertStringContainsString('architectComputed', $html);
        $this->assertStringContainsString('lines', $html);
    }

    public function test_a_computed_row_input_is_locked_and_a_computed_display_shows_its_value(): void
    {
        $html = $this->engine(Repeater::make('lines')->structure([
            IntegerField::make('qty')->default(1),
            IntegerField::make('subtotal')->computedFrom(['qty'], fn (array $v) => $v['qty']),
            DisplayField::make('note')->computedFrom(['qty'], fn (array $v) => 'x'.$v['qty']),
        ]))->html();

        $this->assertStringContainsString('<fieldset disabled', $html);
        $this->assertStringContainsString('data-computed', $html);
        $this->assertStringContainsString('arch-field__static', $html);
    }

    public function test_autosave_saves_the_server_calculation_not_the_posted_value(): void
    {
        ComputedFormDefinition::$autosave = true;

        try {
            $this->engine(...$this->orderFields())
                ->set('formData.qty', 3)
                ->set('formData.total', 999)
                ->call('autosave');
        } finally {
            ComputedFormDefinition::$autosave = false;
        }

        $this->assertSame(7.5, ComputedFormDefinition::$saved['total']);
    }

    public function test_a_hidden_dependency_still_counts_while_the_form_is_being_edited(): void
    {
        $this->engine(
            TextField::make('secret')->hidden(fn (callable $get) => true)->default('abc'),
            TextField::make('echo')->computedFrom(['secret'], fn (array $v) => strtoupper((string) $v['secret'])),
        )->assertSet('formData.echo', 'ABC');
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

    public static bool $autosave = false;

    public static function definition(): ArchitectFormDefinition
    {
        $builder = FormBuilder::make('computed')
            ->structure(self::$fields)
            ->saveUsing(function (array $data): void {
                self::$saved = $data;
            });

        return (self::$autosave ? $builder->autosave(5) : $builder)->build();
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
