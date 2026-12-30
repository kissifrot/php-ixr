<?php

namespace IXR\tests\Client;

use IXR\Client\Client;
use IXR\Client\ClientMulticall;
use IXR\Message\Error;
use IXR\Message\Message;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
class ClientTest extends TestCase
{
    use QueryStateTests;

    protected function createClient(): Client
    {
        require_once __DIR__ . '/Socket.php';
        return new Client('http://blog.example:8080/rpc');
    }

    public function testErrorAccessorsBeforeAnyFailure(): void
    {
        $client = new Client('http://blog.example/rpc');
        $this->assertFalse($client->isError());
        $this->assertNull($client->getErrorCode());
        $this->assertNull($client->getErrorMessage());
    }

    public static $request = '';
    public static $response;
    public static $writeLimit;

    private function reply($body, $status = '200 OK')
    {
        require_once __DIR__ . '/Socket.php';
        self::$response = "HTTP/1.0 $status\r\nContent-Type: text/xml\r\n\r\n" . $body;
    }

    private function readRequest()
    {
        list($headers, $xml) = explode("\r\n\r\n", self::$request, 2);
        $lines = explode("\r\n", $headers);
        $this->assertSame('POST /xmlrpc.php?site=1 HTTP/1.0', $lines[0]);
        $this->assertContains('Host: blog.example', $lines);
        $this->assertContains('Content-Type: text/xml', $lines);
        $this->assertContains('Content-Length: ' . strlen($xml), $lines);
        $message = new Message($xml);
        $this->assertTrue($message->parse());
        $this->assertSame('methodCall', $message->messageType);
        return $message;
    }

    // Kalkun, application/plugins/sms_to_wordpress/sms_to_wordpress.php
    public function testQueryPreservesEmptyArgumentAndUtf8Struct(): void
    {
        $post = [
            'title' => 'Post from SMS',
            'description' => "Été & <soleil>\n☀",
            'post_type' => 'post',
            'post_status' => 'publish',
            'mt_keywords' => 'sms,kalkun',
            'publish' => 1,
        ];
        $this->reply('<methodResponse><params><param><value><string>123</string></value></param></params></methodResponse>');
        $client = new Client('http://blog.example:8080/xmlrpc.php?site=1');
        $this->assertTrue($client->query('metaWeblog.newPost', '', 'user', 'p&ss', $post));
        $this->assertFalse($client->isError());
        $this->assertSame('123', $client->getResponse());

        $request = $this->readRequest();
        $this->assertSame('metaWeblog.newPost', $request->methodName);
        $this->assertSame(['', 'user', 'p&ss', $post], $request->params);
    }

    public function testMulticallPreservesOrderAndArguments(): void
    {
        $this->reply('<methodResponse><params><param><value><array><data/></array></value></param></params></methodResponse>');
        $client = new ClientMulticall('blog.example', '/xmlrpc.php?site=1', 8080);
        $client->addCall('wiki.getPage', 'start');
        $client->addCall('wiki.getVersion');
        $this->assertTrue($client->query());
        $request = $this->readRequest();
        $this->assertSame('system.multicall', $request->methodName);
        $this->assertSame([[
            ['methodName' => 'wiki.getPage', 'params' => ['start']],
            ['methodName' => 'wiki.getVersion', 'params' => []],
        ]], $request->params);
    }

    public function testMulticallRetryKeepsQueuedCallsAndClearsError(): void
    {
        require_once __DIR__ . '/Socket.php';
        $client = new ClientMulticall('blog.example', '/xmlrpc.php?site=1', 8080);
        $client->addCall('wiki.getPage', 'start');
        self::$response = false;
        $this->assertFalse($client->query());
        $this->assertTrue($client->isError());

        self::$response = self::success(
            '<array><data><value><array><data><value>page</value></data></array></value></data></array>'
        );
        $this->assertTrue($client->query());
        $this->assertFalse($client->isError());
        $this->assertSame([['page']], $client->getResponse());
        $this->assertSame([[['methodName' => 'wiki.getPage', 'params' => ['start']]]], $this->readRequest()->params);
    }

    public function testInvalidStatusLinesAreTransportFailures(): void
    {
        $client = $this->createClient();
        foreach (['200 OK', 'HTTP/1.1 2000', 'HTTP/1.1 101 Switching Protocols'] as $status) {
            self::$response = str_replace('HTTP/1.1 200 OK', $status, self::success('ignored'));
            $this->assertFalse($client->query('ping'));
            $this->assertSame(-32300, $client->getErrorCode());
        }
    }

    public function testIncompleteHeadersAreATransportFailure(): void
    {
        $client = $this->createClient();
        self::$response = "HTTP/1.1 200 OK\r\nContent-Type: text/xml\r\n";
        $this->assertFalse($client->query('ping'));
        $this->assertSame(-32300, $client->getErrorCode());
    }

    public function testPartialWritesSendTheWholeRequest(): void
    {
        $client = $this->createClient();
        self::$writeLimit = 23;
        self::$response = self::success('pong');
        $this->assertTrue($client->query('ping'));

        list($headers, $body) = explode("\r\n\r\n", self::$request, 2);
        $this->assertStringContainsString('Content-Length: ' . strlen($body), $headers);
        $message = new Message($body);
        $this->assertTrue($message->parse());
        $this->assertSame('ping', $message->methodName);
    }

    public function testStalledWriteReturnsTransportError(): void
    {
        $client = $this->createClient();
        self::$writeLimit = 0;
        self::$response = self::success('pong');
        $this->assertFalse($client->query('ping'));
        $this->assertSame(-32300, $client->getErrorCode());
    }

    public function testConnectionFailureBeforeSendingRequest(): void
    {
        require_once __DIR__ . '/Socket.php';
        self::$response = false;
        $client = new Client('blog.example', '/rpc', 8080, 0);
        $this->assertFalse($client->query('page.id', 'start'));
        $this->assertSame(-32300, $client->getError()->code);
        $this->assertSame('', self::$request);
    }

    #[DataProvider('failures')]
    public function testQueryFailure($status, $body, $code): void
    {
        $this->reply($body, $status);
        $client = new Client('http://blog.example:8080/xmlrpc.php');
        $this->assertFalse($client->query('wp.getUsersBlogs', 'user', 'pass'));
        $this->assertTrue($client->isError());
        $this->assertSame($code, $client->getErrorCode());
        $this->assertNotEmpty($client->getErrorMessage());
    }

    public static function failures(): array
    {
        return [
            'HTTP' => ['503 Unavailable', 'Unavailable', -32300],
            'invalid XML' => ['200 OK', '<methodResponse>', -32700],
            'XML-RPC fault' => ['200 OK', (new Error(403, 'Invalid credentials'))->getXml(), 403],
        ];
    }
}
