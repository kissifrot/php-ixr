<?php

namespace IXR\tests\Server;

use IXR\DataType\Base64;
use IXR\DataType\Date;
use IXR\Message\Error;
use IXR\Server\IntrospectionServer;
use PHPUnit\Framework\TestCase;

class IntrospectionServerTest extends TestCase
{
    /** @dataProvider parameterTypes */
    public function testOnlyMatchingTypesReachCallback($type, $valid, $invalid)
    {
        $server = new IntrospectionServer();
        $calls = [];
        $server->addCallback('echo', function ($arg) use (&$calls) {
            $calls[] = $arg;
            return $arg;
        }, [$type, $type], 'Return the argument');

        $this->assertSame($valid, $server->call('echo', [$valid]));
        $error = $server->call('echo', [$invalid]);
        $this->assertInstanceOf(Error::class, $error);
        $this->assertSame(-32602, $error->code);
        $this->assertSame([$valid], $calls);
    }

    public static function parameterTypes()
    {
        return [
            'integer' => ['int', 0, '0'],
            'i4' => ['i4', -1, 1.5],
            'boolean' => ['boolean', false, 0],
            'double' => ['double', 1.5, 1],
            'float' => ['float', 0.0, '0.0'],
            'string' => ['string', '', false],
            'decoded base64' => ['base64', "\x00\xff", []],
            'dateTime' => ['dateTime.iso8601', new Date(0), '19700101T00:00:00'],
            'date' => ['date', new Date(1), 1],
        ];
    }

    /** @dataProvider falsyArguments */
    public function testDirectCallPreservesFalsyArgument($type, $value)
    {
        $server = new IntrospectionServer();
        $server->addCallback('echo', function ($arg) {
            return $arg;
        }, [$type, $type], 'Return the argument');

        $this->assertSame($value, $server->call('echo', $value));
    }

    public static function falsyArguments()
    {
        return [
            'false' => ['boolean', false],
            'zero' => ['int', 0],
            'floating point zero' => ['double', 0.0],
            'empty string' => ['string', ''],
            'string zero' => ['string', '0'],
        ];
    }

    public function testNullRepresentsNoParameters()
    {
        $server = new IntrospectionServer();
        $this->assertSame($server->listMethods([]), $server->call('system.listMethods', null));
    }

    public function testWrongArgumentCountReturnsFault()
    {
        $server = new IntrospectionServer();
        $this->assertSame(-32602, $server->call('system.methodHelp', [])->code);
        $this->assertSame(-32602, $server->call('system.methodHelp', ['a', 'b'])->code);
    }

    public function testSignatureDescribesReturnValueThenParameters()
    {
        $server = new IntrospectionServer();
        $types = ['struct', 'string', 'int', 'double', 'boolean', 'dateTime.iso8601', 'base64', 'array'];
        $server->addCallback('pages.update', function () {}, $types, 'Update pages');

        $signature = $server->call('system.methodSignature', 'pages.update');
        $this->assertCount(count($types), $signature);
        $this->assertNotSame(array_values($signature[0]), $signature[0]);
        $this->assertIsString($signature[1]);
        $this->assertIsInt($signature[2]);
        $this->assertIsFloat($signature[3]);
        $this->assertIsBool($signature[4]);
        $this->assertInstanceOf(Date::class, $signature[5]);
        $this->assertInstanceOf(Base64::class, $signature[6]);
        $this->assertSame(array_values($signature[7]), $signature[7]);
        $this->assertSame(-32601, $server->call('system.methodSignature', ['unknown'])->code);
    }
}
