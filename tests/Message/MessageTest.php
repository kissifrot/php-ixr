<?php

namespace IXR\tests\Message;

use IXR\Message\Message;
use PHPUnit\Framework\TestCase;

class MessageTest extends TestCase
{
    public function testEmptyAndWhitespaceValuesPreservePositions(): void
    {
        $message = new Message('<methodCall><methodName>save</methodName><params>
            <param><value/></param>
            <param><value><array><data>
                <value></value><value>  </value><value>0</value>
                <value> <int>0</int> </value><value><string/></value>
                <value><struct><member><name>name</name><value/></member></struct></value>
            </data></array></value></param>
            <param><value>last</value></param>
        </params></methodCall>');

        $this->assertTrue($message->parse());
        $this->assertSame(['', ['', '  ', '0', 0, '', ['name' => '']], 'last'], $message->params);
    }

    public function testIncompleteFaultsFailWithoutExposingMissingFields(): void
    {
        $code = '<member><name>faultCode</name><value><int>1</int></value></member>';
        $text = '<member><name>faultString</name><value>Oops</value></member>';
        $invalid = '<member><name>faultString</name><value><struct/></value></member>';
        $badCode = '<member><name>faultCode</name><value>unknown</value></member>';
        foreach (['', $code, $text, $code . $invalid, $badCode . $text] as $members) {
            $message = new Message('<methodResponse><fault><value><struct>' . $members
                . '</struct></value></fault></methodResponse>');
            $this->assertFalse($message->parse());
        }
    }

    public function testStandaloneFaultAcceptsNumericStringCodeAndExtraMembers(): void
    {
        $message = new Message('<fault><value><struct>
            <member><name>faultCode</name><value>-42</value></member>
            <member><name>faultString</name><value/></member>
            <member><name>detail</name><value>context</value></member>
        </struct></value></fault>');
        $this->assertTrue($message->parse());
        $this->assertSame('fault', $message->messageType);
        $this->assertSame(-42, $message->faultCode);
        $this->assertSame('', $message->faultString);
        $this->assertSame('context', $message->params[0]['detail']);
    }

    public function testInvalidDatesAndMalformedMembersFailParsing(): void
    {
        foreach ([
            '<dateTime.iso8601>not-a-date</dateTime.iso8601>',
            '<dateTime.iso8601/>',
            '<struct><name>orphan</name></struct>',
            '<struct><member><value>missing name</value></member></struct>',
        ] as $value) {
            $message = new Message('<methodResponse><params><param><value>' . $value
                . '</value></param></params></methodResponse>');
            $this->assertFalse($message->parse(), $value);
        }
    }

    public function testUntypedValue(): void
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>
                <methodCall>
                    <methodName>wiki.getBackLinks</methodName>
                    <params>
                        <param>
                            <value> change  </value>
                        </param>
                    </params>
                </methodCall>';

        $ixrmsg = new Message($xml);
        $this->assertTrue($ixrmsg->parse());

        $this->assertEquals('methodCall', $ixrmsg->messageType);
        $this->assertEquals('wiki.getBackLinks', $ixrmsg->methodName);
        $this->assertEquals([' change  '], $ixrmsg->params);
    }

    public function testStringValue(): void
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>
                <methodCall>
                    <methodName>wiki.getBackLinks</methodName>
                    <params>
                        <param>
                            <value>
                                <string> change  </string>
                            </value>
                        </param>
                    </params>
                </methodCall>';

        $ixrmsg = new Message($xml);
        $this->assertTrue($ixrmsg->parse());

        $this->assertEquals('methodCall', $ixrmsg->messageType);
        $this->assertEquals('wiki.getBackLinks', $ixrmsg->methodName);
        $this->assertEquals([' change  '], $ixrmsg->params);
    }

    public function testEmptyValue(): void
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>
                <methodCall>
                    <methodName>wiki.getBackLinks</methodName>
                    <params>
                        <param>
                            <value>
                                <string></string>
                            </value>
                        </param>
                    </params>
                </methodCall>';

        $ixrmsg = new Message($xml);
        $this->assertTrue($ixrmsg->parse());

        $this->assertEquals('methodCall', $ixrmsg->messageType);
        $this->assertEquals('wiki.getBackLinks', $ixrmsg->methodName);
        $this->assertEquals([''], $ixrmsg->params);
    }

    public function testStruct(): void
    {
        $xml = '<?xml version=\'1.0\'?>
                <methodCall>
                    <methodName>wiki.putPage</methodName>
                    <params>
                        <param>
                            <value><string>start</string></value>
                        </param>
                        <param>
                            <value><string>test text   </string></value>
                        </param>
                        <param>
                            <value><struct>
                                <member>
                                    <name>sum</name>
                                    <value><string>xmlrpc edit</string></value>
                                </member>
                                <member>
                                    <name>minor</name>
                                    <value><string>1</string></value>
                                </member>
                            </struct></value>
                        </param>
                    </params>
                </methodCall>';

        $ixrmsg = new Message($xml);
        $this->assertTrue($ixrmsg->parse());

        $this->assertEquals('methodCall', $ixrmsg->messageType);
        $this->assertEquals('wiki.putPage', $ixrmsg->methodName);
        $this->assertEquals(['start', 'test text   ', ['sum' => 'xmlrpc edit', 'minor' => '1']], $ixrmsg->params);
    }

    public function testLargePageSpansMultipleParserChunks(): void
    {
        $text = str_repeat("é & <wiki>\n", 30000);
        $request = new \IXR\Request\Request('wiki.putPage', ['start', $text, ['minor' => false]]);
        $message = new Message($request->getXml());

        $this->assertTrue($message->parse());
        $this->assertSame(['start', $text, ['minor' => false]], $message->params);
    }

    public function testNestedResponsePreservesScalarTypes(): void
    {
        $xml = '<methodResponse><params><param><value><array><data>
            <value><i4>0</i4></value>
            <value><double>1.5</double></value>
            <value><boolean>1</boolean></value>
            <value><boolean> 0 </boolean></value>
            <value><string>0</string></value>
            <value><array><data/></array></value>
        </data></array></value></param></params></methodResponse>';
        $message = new Message($xml);

        $this->assertTrue($message->parse());
        $this->assertSame([[0, 1.5, true, false, '0', []]], $message->params);
    }

    public function testSimpleDoctypeIsIgnoredButRepeatedDeclarationIsRejected(): void
    {
        $doctype = '<!DOCTYPE methodCall>';
        $call = '<methodCall><methodName>version</methodName><params/></methodCall>';
        $message = new Message($doctype . $call);
        $this->assertTrue($message->parse());
        $this->assertSame('version', $message->methodName);
        $this->assertFalse((new Message($doctype))->parse());
        $this->assertFalse((new Message($doctype . $doctype . $call))->parse());
    }

    public function testRejectsExcessiveElementCountBeforeParsing(): void
    {
        $xml = '<methodCall><methodName>bulk</methodName><params>'
            . str_repeat('<param><value><int>1</int></value></param>', 10000)
            . '</params></methodCall>';
        $message = new Message($xml);
        $this->assertFalse($message->parse());
        $this->assertNull($message->methodName);
    }

    public function testRejectsEmptyUnexpectedAndIncompleteDocuments(): void
    {
        foreach (['', '<?xml version="1.0"?>', '<html>Unavailable</html>', '<methodCall><params>'] as $xml) {
            $message = new Message($xml);
            $this->assertFalse($message->parse(), $xml);
        }
    }
}
