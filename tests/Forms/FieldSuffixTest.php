<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Forms;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Entelechy\Architect\Forms\ArchitectFormDefinition;
use Entelechy\Architect\Forms\Contracts\ProvidesFormDefinition;
use Entelechy\Architect\Forms\Fields\CurrencyField;
use Entelechy\Architect\Forms\Fields\DateField;
use Entelechy\Architect\Forms\Fields\DateTimeField;
use Entelechy\Architect\Forms\Fields\DateTimePicker;
use Entelechy\Architect\Forms\Fields\DecimalField;
use Entelechy\Architect\Forms\Fields\IntegerField;
use Entelechy\Architect\Forms\Fields\PercentageField;
use Entelechy\Architect\Forms\Fields\SelectField;
use Entelechy\Architect\Forms\Fields\TextField;
use Entelechy\Architect\Forms\FormBuilder;
use Entelechy\Architect\Forms\Livewire\FormEngine;
use Entelechy\Architect\Tests\TestCase;
use Livewire\Livewire;

/** Text after the input ("kg", ".example.com"), inside the input's border, described to screen readers. */
class FieldSuffixTest extends TestCase
{
    /** @var list<string> */
    private const SUFFIXED = ['domain', 'tag', 'weight', 'rate', 'price', 'size', 'due', 'starts', 'ends'];

    public function test_suffix_is_immutable_and_blank_text_means_none(): void
    {
        $field = TextField::make('domain');
        $suffixed = $field->suffix('.example.com');

        $this->assertNull($field->getSuffix());
        $this->assertSame('.example.com', $suffixed->getSuffix());
        $this->assertNull($suffixed->suffix('  ')->getSuffix());
        $this->assertNull($suffixed->suffix(null)->getSuffix());
    }

    public function test_suffix_renders_after_the_input_and_describes_it(): void
    {
        $xpath = $this->render(Livewire::test(FormEngine::class, ['definitionClass' => FieldSuffixDefinition::class])->html());

        foreach (self::SUFFIXED as $name) {
            $control = $this->element($xpath, "//*[@id='field-{$name}']");
            $group = $this->closestGroup($control);
            $this->assertNotNull($group, "{$name} sits in an input group");

            $suffix = $this->element($xpath, "//*[@id='field-{$name}-suffix']");
            $addon = $suffix->parentNode;
            $this->assertInstanceOf(DOMElement::class, $addon);
            $this->assertSame('end', $addon->getAttribute('data-position'));
            $this->assertSame($group, $addon->parentNode, "{$name}'s suffix is in the same group as its input");
            $this->assertSame(
                "field-{$name}-suffix",
                explode(' ', $control->getAttribute('aria-describedby'))[0],
                "{$name}'s input is described by its suffix",
            );
        }

        $this->assertSame('kg', trim($this->element($xpath, "//*[@id='field-weight-suffix']")->textContent));
    }

    public function test_fields_without_a_suffix_render_as_before(): void
    {
        $xpath = $this->render(Livewire::test(FormEngine::class, ['definitionClass' => FieldSuffixDefinition::class])->html());

        $plain = $this->element($xpath, "//*[@id='field-plain']");
        $this->assertNull($this->closestGroup($plain));
        $this->assertSame('', $plain->getAttribute('aria-describedby'));
        $this->assertSame(0, $xpath->query("//*[@id='field-plain-suffix']")->length);
    }

    public function test_currency_keeps_its_symbol_and_percentage_its_sign(): void
    {
        $xpath = $this->render(Livewire::test(FormEngine::class, ['definitionClass' => FieldSuffixDefinition::class])->html());

        $start = $this->closestGroup($this->element($xpath, "//*[@id='field-price']"))?->getElementsByTagName('div')->item(0);
        $this->assertInstanceOf(DOMElement::class, $start);
        $this->assertSame('start', $start->getAttribute('data-position'));
        $this->assertSame('EUR', trim($start->textContent));

        $percent = $this->closestGroup($this->element($xpath, "//*[@id='field-share']"));
        $this->assertNotNull($percent);
        $this->assertSame('%', trim($xpath->query(".//*[@data-position='end']", $percent)->item(0)?->textContent ?? ''));
    }

    public function test_the_group_shows_the_fields_error(): void
    {
        $html = Livewire::test(FormEngine::class, ['definitionClass' => FieldSuffixDefinition::class])
            ->call('submit')
            ->assertHasErrors(['formData.weight'])
            ->html();
        $xpath = $this->render($html);

        $control = $this->element($xpath, "//*[@id='field-weight']");
        $this->assertSame('true', $this->closestGroup($control)?->getAttribute('data-invalid'));
        $this->assertSame('field-weight-suffix field-weight-bounds field-weight-error', $control->getAttribute('aria-describedby'));
    }

    private function render(string $html): DOMXPath
    {
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        try {
            $document->loadHTML($html);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        return new DOMXPath($document);
    }

    private function element(DOMXPath $xpath, string $query): DOMElement
    {
        $node = $xpath->query($query)->item(0);
        $this->assertInstanceOf(DOMElement::class, $node, "found {$query}");

        return $node;
    }

    private function closestGroup(DOMElement $element): ?DOMElement
    {
        for ($node = $element->parentNode; $node instanceof DOMElement; $node = $node->parentNode) {
            if (in_array('arch-input-group', explode(' ', $node->getAttribute('class')), true)) {
                return $node;
            }
            if (in_array('arch-field', explode(' ', $node->getAttribute('class')), true)) {
                return null;
            }
        }

        return null;
    }
}

final class FieldSuffixDefinition implements ProvidesFormDefinition
{
    public static function definition(): ArchitectFormDefinition
    {
        return FormBuilder::make('field-suffix')->structure([
            TextField::make('domain')->suffix('.example.com'),
            TextField::make('tag')->autocomplete(['alpha', 'beta'])->suffix('tag'),
            IntegerField::make('weight')->suffix('kg')->required(),
            DecimalField::make('rate')->suffix('per hour'),
            CurrencyField::make('price')->currency('EUR')->suffix('per month'),
            SelectField::make('size')->options(['s' => 'Small', 'l' => 'Large'])->suffix('cm'),
            DateField::make('due')->suffix('UTC'),
            DateTimeField::make('starts')->suffix('UTC'),
            DateTimePicker::make('ends')->suffix('UTC'),
            PercentageField::make('share'),
            TextField::make('plain'),
        ])->saveUsing(fn (array $data) => null)->build();
    }
}
