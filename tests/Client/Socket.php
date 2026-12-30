<?php

namespace IXR\Client;

use IXR\tests\Client\ClientTest;

// Client calls these functions unqualified. Keep the two directions of the
// connection separate and load these overrides only in isolated processes.
function fsockopen($host, $port, &$errno, &$errstr, $timeout = null)
{
    ClientTest::assertSame('blog.example', $host);
    ClientTest::assertSame(8080, $port);
    if (ClientTest::$response === false) {
        return false;
    }
    $response = fopen('php://memory', 'r+');
    fwrite($response, ClientTest::$response);
    rewind($response);

    return $response;
}

function fputs($stream, $data)
{
    if (ClientTest::$writeLimit !== null) {
        $data = substr($data, 0, ClientTest::$writeLimit);
    }
    ClientTest::$request .= $data;

    return strlen($data);
}
