<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Forms;

use Entelechy\Architect\Elemental\Popover;
use Entelechy\Architect\Forms\ArchitectFormDefinition;
use Entelechy\Architect\Forms\Contracts\ProvidesFormDefinition;
use Entelechy\Architect\Forms\Fields\CheckboxField;
use Entelechy\Architect\Forms\Fields\DisplayField;
use Entelechy\Architect\Forms\Fields\IntegerField;
use Entelechy\Architect\Forms\Fields\SelectField;
use Entelechy\Architect\Forms\Fields\TextField;
use Entelechy\Architect\Forms\FormBuilder;
use Entelechy\Architect\Forms\Livewire\FormEngine;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\HtmlString;
use Livewire\Livewire;

class FieldPopoverTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Config::set('app.key', 'base64:'.base64_encode(random_bytes(32)));
        PopoverFormDefinition::$saved = null;
        app('translator')->addLines(['architect.form_help_label' => 'Help: :label'], 'en', 'architect');
    }

    private function html(object ...$fields): string
    {
        PopoverFormDefinition::$fields = $fields;

        return Livewire::test(FormEngine::class, ['definitionClass' => PopoverFormDefinition::class])->html();
    }

    public function test_a_field_has_no_popover_by_default(): void
    {
        $this->assertNull(TextField::make('email')->getPopover());
        $this->assertStringNotContainsString('arch-popover', $this->html(TextField::make('email')->label('Email')));
    }

    public function test_a_string_builds_an_icon_popover_named_after_the_field(): void
    {
        $popover = TextField::make('email')->label('Email address')->popover('We only use this for receipts.', 'Why we ask')->getPopover();

        $this->assertInstanceOf(Popover::class, $popover);
        $this->assertSame('arch-popover-field-email-help', $popover->getId());
        $this->assertSame('icon', $popover->getTriggerType());
        $this->assertSame('Help: Email address', $popover->getTriggerLabel());
        $this->assertSame('Why we ask', $popover->getTitle());
        $this->assertSame('top', $popover->getPlacement());
    }

    public function test_the_accessible_name_follows_the_label_whatever_order_the_methods_are_chained(): void
    {
        $field = TextField::make('email')->popover('x')->label('Work email');

        $this->assertSame('Help: Work email', $field->getPopover()->getTriggerLabel());
    }

    public function test_awkward_field_names_still_give_a_valid_popover_name(): void
    {
        $this->assertSame('arch-popover-field-address-city-help', TextField::make('address.city')->popover('x')->getPopover()->getId());
    }

    public function test_a_configured_popover_is_used_as_given(): void
    {
        $mine = Popover::make('custom-help')->trigger('text', 'What is this?')->placement('right');
        $popover = TextField::make('x')->popover($mine, 'Heading')->getPopover();

        $this->assertSame('custom-help', $popover->getName());
        $this->assertSame('right', $popover->getPlacement());
        $this->assertSame('Heading', $popover->getTitle());
        $this->assertNull($mine->getTitle(), 'the popover passed in is not modified');
    }

    public function test_the_option_is_immutable(): void
    {
        $base = TextField::make('x');
        $with = $base->popover('help');

        $this->assertNull($base->getPopover());
        $this->assertNotNull($with->getPopover());
    }

    public function test_the_help_renders_beside_the_label_not_inside_it(): void
    {
        $html = $this->html(TextField::make('email')->label('Email')->popover('Receipts only.'));

        $this->assertStringContainsString('arch-field__label-row', $html);
        $this->assertStringContainsString('Receipts only.', $html);
        $this->assertMatchesRegularExpression('/<\/label>\s*(?:<!--.*?-->\s*)*<span class="arch-popover"/s', $html, 'the popover follows the label');
        $this->assertDoesNotMatchRegularExpression('/<label[^>]*>(?:(?!<\/label>).)*arch-popover(?:(?!<\/label>).)*<\/label>/s', $html);
    }

    public function test_it_works_on_selects_checkboxes_and_display_fields(): void
    {
        $html = $this->html(
            SelectField::make('plan')->label('Plan')->options(['a' => 'A'])->popover('Plans explained.'),
            CheckboxField::make('terms')->label('Terms')->popover('What you agree to.'),
            DisplayField::make('total')->label('Total')->default('5')->popover('How the total is worked out.'),
        );

        $this->assertStringContainsString('Plans explained.', $html);
        $this->assertStringContainsString('What you agree to.', $html);
        $this->assertStringContainsString('How the total is worked out.', $html);
        $this->assertSame(3, substr_count($html, 'class="arch-field__label-row"'));
    }

    public function test_a_hidden_field_shows_no_help(): void
    {
        $html = $this->html(TextField::make('secret')->label('Secret')->hidden()->popover('Hidden help.'));

        $this->assertStringNotContainsString('Hidden help.', $html);
    }

    public function test_the_help_still_opens_on_a_disabled_or_computed_field(): void
    {
        $html = $this->html(
            IntegerField::make('qty')->default(1),
            TextField::make('locked')->label('Locked')->disabled()->popover('Why this is locked.'),
        );

        // The trigger is a role="button" span, which a disabled <fieldset> does not disable...
        $this->assertStringContainsString('<fieldset disabled', $html);
        $this->assertMatchesRegularExpression('/<span class="arch-popover__trigger" data-trigger="icon" role="button" tabindex="0" aria-disabled="false" data-keep-focusable/', $html);
        // ...and the script that takes disabled controls out of the tab order leaves it alone.
        $this->assertStringContainsString('[tabindex]:not([data-keep-focusable])', html_entity_decode($html));
    }

    public function test_a_popover_does_not_change_what_the_form_saves(): void
    {
        PopoverFormDefinition::$fields = [TextField::make('email')->label('Email')->popover('Help')];

        Livewire::test(FormEngine::class, ['definitionClass' => PopoverFormDefinition::class])
            ->set('formData.email', 'a@b.test')
            ->call('submit')
            ->assertHasNoErrors();

        $this->assertSame(['email' => 'a@b.test'], PopoverFormDefinition::$saved);
    }

    public function test_html_content_and_closures_are_supported(): void
    {
        $html = $this->html(
            TextField::make('a')->label('A')->popover(new HtmlString('<a href="/x">More</a>')),
            TextField::make('b')->label('B')->popover(fn () => 'From a closure'),
            TextField::make('c')->label('C')->popover('<b>escaped</b>'),
        );

        $this->assertStringContainsString('<a href="/x">More</a>', $html);
        $this->assertStringContainsString('From a closure', $html);
        $this->assertStringNotContainsString('<b>escaped</b>', $html);
    }
}

final class PopoverFormDefinition implements ProvidesFormDefinition
{
    /** @var array<int, object> */
    public static array $fields = [];

    /** @var array<string, mixed>|null */
    public static ?array $saved = null;

    public static function definition(): ArchitectFormDefinition
    {
        return FormBuilder::make('popover-fields')
            ->structure(self::$fields)
            ->saveUsing(function (array $data): void {
                self::$saved = $data;
            })
            ->build();
    }
}
