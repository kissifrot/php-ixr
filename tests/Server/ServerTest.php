<?php

namespace IXR\tests\Server;

use IXR\Message\Message;
use IXR\Request\Request;
use IXR\Server\ClassServer;
use IXR\Server\Server;
use PHPUnit\Framework\TestCase;

class CapturedResponse extends \RuntimeException
{
}

class CapturingServer extends Server
{
    public function output($xml)
    {
        throw new CapturedResponse($xml);
    }
}

class ServerTest extends TestCase
{
    public function testMulticallRequiresOneListBeforeUnwrappingParameters(): void
    {
        $server = new CapturingServer([], false, true);
        $classServer = new ClassServer('.', true);
        $entry = ['methodName' => 'system.listMethods', 'params' => []];
        foreach ([[], [false], [$entry], [[], []]] as $args) {
            $request = new Request('system.multicall', $args);
            try {
                $server->serve($request->getXml());
                $this->fail('Expected an XML-RPC response');
            } catch (CapturedResponse $response) {
                $message = new Message($response->getMessage());
                $this->assertTrue($message->parse());
                $this->assertSame('fault', $message->messageType);
                $this->assertSame(-32602, $message->faultCode);
            }
            $this->assertSame(-32602, $classServer->call('system.multicall', $args)->code);
        }
        $this->assertSame([], $classServer->call('system.multicall', [[]]));
        $this->assertSame([[$classServer->listMethods([])]], $classServer->call('system.multicall', [[$entry]]));
    }

    public function testMissingCallbacksReturnFaultsWithoutStoppingTheBatch(): void
    {
        $server = new Server([
            'missing' => 'ixr_missing_function',
            'local' => 'this:missingMethod',
            'object' => [new \stdClass(), 'missingMethod'],
            'length' => 'strlen',
        ], false, true);
        $results = $server->multiCall([
            ['methodName' => 'missing', 'params' => []],
            ['methodName' => 'local', 'params' => []],
            ['methodName' => 'object', 'params' => []],
            ['methodName' => 'length', 'params' => ['abc']],
        ]);

        foreach (['missing', 'local', 'object'] as $index => $method) {
            $this->assertSame(-32601, $results[$index]['faultCode']);
            $this->assertStringContainsString($method, $results[$index]['faultString']);
        }
        $this->assertSame([3], $results[3]);
    }

    public function testErrorAcceptsCodeWithoutMessage(): void
    {
        $server = new CapturingServer([], false, true);
        foreach (['', '0'] as $text) {
            try {
                if ($text === '') {
                    $server->error(1001);
                } else {
                    $server->error(1001, $text);
                }
                $this->fail('Expected an XML-RPC fault');
            } catch (CapturedResponse $response) {
                $message = new Message($response->getMessage());
                $this->assertTrue($message->parse());
                $this->assertSame(1001, $message->faultCode);
                $this->assertSame($text, $message->faultString);
            }
        }
    }

    public function testSystemMethodsIgnoreSingleScalarArgument(): void
    {
        $server = new Server(wait: true);
        $results = $server->multiCall([
            ['methodName' => 'system.listMethods', 'params' => [1]],
            ['methodName' => 'system.getCapabilities', 'params' => [false]],
        ]);

        $this->assertSame([$server->listMethods([])], $results[0]);
        $this->assertSame([$server->getCapabilities([])], $results[1]);
    }

    public function testNumericMethodNamesRequireAnExactMatch(): void
    {
        $server = new Server(['01' => 'strlen'], wait: true);
        $results = $server->multiCall([
            ['methodName' => '1', 'params' => ['abc']],
            ['methodName' => '01', 'params' => ['abc']],
        ]);

        $this->assertSame(-32601, $results[0]['faultCode']);
        $this->assertSame([3], $results[1]);
    }

    public function testMulticallKeepsFaultsLocalAndContinuesInOrder(): void
    {
        $server = new Server([
            'wiki.length' => 'strlen',
            'wiki.join' => function ($args) {
                return implode(':', $args);
            },
        ], false, true);

        $results = $server->multiCall([
            ['methodName' => 'wiki.length', 'params' => ['start']],
            ['methodName' => 'wiki.unknown', 'params' => []],
            ['methodName' => 'system.multicall', 'params' => []],
            ['methodName' => 'wiki.join', 'params' => ['wiki', 'start']],
        ]);

        $this->assertSame([5], $results[0]);
        $this->assertSame(-32601, $results[1]['faultCode']);
        $this->assertStringContainsString('wiki.unknown', $results[1]['faultString']);
        $this->assertSame(-32600, $results[2]['faultCode']);
        $this->assertSame(['wiki:start'], $results[3]);
    }
}
