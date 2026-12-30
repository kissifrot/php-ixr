<?php

namespace IXR\tests\Server;

use IXR\Server\ClassServer;
use PHPUnit\Framework\TestCase;

class PageService
{
    public function title($page)
    {
        return strtoupper($page);
    }

    public function join($parts)
    {
        return implode(':', $parts);
    }
}

class ClassServerTest extends TestCase
{
    public function testDefaultPrefixOnlyExposesRegisteredMethods(): void
    {
        $server = new ClassServer('.', true);
        $service = new PageService();
        $server->registerObject($service, ['title']);
        $prefix = get_class($service) . '.';

        $this->assertSame('START', $server->call($prefix . 'title', ['start']));
        $this->assertSame(-32601, $server->call($prefix . 'join', [])->code);
    }

    public function testAliasWithCustomPrefixAndDelimiter(): void
    {
        $server = new ClassServer('/', true);
        $server->registerObject(new PageService(), [['join', 'path']], 'pages');

        $this->assertSame('wiki:start', $server->call('pages/path', ['wiki', 'start']));
        $this->assertSame(-32601, $server->call('pages/join', [])->code);
        $this->assertContains('pages/path', $server->call('system.listMethods', []));
    }

    public function testFunctionAndMissingCallbacks(): void
    {
        $server = new ClassServer('.', true);
        $server->addMethod('length', 'strlen');
        $server->addMethod('missing', 'ixr_missing_function');
        $server->registerObject(new PageService(), ['unknown'], 'pages');

        $this->assertSame(3, $server->call('length', ['abc']));
        $this->assertSame(-32601, $server->call('missing', [])->code);
        $this->assertSame(-32601, $server->call('pages.unknown', [])->code);
    }
}
