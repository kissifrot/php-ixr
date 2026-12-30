<?php

namespace IXR\tests\Server;

use IXR\Server\Server;
use PHPUnit\Framework\TestCase;

class ServerTest extends TestCase
{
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
