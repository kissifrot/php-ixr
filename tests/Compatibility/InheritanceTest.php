<?php

namespace IXR\tests\Compatibility;

use IXR\Message\Error;
use IXR\Message\Message;
use IXR\Server\Server;
use PHPUnit\Framework\TestCase;

// Mirror the overrides in DokuWiki release-2026-07-14d, inc/Remote/XmlRpcServer.php.
class CustomServer extends Server
{
    public $response;

    public function __construct($wait = false)
    {
        parent::__construct(false, false, $wait);
    }

    public function serve($data = false)
    {
        parent::serve($data);
    }

    protected function call($methodname, $args)
    {
        if ($methodname === 'wiki.getPage') {
            return $args;
        }

        return new IXR_Error(-32604, 'Forbidden <' . $methodname . '> & private');
    }

    public function output($xml)
    {
        $this->response = new Message($xml);
        // Server::output normally exits, including on faults.
        throw new ResponseSent();
    }
}

class ResponseSent extends \RuntimeException
{
}

// inc/Remote/IXR/Client.php replaces the transport and uses inherited error handling.
class CustomClient extends \IXR\Client\Client
{
    public function query(...$args)
    {
        return $this->handleError(-32300, 'transport error');
    }
}

// inc/deprecated.php implements the legacy names through inheritance.
// Keep them in the test namespace to avoid defining global aliases.
class IXR_Client extends CustomClient {}
class IXR_ClientMulticall extends \IXR\Client\ClientMulticall {}
class IXR_Server extends Server {}
class IXR_IntrospectionServer extends \IXR\Server\IntrospectionServer {}
class IXR_Request extends \IXR\Request\Request {}
class IXR_Message extends Message {}
class IXR_Error extends Error {}
class IXR_Date extends \IXR\DataType\Date {}
class IXR_Base64 extends \IXR\DataType\Base64 {}
class IXR_Value extends \IXR\DataType\Value {}

class InheritanceTest extends TestCase
{
    private function serve($xml)
    {
        $server = new CustomServer(true);
        try {
            $server->serve($xml);
            $this->fail('Expected an XML-RPC response');
        } catch (ResponseSent $e) {
            $this->assertTrue($server->response->parse());
            return $server->response;
        }
    }

    public function testOverrideReceivesSingleArgumentAsArray(): void
    {
        $request = new IXR_Request('wiki.getPage', ['wiki:start']);
        $response = $this->serve($request->getXml());
        $this->assertSame('methodResponse', $response->messageType);
        $this->assertSame([['wiki:start']], $response->params);
    }

    public function testCallWithoutParamsPassesEmptyArgumentList(): void
    {
        $response = $this->serve('<methodCall><methodName>wiki.getPage</methodName></methodCall>');
        $this->assertSame([[]], $response->params);
    }

    public function testOverrideReturnsFault(): void
    {
        $request = new IXR_Request('wiki.putPage', ['wiki:start', 'text']);
        $response = $this->serve($request->getXml());
        $this->assertSame('fault', $response->messageType);
        $this->assertSame(-32604, $response->faultCode);
        $this->assertSame('Forbidden <wiki.putPage> & private', $response->faultString);
    }

    public function testInvalidRequestsAreRejectedBeforeDispatch(): void
    {
        $invalidDate = '<methodCall><methodName>wiki.getPage</methodName><params><param>'
            . '<value><dateTime.iso8601>not-a-date</dateTime.iso8601></value></param></params></methodCall>';
        $this->assertSame(-32700, $this->serve($invalidDate)->faultCode);
        $this->assertSame(-32600, $this->serve('<methodCall><methodName> </methodName></methodCall>')->faultCode);
        $this->assertSame(-32700, $this->serve('<methodCall>')->faultCode);
        $this->assertSame(-32600, $this->serve('<methodCall><params/></methodCall>')->faultCode);
        $this->assertSame(-32600, $this->serve('<methodResponse></methodResponse>')->faultCode);
    }

    public function testLegacyClients(): void
    {
        $client = new IXR_Client('wiki.example', '/lib/exe/xmlrpc.php', 80, 15, 5);
        $this->assertSame(5, $client->getTimeoutIo());
        $this->assertFalse($client->query('wiki.getPage', 'start'));
        $this->assertSame(-32300, $client->getErrorCode());

        $multi = new IXR_ClientMulticall('http://wiki.example/lib/exe/xmlrpc.php');
        $this->assertFalse($multi->isError());
    }

    public function testLegacyServers(): void
    {
        $server = new IXR_Server(false, false, true);
        $this->assertContains('system.multicall', $server->listMethods([]));

        $server = new IXR_IntrospectionServer();
        $server->addCallback('wiki.length', 'strlen', ['int', 'string'], 'Page length');
        $this->assertSame('Page length', $server->call('system.methodHelp', ['wiki.length']));
        $this->assertSame(4, $server->call('wiki.length', ['page']));
        $this->assertSame(-32602, $server->call('wiki.length', [42])->code);
    }

    public function testLegacyValuesRoundTripInsideStruct(): void
    {
        $date = new IXR_Date('2010-08-17T12:23:14+03:00');
        $media = new IXR_Base64("\x00\xff");
        $value = new IXR_Value(['modified' => $date, 'media' => $media], 'struct');
        $message = new IXR_Message('<methodResponse><params><param><value>' . $value->getXml()
            . '</value></param></params></methodResponse>');
        $this->assertTrue($message->parse());
        $this->assertSame(1282036994, $message->params[0]['modified']->getTimestamp());
        $this->assertSame("\x00\xff", $message->params[0]['media']);
    }
}
