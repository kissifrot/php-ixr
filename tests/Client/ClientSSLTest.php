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
    use QueryStateTests;

    protected function createClient(): ClientSSL
    {
        require_once __DIR__ . '/Curl.php';
        return new ClientSSL('https://wiki.example/rpc');
    }

    public function testDefaultTimeoutIsDistinctFromExplicitZero(): void
    {
        $client = new ClientSSL('https://wiki.example/rpc');
        $this->assertFalse($client->getTimeOut());
        $client->setTimeOut(0);
        $this->assertSame(0, $client->getTimeOut());
    }

    public static $request;
    public static $response;
    public static $failInit = false;

    #[DataProvider('tlsConfigurations')]
    public function testServerVerificationIsIndependentOfClientAuthentication(bool $clientCert, bool $customCa): void
    {
        require __DIR__ . '/Curl.php';
        self::$response = "HTTP/1.1 200 OK\r\n\r\n"
            . '<methodResponse><params><param><value>ok</value></param></params></methodResponse>';
        $client = new ClientSSL('https://wiki.example/rpc');

        // Only the paths are passed to the simulated transport.
        if ($clientCert) {
            $client->setCertificate(__FILE__, __DIR__ . '/Curl.php', 'secret');
        }
        if ($customCa) {
            $client->setCACertificate(__DIR__ . '/Socket.php');
        }

        $this->assertTrue($client->query('ping'));
        $options = self::$request->options;
        $this->assertSame(2, $options[CURLOPT_SSL_VERIFYHOST]);
        $this->assertTrue($options[CURLOPT_SSL_VERIFYPEER]);

        if ($customCa) {
            $this->assertSame(__DIR__ . '/Socket.php', $options[CURLOPT_CAINFO]);
        } else {
            $this->assertArrayNotHasKey(CURLOPT_CAINFO, $options);
        }

        if ($clientCert) {
            $this->assertSame(__FILE__, $options[CURLOPT_SSLCERT]);
            $this->assertSame(__DIR__ . '/Curl.php', $options[CURLOPT_SSLKEY]);
            $this->assertSame('secret', $options[CURLOPT_SSLCERTPASSWD]);
        } else {
            $this->assertArrayNotHasKey(CURLOPT_SSLCERT, $options);
            $this->assertArrayNotHasKey(CURLOPT_SSLKEY, $options);
            $this->assertArrayNotHasKey(CURLOPT_SSLCERTPASSWD, $options);
        }
    }

    public static function tlsConfigurations(): array
    {
        return [
            'default trust store' => [false, false],
            'custom CA only' => [false, true],
            'client certificate only' => [true, false],
            'client certificate and custom CA' => [true, true],
        ];
    }

    public function testHttpsUsesFinalStatusRegardlessOfHttpVersion(): void
    {
        $client = $this->createClient();
        self::$response = str_replace('HTTP/1.1 200 OK', 'HTTP/3 200', self::success('pong'));
        $this->assertTrue($client->query('ping'));
        $this->assertSame('pong', $client->getResponse());

        self::$response = "HTTP/1.1 200 Connection established\r\n\r\n"
            . "HTTP/1.1 503 Error\r\n\r\n";
        $this->assertFalse($client->query('ping'));
        $this->assertSame(-32300, $client->getErrorCode());
    }

    public function testHttpsPreservesSupportForUtf8ByteOrderMark(): void
    {
        $client = $this->createClient();
        self::$response = str_replace('<methodResponse>', "\xEF\xBB\xBF<methodResponse>", self::success('pong'));
        $this->assertTrue($client->query('ping'));
        $this->assertSame('pong', $client->getResponse());
    }

    public function testCurlInitializationFailureIsATransportError(): void
    {
        $client = $this->createClient();
        self::$failInit = true;
        $this->assertFalse($client->query('ping'));
        $this->assertSame(-32300, $client->getErrorCode());
        $this->assertNull($client->getResponse());
    }

    public function testExplicitHttpsPortsTakePrecedence(): void
    {
        require_once __DIR__ . '/Curl.php';
        self::$response = self::success('pong');
        $client = new ClientSSL('https://wiki.example/rpc', false, 8443);
        $this->assertTrue($client->query('ping'));
        $this->assertSame(8443, self::$request->options[CURLOPT_PORT]);

        $client = new ClientSSL('https://wiki.example:80/rpc', false, 8443);
        $this->assertTrue($client->query('ping'));
        $this->assertSame(80, self::$request->options[CURLOPT_PORT]);
    }

    public function testRetryKeepsTlsConfigurationAndTimeouts(): void
    {
        $client = $this->createClient();
        $client->setCertificate(__FILE__, __DIR__ . '/Curl.php', 'secret');
        $client->setCACertificate(__DIR__ . '/Socket.php');
        $client->setTimeOut(3);
        $client->setTimeoutIo(15);

        self::$response = false;
        $this->assertFalse($client->query('ping'));
        $options = self::$request->options;

        self::$response = self::success('pong');
        $this->assertTrue($client->query('ping'));
        $this->assertSame($options, self::$request->options);
    }

    public function testHttpsPostWithSeparateTimeouts(): void
    {
        require __DIR__ . '/Curl.php';
        self::$response = "HTTP/2 200\r\nContent-Type: text/xml\r\n\r\n"
            . '<methodResponse><params><param><value><int>42</int></value></param></params></methodResponse>';

        $client = new ClientSSL('https://wiki.example:8443/rpc?site=1');
        $client->setTimeOut(3);
        $client->setTimeoutIo(15);

        $this->assertTrue($client->query('page.id', 'été & hiver'));
        $this->assertSame(42, $client->getResponse());
        $this->assertSame('https://wiki.example/rpc?site=1', self::$request->url);
        $options = self::$request->options;
        $this->assertSame(8443, $options[CURLOPT_PORT]);
        $this->assertSame(3, $client->getTimeOut());
        $this->assertSame(3, $options[CURLOPT_CONNECTTIMEOUT]);
        $this->assertSame(15, $options[CURLOPT_TIMEOUT]);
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
