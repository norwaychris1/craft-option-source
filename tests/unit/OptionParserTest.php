<?php

namespace urgesta\optionsource\tests\unit;

use PHPUnit\Framework\TestCase;
use urgesta\optionsource\services\OptionParser;
use urgesta\optionsource\services\OptionSourceException;

class OptionParserTest extends TestCase
{
    public function testEmptyTextGivesNoOptions(): void
    {
        $this->assertSame([], OptionParser::parse(" \n  "));
    }

    public function testJsonListOfLabelAndValue(): void
    {
        $o = OptionParser::parse('[{"label":"Red","value":"r"},{"label":"Blue","value":"b"}]');
        $this->assertSame(['Red', 'r'], [$o[0]['label'], $o[0]['value']]);
        $this->assertSame(['Blue', 'b'], [$o[1]['label'], $o[1]['value']]);
    }

    public function testJsonListWithoutLabelUsesTheValue(): void
    {
        $o = OptionParser::parse('[{"value":"x"}, "plain", 7]');
        $this->assertSame(['x', 'plain', '7'], array_column($o, 'label'));
        $this->assertSame(['x', 'plain', '7'], array_column($o, 'value'));
    }

    public function testJsonObjectIsValueToLabel(): void
    {
        $o = OptionParser::parse('{"us":"United States","no":"Norway"}');
        $this->assertSame(['us', 'no'], array_column($o, 'value'));
        $this->assertSame(['United States', 'Norway'], array_column($o, 'label'));
    }

    public function testLinesWithAndWithoutAPipe(): void
    {
        $o = OptionParser::parse("Small | s\n\nLarge|l\n  Extra large  ");
        $this->assertSame(['s', 'l', 'Extra large'], array_column($o, 'value'));
        $this->assertSame(['Small', 'Large', 'Extra large'], array_column($o, 'label'));
    }

    public function testLastPipeSplitsSoLabelsMayContainPipes(): void
    {
        $o = OptionParser::parse('A | B | ab');
        $this->assertSame('A | B', $o[0]['label']);
        $this->assertSame('ab', $o[0]['value']);
    }

    public function testDuplicateValuesKeepTheFirst(): void
    {
        $o = OptionParser::parse("One | 1\nUno | 1\nTwo | 2");
        $this->assertSame(['One', 'Two'], array_column($o, 'label'));
    }

    public function testBrokenJsonSaysSo(): void
    {
        $this->expectException(OptionSourceException::class);
        $this->expectExceptionMessage('not valid JSON');
        OptionParser::parse('[{"label": "x",}');
    }

    public function testJsonItemWithoutValueIsRefused(): void
    {
        $this->expectException(OptionSourceException::class);
        $this->expectExceptionMessage('Item 2');
        OptionParser::parse('[{"label":"a","value":"a"},{"label":"b"}]');
    }

    public function testTooManyOptionsAreRefused(): void
    {
        $lines = implode("\n", range(1, OptionParser::MAX_OPTIONS + 1));
        $this->expectException(OptionSourceException::class);
        OptionParser::parse($lines);
    }

    public function testExactlyTheLimitIsAllowed(): void
    {
        $this->assertCount(OptionParser::MAX_OPTIONS, OptionParser::parse(implode("\n", range(1, OptionParser::MAX_OPTIONS))));
    }

    public function testStaleValuesAreListedOnceAndMarked(): void
    {
        $known = [['label' => 'A', 'value' => 'a']];
        $stale = OptionParser::staleOptions($known, ['a', 'gone', 'gone', '', 'old'], fn ($v) => "$v (old)");
        $this->assertSame(['gone', 'old'], array_column($stale, 'value'));
        $this->assertSame(['gone (old)', 'old (old)'], array_column($stale, 'label'));
    }

    public function testNothingIsStaleWhenAllValuesAreKnown(): void
    {
        $this->assertSame([], OptionParser::staleOptions([['label' => 'A', 'value' => 'a']], ['a'], fn ($v) => $v));
    }

    public function testDefaultValuesKeepOnlyValuesInTheList(): void
    {
        $known = [['value' => 'r'], ['value' => 'b']];
        $this->assertSame(['b', 'r'], OptionParser::defaultValues("b\nnope, r\nb", $known));
        $this->assertSame([], OptionParser::defaultValues('', $known));
    }
}
