<?php

namespace IXR\tests\Server;

use IXR\Server\Server;
use PHPUnit\Framework\TestCase;

class ServerTest extends TestCase
{
    public function testMulticallKeepsFaultsLocalAndContinuesInOrder()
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
