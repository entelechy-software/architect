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

/** Plain text bolted on after the control, outside its border ("[ 3 ] times a week"), described to screen readers. */
class FieldAppendTest extends TestCase
{
    /** @var list<string> */
    private const APPENDED = ['nickname', 'tag', 'visits', 'hours', 'price', 'share', 'size', 'due', 'starts', 'ends', 'weight'];

    public function test_append_is_immutable_append_text_is_the_same_and_blank_text_means_none(): void
    {
        $field = IntegerField::make('visits');
        $appended = $field->append('times a week');

        $this->assertNull($field->getAppend());
        $this->assertSame('times a week', $appended->getAppend());
        $this->assertSame('times a week', $field->appendText('times a week')->getAppend());
        $this->assertSame('   kg', $field->appendText('   kg')->getAppend());
        $this->assertNull($appended->append(' ')->getAppend());
        $this->assertNull($appended->appendText(null)->getAppend());
    }

    public function test_appended_text_follows_the_control_outside_its_border(): void
    {
        $xpath = $this->render(Livewire::test(FormEngine::class, ['definitionClass' => FieldAppendDefinition::class])->html());

        foreach (self::APPENDED as $name) {
            $control = $this->element($xpath, "//*[@id='field-{$name}']");
            $append = $this->element($xpath, "//*[@id='field-{$name}-append']");
            $row = $append->parentNode;
            $this->assertInstanceOf(DOMElement::class, $row);
            $this->assertSame('arch-field__inline', $row->getAttribute('class'), "{$name}'s text sits in an inline row");
            $this->assertSame($append, $this->lastElementChild($row), "{$name}'s text comes after its control");
            $this->assertTrue($this->contains($row, $control), "{$name}'s control is in the same row");
            $this->assertFalse($this->inGroup($append), "{$name}'s text is outside the control's border");
            $this->assertContains("field-{$name}-append", explode(' ', $control->getAttribute('aria-describedby')), "{$name}'s input is described by its text");
        }

        $this->assertSame('times a week', trim($this->element($xpath, "//*[@id='field-visits-append']")->textContent));
        $this->assertSame('   per day', $this->element($xpath, "//*[@id='field-hours-append']")->textContent);
    }

    public function test_suffix_and_appended_text_together(): void
    {
        $xpath = $this->render(Livewire::test(FormEngine::class, ['definitionClass' => FieldAppendDefinition::class])->html());

        $control = $this->element($xpath, "//*[@id='field-weight']");
        $this->assertTrue($this->inGroup($this->element($xpath, "//*[@id='field-weight-suffix']")));
        $this->assertFalse($this->inGroup($this->element($xpath, "//*[@id='field-weight-append']")));
        $this->assertSame('field-weight-suffix field-weight-append field-weight-bounds', $control->getAttribute('aria-describedby'));
    }

    public function test_fields_without_appended_text_render_as_before(): void
    {
        $xpath = $this->render(Livewire::test(FormEngine::class, ['definitionClass' => FieldAppendDefinition::class])->html());

        $this->assertSame(0, $xpath->query("//*[@id='field-plain-append']")->length);
        $plain = $this->element($xpath, "//*[@id='field-plain']");
        $this->assertNotSame('arch-field__inline', $plain->parentNode instanceof DOMElement ? $plain->parentNode->getAttribute('class') : '');
        $this->assertSame('', $plain->getAttribute('aria-describedby'));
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

    private function lastElementChild(DOMElement $element): ?DOMElement
    {
        $last = null;
        foreach ($element->childNodes as $child) {
            if ($child instanceof DOMElement) {
                $last = $child;
            }
        }

        return $last;
    }

    private function contains(DOMElement $ancestor, DOMElement $element): bool
    {
        for ($node = $element->parentNode; $node instanceof DOMElement; $node = $node->parentNode) {
            if ($node === $ancestor) {
                return true;
            }
        }

        return false;
    }

    private function inGroup(DOMElement $element): bool
    {
        for ($node = $element->parentNode; $node instanceof DOMElement; $node = $node->parentNode) {
            $classes = explode(' ', $node->getAttribute('class'));
            if (in_array('arch-input-group', $classes, true)) {
                return true;
            }
            if (in_array('arch-field', $classes, true)) {
                return false;
            }
        }

        return false;
    }
}

final class FieldAppendDefinition implements ProvidesFormDefinition
{
    public static function definition(): ArchitectFormDefinition
    {
        return FormBuilder::make('field-append')->structure([
            TextField::make('nickname')->append('(optional)'),
            TextField::make('tag')->autocomplete(['alpha', 'beta'])->append('or type your own'),
            IntegerField::make('visits')->append('times a week'),
            DecimalField::make('hours')->appendText('   per day'),
            CurrencyField::make('price')->append('before tax'),
            PercentageField::make('share')->append('of the total'),
            SelectField::make('size')->options(['s' => 'Small', 'l' => 'Large'])->append('or larger'),
            DateField::make('due')->append('at the latest'),
            DateTimeField::make('starts')->append('local time'),
            DateTimePicker::make('ends')->append('local time'),
            IntegerField::make('weight')->suffix('kg')->append('per box')->min(0),
            TextField::make('plain'),
        ])->saveUsing(fn (array $data) => null)->build();
    }
}
