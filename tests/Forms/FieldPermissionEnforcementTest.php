<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Forms;

use Entelechy\Architect\Contracts\PermissionResolver;
use Entelechy\Architect\Forms\ArchitectFormDefinition;
use Entelechy\Architect\Forms\ArchitectWizardDefinition;
use Entelechy\Architect\Forms\Contracts\ProvidesFormDefinition;
use Entelechy\Architect\Forms\Contracts\ProvidesWizardDefinition;
use Entelechy\Architect\Forms\Fields\TextField;
use Entelechy\Architect\Forms\FormBuilder;
use Entelechy\Architect\Forms\Livewire\FormEngine;
use Entelechy\Architect\Forms\Livewire\WizardEngine;
use Entelechy\Architect\Forms\Section;
use Entelechy\Architect\Forms\WizardBuilder;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Config;
use Livewire\Livewire;

class FieldPermissionEnforcementTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Config::set('app.key', 'base64:'.base64_encode(random_bytes(32)));
        PermissionFormDefinition::$saved = [];
        PermissionWizardDefinition::$saved = [];
    }

    private function grant(bool $salary): void
    {
        $this->app->bind(PermissionResolver::class, fn () => new class($salary) implements PermissionResolver
        {
            public function __construct(private readonly bool $salary) {}

            public function can(?Authenticatable $user, string $node): bool
            {
                return $node !== 'hr.view_salary' || $this->salary;
            }

            public function canOnRecord(?Authenticatable $user, string $action, mixed $record): bool
            {
                return true;
            }
        });
    }

    public function test_a_denied_field_is_not_rendered_and_its_value_never_reaches_the_browser(): void
    {
        $this->grant(salary: false);

        $html = Livewire::test(FormEngine::class, ['definitionClass' => PermissionFormDefinition::class])->html();

        $this->assertStringContainsString('Ann', $html);
        foreach (['SALARY-123456', 'field-salary', 'Salary', 'BONUS-999'] as $leak) {
            $this->assertStringNotContainsString($leak, $html, "[{$leak}] reached the browser.");
        }
    }

    public function test_a_permitted_user_still_gets_the_field_and_its_value(): void
    {
        $this->grant(salary: true);

        $html = Livewire::test(FormEngine::class, ['definitionClass' => PermissionFormDefinition::class])->html();

        $this->assertStringContainsString('field-salary', $html);
        $this->assertStringContainsString('SALARY-123456', $html);
        $this->assertStringContainsString('BONUS-999', $html);
    }

    public function test_a_denied_value_cannot_be_written_or_smuggled_back(): void
    {
        $this->grant(salary: false);

        Livewire::test(FormEngine::class, ['definitionClass' => PermissionFormDefinition::class])
            ->set('formData.name', 'Ann B')
            ->set('formData.salary', '1')
            ->set('formData.bonus', '1')
            ->call('submit')
            ->assertHasNoErrors();

        $this->assertSame('Ann B', PermissionFormDefinition::$saved['name']);
        $this->assertArrayNotHasKey('salary', PermissionFormDefinition::$saved);
        $this->assertArrayNotHasKey('bonus', PermissionFormDefinition::$saved);
    }

    public function test_a_required_denied_field_does_not_block_a_user_who_cannot_see_it(): void
    {
        $this->grant(salary: false);

        Livewire::test(FormEngine::class, ['definitionClass' => PermissionFormDefinition::class])
            ->set('formData.name', 'Ann')
            ->call('submit')
            ->assertHasNoErrors();

        $this->assertSame('Ann', PermissionFormDefinition::$saved['name']);
    }

    public function test_a_required_permitted_field_is_still_validated(): void
    {
        $this->grant(salary: true);

        Livewire::test(FormEngine::class, ['definitionClass' => PermissionFormDefinition::class])
            ->set('formData.name', 'Ann')
            ->set('formData.salary', '')
            ->call('submit')
            ->assertHasErrors(['formData.salary']);
    }

    public function test_wizard_does_not_render_or_load_a_denied_field(): void
    {
        $this->grant(salary: false);

        $component = Livewire::test(WizardEngine::class, ['definitionClass' => PermissionWizardDefinition::class]);
        $html = $component->html();

        $this->assertStringContainsString('Ada', $html);
        $this->assertStringNotContainsString('WIZ-SECRET', $html);
        $this->assertStringNotContainsString('field-salary', $html);

        $component->set('formData.name', 'Ada')->set('formData.salary', 'x')->call('submit');

        $this->assertSame('Ada', PermissionWizardDefinition::$saved['name']);
        $this->assertArrayNotHasKey('salary', PermissionWizardDefinition::$saved);
    }
}

final class PermissionFormDefinition implements ProvidesFormDefinition
{
    /** @var array<string, mixed> */
    public static array $saved = [];

    public static function definition(): ArchitectFormDefinition
    {
        return FormBuilder::make('permission-form')
            ->structure([
                TextField::make('name'),
                TextField::make('salary')->label('Salary')->required()->permission('hr.view_salary'),
                Section::make('Extras')->structure([
                    TextField::make('bonus')->permission('hr.view_salary'),
                ]),
            ])
            ->fill(['name' => 'Ann', 'salary' => 'SALARY-123456', 'bonus' => 'BONUS-999'])
            ->saveUsing(function (array $data): void {
                self::$saved = $data;
            })
            ->build();
    }
}

final class PermissionWizardDefinition implements ProvidesWizardDefinition
{
    /** @var array<string, mixed> */
    public static array $saved = [];

    public static function definition(): ArchitectWizardDefinition
    {
        return WizardBuilder::make('permission-wizard')
            ->step(id: 'only', label: 'Only', structure: [
                TextField::make('name')->default('Ada'),
                TextField::make('salary')->default('WIZ-SECRET')->required()->permission('hr.view_salary'),
            ])
            ->saveUsing(function (array $data): void {
                self::$saved = $data;
            })
            ->build();
    }
}
