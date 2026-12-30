<?php

namespace IXR\tests\DataType;

use IXR\DataType\Value;
use IXR\Message\Message;
use IXR\Request\Request;
use PHPUnit\Framework\TestCase;

class ValueTest extends TestCase
{
    public function testZeroPaddedKeysRoundTripAsStructMembers(): void
    {
        $items = ['00' => 'first', '01' => 'second'];
        $request = new Request('items.update', [$items]);
        $message = new Message($request->getXml());

        $this->assertTrue($message->parse());
        $this->assertSame([$items], $message->params);
    }

    public function testObjectWithFloatingPointAndEscapedMemberName(): void
    {
        $fields = ['price' => 12.5, 'title & subtitle' => 'A < B'];
        $request = new Request('item.save', [(object) $fields]);
        $this->assertStringContainsString('<double>12.5</double>', $request->getXml());
        $this->assertStringContainsString('<name>title &amp; subtitle</name>', $request->getXml());

        $message = new Message($request->getXml());
        $this->assertTrue($message->parse());
        $this->assertSame([$fields], $message->params);
    }

    public function testSparseNumericKeysArePreservedAsStructMembers(): void
    {
        $items = [0 => 'first', 2 => 'third'];
        $request = new Request('items.update', [$items]);
        $this->assertStringContainsString('<struct>', $request->getXml());
        $message = new Message($request->getXml());
        $this->assertTrue($message->parse());
        $this->assertSame([$items], $message->params);
    }

    public function testExplicitTypeDistinguishesEmptyStructFromEmptyArray(): void
    {
        $this->assertStringContainsString('<struct>', (new Value([], 'struct'))->getXml());
        $this->assertStringContainsString('<array>', (new Value([]))->getXml());
    }
}
