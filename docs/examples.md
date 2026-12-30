# Exploring a dictionary service

[Getting started](README.md) · [Manual](manual.md) · [Class reference](reference.md)

The original Python tutorial searched a dictionary, selected a match and
read a field from its entry. This example follows the same steps on a local
service. It also shows how to publish methods with zero, one and several
parameters from a subclass of `IntrospectionServer`.

## Start the service

Follow the [installation steps](README.md#install). Save this separate
endpoint as `public/catalog.php` and start `php -S 127.0.0.1:8080 -t public`
if it is not already running.

```php
<?php
use IXR\Message\Error;
use IXR\Server\IntrospectionServer;

require dirname(__DIR__) . '/vendor/autoload.php';

class Catalog extends IntrospectionServer
{
    private $terms = [
        'RPC' => 'Remote procedure call',
        'XML' => 'Extensible Markup Language',
    ];

    public function __construct()
    {
        parent::__construct();
        $this->addCallback('catalog.size', 'this:size', ['int'], 'Count all terms.');
        $this->addCallback('catalog.search', 'this:search', ['array', 'string', 'int'],
            'Find terms by definition, up to the requested limit.');
        $this->addCallback('catalog.entry', 'this:entry', ['struct', 'string'],
            'Read a term and its definition.');
    }

    public function size(array $args)
    {
        return count($this->terms);
    }

    public function search(array $args)
    {
        list($text, $limit) = $args;
        if ($limit < 1) {
            return new Error(-32602, 'Expected a positive limit');
        }

        $matches = array_filter($this->terms, function ($value) use ($text) {
            return stripos($value, $text) !== false;
        });
        return array_slice(array_keys($matches), 0, $limit);
    }

    public function entry($term)
    {
        if (!isset($this->terms[$term])) {
            return new Error(1001, 'Unknown term');
        }

        return ['term' => $term, 'definition' => $this->terms[$term]];
    }
}

(new Catalog())->serve();
```

The parent constructor registers the system methods. `IntrospectionServer` passes `[]` to
`size`, a two-element list to `search` and a single string to `entry`.

## Inspect the service from Python

Run these lines in a Python 3 shell or save them as a script. Set
`verbose=True` to inspect HTTP headers and XML with local test data.

```python
from xmlrpc.client import Fault, ServerProxy

with ServerProxy("http://127.0.0.1:8080/catalog.php", verbose=False) as server:
    print(server.system.listMethods())
    print(server.system.methodHelp("catalog.search"))
    print(server.system.methodSignature("catalog.search"))
    print(server.catalog.size())
    for term in server.catalog.search("remote", 5):
        print(server.catalog.entry(term)["definition"])
    try:
        server.catalog.entry("XYZ")
    except Fault as fault:
        print(fault.faultCode, fault.faultString)
```

The signature contains sample values for a list, a string and an integer.
The final three lines of output are `2`, `Remote procedure call` and
`1001 Unknown term`.

## Follow a result from PHP

Save this as `search.php` next to `composer.json` and run `php search.php`.

```php
<?php
require __DIR__ . '/vendor/autoload.php';

$client = new IXR\Client\Client('http://127.0.0.1:8080/catalog.php');
if (!$client->query('catalog.search', 'markup', 5)) {
    throw new RuntimeException($client->getErrorMessage());
}

$terms = $client->getResponse();
foreach ($terms as $term) {
    if (!$client->query('catalog.entry', $term)) {
        throw new RuntimeException($client->getErrorMessage());
    }
    echo $client->getResponse()['definition'], PHP_EOL;
}
```

Save the list before the next query replaces the response. This search prints
`Extensible Markup Language`.

## Historical services

The [archived service directory](https://web.archive.org/web/20160315075358/http://scripts.incutio.com/xmlrpc/services.php)
described two remote APIs. These names belong to those demonstrations.
The local example implements only the three `catalog.*` methods above.

| Historical method | Input and result |
| --- | --- |
| `jargon.about`, `foldoc.about` | No arguments. Returns information about the service. |
| `jargon.search` | Search text → matching short names |
| `jargon.getEntryByShortname`, `jargon.getEntryByTitle` | Short name or title, respectively → entry struct |
| `foldoc.searchEntries` | Search text → up to 1,000 entry names |
| `foldoc.getEntry` | Entry name → entry struct |
| `foldoc.listCategories` | No arguments. Returns a mapping of categories to counts. |
| `foldoc.listEntriesInCategory` | Category → entry titles |
