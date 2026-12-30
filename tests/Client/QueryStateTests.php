<?php

namespace IXR\tests\Client;

use IXR\Client\Client;
use IXR\Message\Error;
use PHPUnit\Framework\Attributes\DataProvider;

trait QueryStateTests
{
    abstract protected function createClient(): Client;

    private static function success(string $value): string
    {
        return "HTTP/1.1 200 OK\r\n\r\n"
            . "<methodResponse><params><param><value>$value</value></param></params></methodResponse>";
    }

    public function testStatusIsIndependentOfReasonPhraseAndHeaders(): void
    {
        $client = $this->createClient();
        foreach ([
            "HTTP/1.1 200 Success\r\n",
            "HTTP/1.1 200\r\n",
            "HTTP/1.1 200 OK\r\nLink: <https://example.org/>; rel=alternate\r\n",
            "HTTP/1.1 100 Continue\r\n\r\nHTTP/1.1 200 OK\r\n",
            "HTTP/1.1 103 Early Hints\r\nLink: </style.css>\r\n\r\nHTTP/1.1 200 OK\r\n",
        ] as $headers) {
            self::$response = str_replace("HTTP/1.1 200 OK\r\n", $headers, self::success('pong'));
            $this->assertTrue($client->query('ping'), $headers);
            $this->assertSame('pong', $client->getResponse());
        }
    }

    public function testResponseReflectsOnlyTheLatestSuccess(): void
    {
        $client = $this->createClient();
        $this->assertNull($client->getResponse());

        self::$response = self::success('<int>0</int>');
        $this->assertTrue($client->query('read'));
        $this->assertSame(0, $client->getResponse());

        self::$response = self::success('<string></string>');
        $this->assertTrue($client->query('read'));
        $this->assertSame('', $client->getResponse());
    }

    #[DataProvider('failedResponses')]
    public function testFailureDoesNotExposePreviousOrPartialResponse(string|false $reply, int $code): void
    {
        $client = $this->createClient();
        self::$response = self::success('previous');
        $this->assertTrue($client->query('read'));
        $this->assertSame('previous', $client->getResponse());

        self::$response = $reply;
        $this->assertFalse($client->query('read'));
        $this->assertSame($code, $client->getErrorCode());
        $this->assertNull($client->getResponse());

        self::$response = self::success('<boolean>0</boolean>');
        $this->assertTrue($client->query('read'));
        $this->assertFalse($client->getResponse());
        $this->assertFalse($client->isError());
        $this->assertNull($client->getError());
        $this->assertNull($client->getErrorCode());
        $this->assertNull($client->getErrorMessage());
    }

    public static function failedResponses(): array
    {
        $http = "HTTP/1.1 200 OK\r\n\r\n";
        $fault = $http . '<methodResponse><fault><value><struct>'
            . '<member><name>faultCode</name><value><int>1</int></value></member>'
            . '</struct></value></fault></methodResponse>';

        return [
            'echoed request' => [$http . '<methodCall><methodName>read</methodName>'
                . '<params><param><value>input</value></param></params></methodCall>', -32700],
            'missing result' => [$http . '<methodResponse><params/></methodResponse>', -32700],
            'multiple results' => [$http . '<methodResponse><params><param><value>one</value></param>'
                . '<param><value>two</value></param></params></methodResponse>', -32700],
            'incomplete fault' => [$fault, -32700],
            'invalid date' => [self::success('<dateTime.iso8601>not-a-date</dateTime.iso8601>'), -32700],
            'connection failure' => [false, -32300],
            'misleading reason' => [str_replace('200 OK', '503 Expected 200 OK', self::success('ignored')), -32300],
            'misleading header' => [str_replace('200 OK', "503 Error\r\nX-Status: 200 OK", self::success('ignored')), -32300],
            'misleading body' => [str_replace('200 OK', '503 Error', self::success('HTTP/2 200')), -32300],
            'interim then failure' => ["HTTP/1.1 100 Continue\r\n\r\nHTTP/1.1 503 Error\r\n\r\n", -32300],
            'HTTP error' => ["HTTP/1.1 503 Unavailable\r\n\r\n", -32300],
            // The parser has already read a complete parameter when it detects the missing end tag.
            'truncated XML' => [str_replace('</methodResponse>', '', self::success('partial')), -32700],
        ];
    }

    public function testEmptyUntypedResultIsAString(): void
    {
        $client = $this->createClient();
        self::$response = self::success('');
        $this->assertTrue($client->query('read'));
        $this->assertSame('', $client->getResponse());
    }

    public function testZeroCodeAndEmptyFaultStringRemainAvailable(): void
    {
        $client = $this->createClient();
        self::$response = "HTTP/1.1 200 OK\r\n\r\n" . (new Error(0, ''))->getXml();
        $this->assertFalse($client->query('read'));
        $this->assertSame(0, $client->getErrorCode());
        $this->assertSame('', $client->getErrorMessage());
        $this->assertSame(['faultCode' => 0, 'faultString' => ''], $client->getResponse());
    }

    public function testFaultReplacesPreviousErrorAndIsClearedOnSuccess(): void
    {
        $client = $this->createClient();
        self::$response = false;
        $this->assertFalse($client->query('read'));
        $this->assertSame(-32300, $client->getErrorCode());

        self::$response = "HTTP/1.1 200 OK\r\n\r\n" . (new Error(403, 'Denied'))->getXml();
        $this->assertFalse($client->query('read'));
        $this->assertSame(403, $client->getErrorCode());
        $this->assertSame('Denied', $client->getErrorMessage());
        $this->assertSame(['faultCode' => 403, 'faultString' => 'Denied'], $client->getResponse());

        self::$response = self::success('allowed');
        $this->assertTrue($client->query('read'));
        $this->assertSame('allowed', $client->getResponse());
        $this->assertFalse($client->isError());
        $this->assertNull($client->getError());
    }
}
