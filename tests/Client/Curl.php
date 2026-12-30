<?php

namespace IXR\Client;

use IXR\tests\Client\ClientSSLTest;

// Loaded in isolated processes only. Keep these tests runnable without ext-curl.
if (!extension_loaded('curl')) {
    define('CURLINFO_HTTP_CODE', 'HTTP_CODE');
    define('CURLINFO_HEADER_SIZE', 'HEADER_SIZE');
    foreach ([
        'RETURNTRANSFER', 'CONNECTTIMEOUT', 'TIMEOUT', 'HEADER', 'POST', 'POSTFIELDS',
        'PORT', 'HTTPHEADER', 'SSLCERT', 'SSLKEY', 'SSLCERTPASSWD', 'CAINFO',
        'SSL_VERIFYHOST', 'SSL_VERIFYPEER',
    ] as $option) {
        define('CURLOPT_' . $option, $option);
    }
}

function curl_init($url)
{
    if (ClientSSLTest::$failInit) {
        return false;
    }
    ClientSSLTest::$request = (object) ['url' => $url, 'options' => []];
    return ClientSSLTest::$request;
}

function curl_setopt($handle, $option, $value)
{
    $handle->options[$option] = $value;
    return true;
}

function curl_exec($handle)
{
    $response = ClientSSLTest::$response;
    $handle->status = 0;
    $handle->headerSize = 0;
    if ($response === false) {
        return false;
    }

    // Model cURL's final status and cumulative header size for the fixture.
    while (preg_match('~^HTTP/\S+ ([0-9]{3})[^\r\n]*\r\n(?:[^\r\n]+\r\n)*\r\n~', $response, $match)) {
        $handle->status = (int) $match[1];
        $handle->headerSize += strlen($match[0]);
        $response = substr($response, strlen($match[0]));
    }

    return empty($handle->options[CURLOPT_HEADER]) ? $response : ClientSSLTest::$response;
}

function curl_getinfo($handle, $option)
{
    if ($option === CURLINFO_HTTP_CODE) {
        return $handle->status;
    }
    ClientSSLTest::assertSame(CURLINFO_HEADER_SIZE, $option);
    return $handle->headerSize;
}

function curl_close($handle)
{
    ClientSSLTest::assertLessThan(80000, PHP_VERSION_ID);
}
