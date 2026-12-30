<?php

namespace IXR\tests\Server;

use IXR\DataType\Base64;
use IXR\DataType\Date;
use IXR\Message\Error;
use IXR\Message\Message;
use IXR\Server\IntrospectionServer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class IntrospectionServerTest extends TestCase
{
    public function testUnknownHelpReturnsFaultAndBatchContinues(): void
    {
        $server = new IntrospectionServer();
        $server->addCallback('01', 'strlen', ['int', 'string'], 'Length');
        $results = $server->call('system.multicall', [[
            ['methodName' => 'system.methodHelp', 'params' => ['unknown']],
            ['methodName' => '1', 'params' => ['abc']],
            ['methodName' => 'system.methodHelp', 'params' => ['01']],
        ]]);

        $this->assertSame(-32601, $results[0]['faultCode']);
        $this->assertStringContainsString('unknown', $results[0]['faultString']);
        $this->assertSame(-32601, $results[1]['faultCode']);
        $this->assertSame(['Length'], $results[2]);
    }

    public function testStructWithSequentialNumericMemberNamesReachesCallback(): void
    {
        $message = new Message('<methodCall><methodName>items.save</methodName>
            <params><param><value><struct>
                <member><name>0</name><value><string>first</string></value></member>
                <member><name>1</name><value><string>second</string></value></member>
            </struct></value></param></params></methodCall>');
        $this->assertTrue($message->parse());

        $server = new IntrospectionServer();
        $server->addCallback('items.save', function (array $items) {
            return $items;
        }, ['array', 'struct'], 'Save items');

        $this->assertSame(['first', 'second'], $server->call($message->methodName, $message->params));
    }

    public function testMulticallRequiresPositionalParamsButAllowsAssociativeArgument(): void
    {
        $server = new IntrospectionServer();
        $server->addCallback('items.keys', 'array_keys', ['array', 'array'], 'Return keys');
        $item = ['id' => 42];
        $results = $server->call('system.multicall', [[
            ['methodName' => 'items.keys', 'params' => $item],
            ['methodName' => 'items.keys', 'params' => [$item]],
        ]]);

        $this->assertSame(-32602, $results[0]['faultCode']);
        $this->assertSame([['id']], $results[1]);
    }

    public function testEmptyContainersMatchBothCompoundTypes(): void
    {
        $server = new IntrospectionServer();
        foreach (['array', 'struct'] as $type) {
            $server->addCallback('echo', function (array $value) {
                return $value;
            }, [$type, $type], 'Echo');
            $this->assertSame([], $server->call('echo', [[]]));
        }
    }

    public function testSignatureIncludesFloatAndDateAliases(): void
    {
        $server = new IntrospectionServer();
        $server->addCallback('sample', function () {}, ['float', 'date'], 'Sample');
        $signature = $server->call('system.methodSignature', ['sample']);
        $this->assertIsFloat($signature[0]);
        $this->assertInstanceOf(Date::class, $signature[1]);
    }

    public function testMulticallExposesItsSignatureAndHelp(): void
    {
        $server = new IntrospectionServer();
        $this->assertSame([['array'], ['array']], $server->call('system.methodSignature', ['system.multicall']));
        $this->assertNotEmpty($server->call('system.methodHelp', ['system.multicall']));
    }

    public function testMulticallValidatesEachCallAndContinuesAfterFaults(): void
    {
        $server = new IntrospectionServer();
        $server->addCallback('wiki.length', 'strlen', ['int', 'string'], 'Page length');

        $results = $server->call('system.multicall', [[
            ['methodName' => 'wiki.length', 'params' => ['page']],
            ['methodName' => 'wiki.length', 'params' => [42]],
            ['methodName' => 'wiki.unknown', 'params' => []],
            ['methodName' => 'system.multicall', 'params' => []],
            ['methodName' => 'wiki.length'],
            ['methodName' => 'wiki.length', 'params' => ['']],
        ]]);

        $this->assertSame([4], $results[0]);
        $this->assertSame(-32602, $results[1]['faultCode']);
        $this->assertSame(-32601, $results[2]['faultCode']);
        $this->assertSame(-32600, $results[3]['faultCode']);
        $this->assertSame(-32602, $results[4]['faultCode']);
        $this->assertSame([0], $results[5]);
    }

    public function testMulticallRequiresOneList(): void
    {
        $server = new IntrospectionServer();
        $this->assertSame([], $server->call('system.multicall', [[]]));
        foreach ([[], [[], []], ['invalid'], [['methodName' => 'wiki.length', 'params' => []]]] as $args) {
            $this->assertSame(-32602, $server->call('system.multicall', $args)->code);
        }
    }

    public function testSignatureChecksEachArgumentInOrder(): void
    {
        $server = new IntrospectionServer();
        $server->addCallback(
            'items.update',
            static fn ($args) => $args,
            ['array', 'int', 'string', 'boolean'],
            'Update an item'
        );

        $args = [0, 'draft', false];
        $this->assertSame($args, $server->call('items.update', $args));
        $this->assertSame(-32602, $server->call('items.update', [0, 'draft', 0])->code);
    }

    public function testStructArgumentReachesCallbackIntact(): void
    {
        $server = new IntrospectionServer();
        $server->addCallback('item.save', static fn ($item) => $item, ['struct', 'struct'], 'Save item');
        $item = ['id' => 1, 'published' => false];
        $this->assertSame($item, $server->call('item.save', [$item]));
    }

    public function testEmptySignatureAcceptsOnlyCallsWithoutArguments(): void
    {
        $server = new IntrospectionServer();
        $server->addCallback('ping', static fn () => 'pong', [], 'Check availability');

        $this->assertSame('pong', $server->call('ping', []));
        $this->assertSame(-32602, $server->call('ping', [1])->code);
    }

    #[DataProvider('parameterTypes')]
    public function testOnlyMatchingTypesReachCallback($type, $valid, $invalid): void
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

    public static function parameterTypes(): array
    {
        return [
            'list' => ['array', [1, 2], 42],
            'struct' => ['struct', ['id' => 1], 42],
            'associative array' => ['array', ['id' => 1], 'text'],
            'list as struct' => ['struct', [1, 2], false],
            'scalar as array' => ['array', [], false],
            'scalar as struct' => ['struct', [], 'text'],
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

    #[DataProvider('falsyArguments')]
    public function testDirectCallPreservesFalsyArgument($type, $value): void
    {
        $server = new IntrospectionServer();
        $server->addCallback('echo', function ($arg) {
            return $arg;
        }, [$type, $type], 'Return the argument');

        $this->assertSame($value, $server->call('echo', $value));
    }

    public static function falsyArguments(): array
    {
        return [
            'false' => ['boolean', false],
            'zero' => ['int', 0],
            'floating point zero' => ['double', 0.0],
            'empty string' => ['string', ''],
            'string zero' => ['string', '0'],
        ];
    }

    public function testNullRepresentsNoParameters(): void
    {
        $server = new IntrospectionServer();
        $this->assertSame($server->listMethods([]), $server->call('system.listMethods', null));
    }

    public function testDirectCallToUnknownMethodReturnsFault(): void
    {
        $error = (new IntrospectionServer())->call('pages.unknown', []);
        $this->assertSame(-32601, $error->code);
        $this->assertStringContainsString('pages.unknown', $error->message);
    }

    public function testWrongArgumentCountReturnsFault(): void
    {
        $server = new IntrospectionServer();
        $this->assertSame(-32602, $server->call('system.methodHelp', [])->code);
        $this->assertSame(-32602, $server->call('system.methodHelp', ['a', 'b'])->code);
    }

    public function testSignatureDescribesReturnValueThenParameters(): void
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
