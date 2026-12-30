<?php

namespace IXR\tests\Client;

use IXR\Message\Error;

trait QueryStateTests
{
    abstract protected function createClient();

    private static function success($value)
    {
        return "HTTP/1.1 200 OK\r\n\r\n"
            . "<methodResponse><params><param><value>$value</value></param></params></methodResponse>";
    }

    public function testResponseReflectsOnlyTheLatestSuccess()
    {
        $client = $this->createClient();
        $this->assertNull($client->getResponse());
        $this->assertNull($client->getErrorCode());
        $this->assertNull($client->getErrorMessage());

        self::$response = self::success('<int>0</int>');
        $this->assertTrue($client->query('read'));
        $this->assertSame(0, $client->getResponse());

        self::$response = self::success('<string></string>');
        $this->assertTrue($client->query('read'));
        $this->assertSame('', $client->getResponse());
    }

    /** @dataProvider failedResponses */
    public function testFailureDoesNotExposePreviousOrPartialResponse($reply, $code)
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

    public static function failedResponses()
    {
        return [
            'connection failure' => [false, -32300],
            'HTTP error' => ["HTTP/1.1 503 Unavailable\r\n\r\n", -32300],
            // The parser has already read a complete parameter when it detects the missing end tag.
            'truncated XML' => [str_replace('</methodResponse>', '', self::success('partial')), -32700],
        ];
    }

    public function testFaultReplacesPreviousErrorAndIsClearedOnSuccess()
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
