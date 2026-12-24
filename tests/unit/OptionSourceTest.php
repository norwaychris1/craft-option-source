<?php

namespace urgesta\optionsource\tests\unit;

use PHPUnit\Framework\TestCase;
use urgesta\optionsource\services\OptionSource;

class OptionSourceTest extends TestCase
{
    protected function setUp(): void
    {
        OptionSource::flush();
        OptionSource::$renders = 0;
        OptionSource::$renderer = static fn (string $twig, array $vars): string => "Alpha | a\nBeta | b";
    }

    protected function tearDown(): void
    {
        OptionSource::$renderer = null;
        OptionSource::flush();
    }

    public function testTheSnippetRunsOnceForManyAsks(): void
    {
        $s = new OptionSource();
        for ($i = 0; $i < 5; $i++) {
            $r = $s->resolve('{{ x }}');
        }
        $this->assertSame(1, OptionSource::$renders);
        $this->assertNull($r['error']);
        $this->assertSame(['a', 'b'], array_column($r['options'], 'value'));
    }

    public function testADifferentSnippetOrContextRunsAgain(): void
    {
        $s = new OptionSource();
        $s->resolve('one');
        $s->resolve('two');
        $s->resolve('one', [], '12-1');
        $this->assertSame(3, OptionSource::$renders);
    }

    public function testFlushForgetsTheAnswer(): void
    {
        $s = new OptionSource();
        $s->resolve('one');
        OptionSource::flush();
        $s->resolve('one');
        $this->assertSame(2, OptionSource::$renders);
    }

    public function testAFailureGivesNoOptionsAndTheMessage(): void
    {
        OptionSource::$renderer = static function () {
            throw new \RuntimeException('Unknown "foo" function.');
        };
        $r = (new OptionSource())->resolve('{{ foo() }}');
        $this->assertSame([], $r['options']);
        $this->assertSame('Unknown "foo" function.', $r['error']);
    }

    public function testAFailureIsAlsoRememberedForTheRequest(): void
    {
        OptionSource::$renderer = static function () {
            throw new \RuntimeException('boom');
        };
        $s = new OptionSource();
        $s->resolve('x');
        $s->resolve('x');
        $this->assertSame(1, OptionSource::$renders);
    }

    public function testUnparsableOutputIsAnErrorNotACrash(): void
    {
        OptionSource::$renderer = static fn () => '[{"label":';
        $r = (new OptionSource())->resolve('x');
        $this->assertSame([], $r['options']);
        $this->assertStringContainsString('not valid JSON', $r['error']);
    }

    public function testAnEmptySnippetIsAnError(): void
    {
        $r = (new OptionSource())->resolve('  ');
        $this->assertNotNull($r['error']);
        $this->assertSame(0, OptionSource::$renders);
    }

    public function testVariablesReachTheRenderer(): void
    {
        $seen = null;
        OptionSource::$renderer = static function (string $t, array $vars) use (&$seen): string {
            $seen = $vars;
            return 'A';
        };
        (new OptionSource())->resolve('x', ['element' => 'E']);
        $this->assertSame(['element' => 'E'], $seen);
    }
}
