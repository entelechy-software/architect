<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Forms;

use Entelechy\Architect\Forms\ArchitectFormDefinition;
use Entelechy\Architect\Forms\Contracts\ProvidesFormDefinition;
use Entelechy\Architect\Forms\Fields\MentionEditorField;
use Entelechy\Architect\Forms\Fields\MentionTextField;
use Entelechy\Architect\Forms\FormBuilder;
use Entelechy\Architect\Forms\Livewire\FormEngine;
use Entelechy\Architect\Forms\Support\MentionText;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;
use Livewire\Livewire;

class MentionTextFieldTest extends TestCase
{
    private function field(): MentionTextField
    {
        return MentionTextField::make('note')
            ->mentions('@', ['u1' => 'Ada Lovelace', 'u2' => 'Alan Turing'])
            ->mentions('#', source: '/tags', resolveUsing: fn (array $keys): array => array_intersect_key(['ops' => 'Ops'], array_flip($keys)))
            ->multiline()
            ->maxLength(40);
    }

    private function passes(MentionTextField $field, mixed $value): bool
    {
        return Validator::make(['note' => $value], ['note' => $field->getRules()])->passes();
    }

    public function test_storage_matches_the_client_format(): void
    {
        $stored = "Hi @[Ada Lovelace](u1), see #[Ops](ops)\nLiteral \\@[x](y) and \\\\ path é";
        $parsed = MentionText::parse($stored, ['@', '#']);
        $this->assertSame("Hi @Ada Lovelace, see #Ops\nLiteral @[x](y) and \\ path é", $parsed['text']);
        $this->assertSame([['@', 'u1', 3, 16], ['#', 'ops', 22, 26]], array_map(fn ($m) => [$m['trigger'], $m['key'], $m['start'], $m['end']], $parsed['mentions']));
        $this->assertSame($stored, MentionText::serialize($parsed['text'], $parsed['mentions'], ['@', '#']));
        $this->assertSame($parsed, $this->field()->parse($stored));
    }

    public function test_server_rejects_unknown_keys_spoofed_labels_and_control_characters(): void
    {
        $field = $this->field();
        $this->assertTrue($this->passes($field, "Hi @[Ada Lovelace](u1)\nand #[Ops](ops)"));
        $this->assertTrue($this->passes($field, 'Typed @Ada without choosing'));
        $this->assertTrue($this->passes($field, null));
        foreach (['@[Ada Lovelace](u9)', '@[CEO](u1)', '#[Ops](unknown)', "bell\x07", ['array'], str_repeat('a', 41)] as $invalid) {
            $this->assertFalse($this->passes($field, $invalid), var_export($invalid, true));
        }
        $this->assertTrue($this->passes($field, str_repeat('a', 20).'@[Ada Lovelace](u1)'), 'Length counts visible text.');
        $this->assertFalse($this->passes(MentionTextField::make('note')->mentions('@', ['u1' => 'Ada']), "line\nbreak"));
    }

    public function test_configuration_errors_are_explicit_and_the_legacy_editor_is_unchanged(): void
    {
        foreach ([
            fn () => MentionTextField::make('x')->getClientTriggers(),
            fn () => MentionTextField::make('x')->mentions('a', ['u' => 'U']),
            fn () => MentionTextField::make('x')->mentions('@', source: '/users'),
            fn () => MentionTextField::make('x')->mentions('@'),
            fn () => MentionTextField::make('x')->mentions('@', ['bad key' => 'U'])->getClientTriggers(),
        ] as $invalid) {
            try {
                $invalid();
                $this->fail('Invalid mention configuration accepted.');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame('architect::forms.fields.mention-editor', MentionEditorField::make('legacy')->getViewName());
    }

    public function test_form_engine_renders_readable_text_and_validates_mentions(): void
    {
        Livewire::test(FormEngine::class, ['definitionClass' => MentionTextDefinition::class])
            ->assertSeeHtml('x-data="architectMentionText(')
            ->assertDontSeeHtml('aria-multiline="true"')
            ->assertSeeHtml('<textarea')
            ->assertSee('Type @ # to mention.')
            ->assertSeeHtml('>Hello @Ada Lovelace</textarea>')
            ->set('formData.note', 'Hello @[Boss](u1)')->call('submit')->assertHasErrors(['formData.note'])
            ->set('formData.note', 'Hello @[Ada Lovelace](u1)')->call('submit')->assertHasNoErrors();
    }
}

final class MentionTextDefinition implements ProvidesFormDefinition
{
    public static function definition(): ArchitectFormDefinition
    {
        return FormBuilder::make('mention-text')->structure([
            MentionTextField::make('note')->mentions('@', ['u1' => 'Ada Lovelace'])
                ->mentions('#', source: '/tags', resolveUsing: fn (array $keys): array => [])->multiline()->required(),
        ])->fill(['note' => 'Hello @[Ada Lovelace](u1)'])->saveUsing(fn (array $data) => null)->build();
    }
}
