<?php

namespace IXR\Client;

use IXR\tests\Client\ClientSSLTest;

// Loaded in isolated processes only. Keep these tests runnable without ext-curl.
if (!extension_loaded('curl')) {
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
    return ClientSSLTest::$response;
}

function curl_close($handle)
{
}
