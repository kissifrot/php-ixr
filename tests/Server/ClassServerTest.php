<?php

namespace IXR\tests\Server;

use IXR\Message\Message;
use IXR\Request\Request;
use IXR\Server\ClassServer;
use PHPUnit\Framework\TestCase;

class PageService
{
    public function arguments(mixed $args): mixed
    {
        return $args;
    }

    private function hidden()
    {
        return 'private';
    }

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
    public function testParsedCallWithoutParametersPassesAnEmptyList(): void
    {
        $server = new ClassServer(wait: true);
        $server->registerObject(new PageService(), ['arguments'], 'pages');
        $request = new Request('pages.arguments', []);
        $message = new Message($request->getXml());

        $this->assertTrue($message->parse());
        $this->assertSame([], $server->call($message->methodName, $message->params));
    }

    public function testDirectCallPreservesNullAndScalarArguments(): void
    {
        $server = new ClassServer(wait: true);
        $server->registerObject(new PageService(), ['arguments'], 'pages');

        $this->assertNull($server->call('pages.arguments', null));
        $this->assertFalse($server->call('pages.arguments', false));
        $this->assertFalse($server->call('pages.arguments', [false]));
        $this->assertSame([], $server->call('pages.arguments', []));
    }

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
        $server->registerObject(new PageService(), ['unknown', 'hidden'], 'pages');

        $this->assertSame(3, $server->call('length', ['abc']));
        $this->assertSame(-32601, $server->call('missing', [])->code);
        $this->assertSame(-32601, $server->call('pages.unknown', [])->code);
        $this->assertSame(-32601, $server->call('pages.hidden', [])->code);
    }
}
