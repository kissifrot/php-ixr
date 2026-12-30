<?php

namespace IXR\tests\Client;

use IXR\Client\ClientSSL;
use IXR\Exception\ClientException;
use IXR\Message\Error;
use IXR\Message\Message;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
class ClientSSLTest extends TestCase
{
    public function testDefaultTimeoutIsDistinctFromExplicitZero(): void
    {
        $client = new ClientSSL('https://wiki.example/rpc');
        $this->assertFalse($client->getTimeOut());
        $client->setTimeOut(0);
        $this->assertSame(0, $client->getTimeOut());
    }

    public static $request;
    public static $response;

    public function testHttpsPostWithClientCertificateAndSeparateTimeouts(): void
    {
        require __DIR__ . '/Curl.php';
        self::$response = "HTTP/2 200\r\nContent-Type: text/xml\r\n\r\n"
            . '<methodResponse><params><param><value><int>42</int></value></param></params></methodResponse>';

        $client = new ClientSSL('https://wiki.example:8443/rpc?site=1');
        $client->setTimeOut(3);
        $client->setTimeoutIo(15);
        // Only the paths are passed to the simulated transport.
        $client->setCertificate(__FILE__, __DIR__ . '/Curl.php', 'secret');
        $client->setCACertificate(__DIR__ . '/Socket.php');

        $this->assertTrue($client->query('page.id', 'été & hiver'));
        $this->assertSame(42, $client->getResponse());
        $this->assertSame('https://wiki.example/rpc?site=1', self::$request->url);
        $options = self::$request->options;
        $this->assertSame(8443, $options[CURLOPT_PORT]);
        $this->assertSame(3, $client->getTimeOut());
        $this->assertSame(3, $options[CURLOPT_CONNECTTIMEOUT]);
        $this->assertSame(15, $options[CURLOPT_TIMEOUT]);
        $this->assertSame(__FILE__, $options[CURLOPT_SSLCERT]);
        $this->assertSame(__DIR__ . '/Curl.php', $options[CURLOPT_SSLKEY]);
        $this->assertSame('secret', $options[CURLOPT_SSLCERTPASSWD]);
        $this->assertSame(__DIR__ . '/Socket.php', $options[CURLOPT_CAINFO]);
        $this->assertArrayNotHasKey(CURLOPT_SSL_VERIFYHOST, $options);
        $this->assertTrue((bool) $options[CURLOPT_POST]);
        $xml = $options[CURLOPT_POSTFIELDS];
        $this->assertContains('Content-Type: text/xml', $options[CURLOPT_HTTPHEADER]);
        $this->assertContains('Content-length: ' . strlen($xml), $options[CURLOPT_HTTPHEADER]);
        $message = new Message($xml);
        $this->assertTrue($message->parse());
        $this->assertSame('page.id', $message->methodName);
        $this->assertSame(['été & hiver'], $message->params);
    }

    public function testHttpsUrlWithoutExplicitPortUsesDefaultHttpsPort(): void
    {
        require __DIR__ . '/Curl.php';
        self::$response = "HTTP/1.1 200 OK\r\n\r\n"
            . '<methodResponse><params><param><value>ok</value></param></params></methodResponse>';
        $client = new ClientSSL('https://wiki.example/rpc');

        $this->assertTrue($client->query('ping'));
        $this->assertSame('https://wiki.example/rpc', self::$request->url);
        $this->assertArrayNotHasKey(CURLOPT_PORT, self::$request->options);
        $this->assertArrayNotHasKey(CURLOPT_CONNECTTIMEOUT, self::$request->options);
    }

    #[DataProvider('missingFiles')]
    public function testMissingCertificateFiles($method, $args): void
    {
        $client = new ClientSSL('wiki.example', '/rpc');
        $this->expectException(ClientException::class);
        $this->expectExceptionMessage('missing.pem');
        $client->$method(...$args);
    }

    public static function missingFiles(): array
    {
        $missing = __DIR__ . '/missing.pem';
        return [
            'certificate' => ['setCertificate', [$missing, __FILE__]],
            'private key' => ['setCertificate', [__FILE__, $missing]],
            'certificate authority' => ['setCACertificate', [$missing]],
        ];
    }

    #[DataProvider('failures')]
    public function testHttpsFailure($response, $code): void
    {
        require __DIR__ . '/Curl.php';
        self::$response = $response;
        $client = new ClientSSL('wiki.example', '/rpc');
        $this->assertFalse($client->query('page.id', 'start'));
        $this->assertSame($code, $client->getErrorCode());
    }

    public static function failures(): array
    {
        return [
            'connection failed' => [false, -32300],
            'HTTP error' => ["HTTP/1.1 503 Unavailable\r\n\r\n", -32300],
            'malformed XML' => ["HTTP/1.1 200 OK\r\n\r\n<methodResponse>", -32700],
            'fault' => ["HTTP/1.1 200 OK\r\n\r\n" . (new Error(403, 'Denied'))->getXml(), 403],
        ];
    }
}
