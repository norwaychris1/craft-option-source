<?php

namespace urgesta\optionsource\tests\unit;

use craft\fields\data\MultiOptionsFieldData;
use craft\fields\data\SingleOptionFieldData;
use PHPUnit\Framework\TestCase;
use urgesta\optionsource\fields\OptionSourceCheckboxes;
use urgesta\optionsource\fields\OptionSourceDropdown;
use urgesta\optionsource\fields\OptionSourceMultiSelect;
use urgesta\optionsource\fields\OptionSourceRadioButtons;
use urgesta\optionsource\services\OptionSource;

class FieldsTest extends TestCase
{
    protected function setUp(): void
    {
        OptionSource::flush();
        OptionSource::$renders = 0;
        OptionSource::$renderer = static fn (): string => "Red | r\nBlue | b";
    }

    protected function tearDown(): void
    {
        OptionSource::$renderer = null;
        OptionSource::flush();
    }

    private static function make(string $class, array $config = []): object
    {
        return new $class($config + ['handle' => 'colour', 'optionsTwig' => '{{ "x" }}']);
    }

    public static function classes(): array
    {
        return [
            [OptionSourceDropdown::class],
            [OptionSourceRadioButtons::class],
            [OptionSourceCheckboxes::class],
            [OptionSourceMultiSelect::class],
        ];
    }

    /** @dataProvider classes */
    public function testSettingsHaveTheSnippetAndNoOptionTable(string $class): void
    {
        $attrs = self::make($class)->settingsAttributes();
        $this->assertContains('optionsTwig', $attrs);
        $this->assertContains('perElement', $attrs);
        $this->assertNotContains('options', $attrs);
    }

    /** @dataProvider classes */
    public function testTheSnippetIsRequired(string $class): void
    {
        $field = self::make($class, ['optionsTwig' => '']);
        $field->validate(['optionsTwig']);
        $this->assertTrue($field->hasErrors('optionsTwig'));
    }

    /** @dataProvider classes */
    public function testDisplayNameSaysTwig(string $class): void
    {
        $this->assertStringContainsString('(Twig)', $class::displayName());
    }

    public function testSingleValueInTheListIsValidAndLabelled(): void
    {
        $v = self::make(OptionSourceDropdown::class)->normalizeValue('b', null);
        $this->assertInstanceOf(SingleOptionFieldData::class, $v);
        $this->assertTrue($v->valid);
        $this->assertSame('Blue', $v->label);
        $this->assertSame(['r', 'b'], array_map(fn ($o) => $o->value, $v->getOptions()));
    }

    public function testSavedValueThatLeftTheListIsKeptAndInvalid(): void
    {
        $v = self::make(OptionSourceDropdown::class)->normalizeValue('green', null);
        $this->assertSame('green', $v->value);
        $this->assertFalse($v->valid);
    }

    public function testMultiValuesKeepTheOnesThatLeftTheList(): void
    {
        $v = self::make(OptionSourceCheckboxes::class)->normalizeValue(['r', 'green'], null);
        $this->assertInstanceOf(MultiOptionsFieldData::class, $v);
        $values = array_map(fn ($o) => [$o->value, $o->valid], iterator_to_array($v));
        $this->assertSame([['r', true], ['green', false]], $values);
    }

    public function testTheInputListMarksAValueThatLeftTheList(): void
    {
        $field = self::make(OptionSourceMultiSelect::class);
        $v = $field->normalizeValue(['r', 'green'], null);
        $m = new \ReflectionMethod($field, 'translatedOptions');
        $opts = $m->invoke($field, false, $v, null);
        $this->assertSame(['r', 'b', 'green'], array_column($opts, 'value'));
        $this->assertSame('green (no longer in the list)', $opts[2]['label']);
    }

    public function testTheMarkedValueStaysPlainWhenOthersAreEncoded(): void
    {
        // Craft leaves a value that is not among the options as plain text, so the input must match that.
        $field = self::make(OptionSourceCheckboxes::class);
        $v = $field->normalizeValue(['r', 'green'], null);
        $m = new \ReflectionMethod($field, 'translatedOptions');
        $opts = $m->invoke($field, true, $v, null);
        $this->assertSame([base64_encode('r') ? 'base64:' . base64_encode('r') : '', 'base64:' . base64_encode('b'), 'green'], array_column($opts, 'value'));
    }

    public function testNoMarkWhenEverySavedValueIsStillThere(): void
    {
        $field = self::make(OptionSourceRadioButtons::class);
        $v = $field->normalizeValue('r', null);
        $m = new \ReflectionMethod($field, 'translatedOptions');
        $this->assertCount(2, $m->invoke($field, false, $v, null));
    }

    public function testASnippetErrorGivesAnEmptyListButKeepsTheSavedValue(): void
    {
        OptionSource::$renderer = static function () {
            throw new \RuntimeException('broken');
        };
        $v = self::make(OptionSourceDropdown::class)->normalizeValue('r', null);
        $this->assertSame([], $v->getOptions());
        $this->assertSame('r', $v->value);
        $this->assertFalse($v->valid);
    }

    public function testTheSnippetRunsOnceForManyValues(): void
    {
        $field = self::make(OptionSourceDropdown::class);
        foreach (['r', 'b', 'x', null] as $val) {
            $field->normalizeValue($val, null);
        }
        $this->assertSame(1, OptionSource::$renders);
    }

    public function testTwoFieldsWithTheSameSnippetShareOneRun(): void
    {
        self::make(OptionSourceDropdown::class)->normalizeValue('r', null);
        self::make(OptionSourceCheckboxes::class)->normalizeValue(['b'], null);
        $this->assertSame(1, OptionSource::$renders);
    }

    public function testDefaultSelectionAppliesToAFreshSingleValue(): void
    {
        $field = self::make(OptionSourceDropdown::class, ['defaultSelection' => 'b']);
        $m = new \ReflectionMethod($field, 'defaultValue');
        $this->assertSame('b', $m->invoke($field));
    }

    public function testDefaultSelectionGivesAListForMultiFieldsAndDropsUnknownValues(): void
    {
        $field = self::make(OptionSourceCheckboxes::class, ['defaultSelection' => "r\nzzz\nb"]);
        $m = new \ReflectionMethod($field, 'defaultValue');
        $this->assertSame(['r', 'b'], $m->invoke($field));
    }

    public function testNoDefaultMeansNull(): void
    {
        $m = new \ReflectionMethod(OptionSourceDropdown::class, 'defaultValue');
        $this->assertNull($m->invoke(self::make(OptionSourceDropdown::class)));
    }

    public function testInputSchemaListsTheCurrentValues(): void
    {
        $this->assertSame(['type' => 'string', 'enum' => ['r', 'b']], self::make(OptionSourceDropdown::class)->getInputSchema());
        $this->assertSame(['type' => 'array', 'items' => ['type' => 'string', 'enum' => ['r', 'b']]], self::make(OptionSourceMultiSelect::class)->getInputSchema());
    }

    public function testGraphqlMutationArgumentNamesTheAllowedValues(): void
    {
        $arg = self::make(OptionSourceRadioButtons::class)->getContentGqlMutationArgumentType();
        $this->assertSame('colour', $arg['name']);
        $this->assertStringContainsString('“r”, “b”', $arg['description']);
    }

    public function testPreviewRunsWithoutTheCache(): void
    {
        $s = new OptionSource();
        $s->preview('x');
        $s->preview('x');
        $this->assertSame(2, OptionSource::$renders);
    }

    public function testSavingAListKeepsValuesThatLeftTheList(): void
    {
        $field = self::make(OptionSourceCheckboxes::class);
        $v = $field->normalizeValue(['r', 'green', 'b'], null);
        $this->assertSame(['r', 'b', 'green'], $field->serializeValue($v, null));
    }

    public function testSavingAListWithOnlyStaleValuesKeepsThem(): void
    {
        $field = self::make(OptionSourceMultiSelect::class);
        $v = $field->normalizeValue(['green'], null);
        $this->assertSame(['green'], $field->serializeValue($v, null));
    }

    public function testSavingAnEmptyListGivesNull(): void
    {
        $field = self::make(OptionSourceMultiSelect::class);
        $this->assertNull($field->serializeValue($field->normalizeValue([], null), null));
    }

    public function testTheAdminErrorIsEncoded(): void
    {
        $html = OptionSourceDropdown::adminErrorHtml('Failed to parse (Hello <img src=x onerror=alert(1)>)');
        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringContainsString('&lt;img src=x', $html);
        $this->assertStringStartsWith('<p class="error">', $html);
    }
}
