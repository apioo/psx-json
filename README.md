
# JSON

A small PHP library to work with JSON data. It provides:

- [JSON Pointer](#json-pointer) ([RFC 6901](https://tools.ietf.org/html/rfc6901)) to read a value from a document
- [JSON Patch](#json-patch) ([RFC 6902](https://tools.ietf.org/html/rfc6902)) to modify a document
- A [Document](#document) class which combines both
- A [Comparator](#comparator) to check whether two JSON values are equal
- A [Parser](#parser) to encode and decode JSON with exceptions on errors
- A [JSON-RPC 2.0 server](#json-rpc-server) which can also stream its responses

## Document

A document wraps a JSON object, so that you can read, modify, compare and encode it.

```php
use PSX\Json\Document;

$document = Document::from(\json_decode('{"author": {"name": "foo"}}'));

// get a value through a JSON pointer
$document->pointer('/author/name'); // "foo"

// apply patch operations on the document
$document->patch([
    (object) ['op' => 'add', 'path' => '/author/uri', 'value' => 'https://phpsx.org'],
]);

// check whether this document is equal to another value
$document->equals(['author' => ['name' => 'foo', 'uri' => 'https://phpsx.org']]); // true

// convert the document back to a JSON string
echo $document->toString();
```

A document is also a [record](https://github.com/apioo/psx-record), so you can
access its top level properties with methods like `get`, `put` or `containsKey`.

## JSON Pointer

A pointer addresses a single value inside a document. It works with arrays,
`stdClass` objects and records.

```php
use PSX\Json\Pointer;

$data = \json_decode('{"tags": ["a", "b"], "a/b": 1}');

(new Pointer('/tags/1'))->evaluate($data); // "b"
(new Pointer('/a~1b'))->evaluate($data);   // 1
(new Pointer(''))->evaluate($data);        // the complete document
```

Inside a key you need to write `~1` for `/` and `~0` for `~`. A
`PSX\Json\Exception\PointerException` is thrown if the pointer is invalid or a
key does not exist.

## JSON Patch

A patch is a list of operations which are applied one after another. Every
operation must be an object, so if you read a patch from a string decode it as
object and not as associative array.

```php
use PSX\Json\Patch;

$data = \json_decode('{"name": "foo", "tags": ["a"]}');

$operations = \json_decode('[
    {"op": "test", "path": "/name", "value": "foo"},
    {"op": "add", "path": "/tags/-", "value": "b"},
    {"op": "replace", "path": "/name", "value": "bar"},
    {"op": "copy", "from": "/name", "path": "/title"},
    {"op": "move", "from": "/title", "path": "/label"},
    {"op": "remove", "path": "/tags/0"}
]');

$result = (new Patch($operations))->patch($data);

echo \json_encode($result); // {"name":"bar","tags":["b"],"label":"bar"}
```

| Operation | Fields           | Description                                                 |
|-----------|------------------|-------------------------------------------------------------|
| `add`     | `path`, `value`  | Adds a value, use `-` to append to an array                 |
| `remove`  | `path`           | Removes a value                                             |
| `replace` | `path`, `value`  | Replaces a value, fails if it does not exist            |
| `move`    | `from`, `path`   | Moves a value to another location                           |
| `copy`    | `from`, `path`   | Copies a value to another location                          |
| `test`    | `path`, `value`  | Fails the patch if the value at the path is not equal       |

A failed operation throws a `PSX\Json\Exception\PatchException` or
`PointerException`, both extend `PSX\Json\Exception\JsonException`.

Note that objects are modified in place, so the data which you pass to `patch`
changes too, even if a later operation fails.

## Comparator

Compares two values according to the rules of the
[JSON Patch test operation](https://tools.ietf.org/html/rfc6902#section-4.6).
The order of object keys does not matter, the order of array elements does.
Scalar values are compared strictly, so `1` is not equal to `"1"`.

```php
use PSX\Json\Comparator;

Comparator::compare((object) ['a' => 1, 'b' => 2], (object) ['b' => 2, 'a' => 1]); // true
Comparator::compare([1, 2], [2, 1]); // false
```

## Parser

A wrapper around `json_encode` and `json_decode` which throws a `\JsonException`
on errors.

```php
use PSX\Json\Parser;

$json = Parser::encode(['foo' => 'bar']); // pretty printed by default

Parser::decode($json);         // stdClass
Parser::decodeAsObject($json); // stdClass, throws if the JSON is not an object
Parser::decodeAsArray($json);  // array, throws if the JSON is not an object or array
```

## JSON-RPC Server

The server accepts the decoded request and calls your function with the method
name, the params and an optional context. The return value is the result of the
call. The following example uses plain PHP, but you can integrate the server
into any framework.

```php
use PSX\Json\Rpc\Builder;
use PSX\Json\Rpc\Context;
use PSX\Json\Rpc\Exception\InvalidParamsException;
use PSX\Json\Rpc\Exception\MethodNotFoundException;
use PSX\Json\Rpc\Exception\ParseErrorException;
use PSX\Json\Rpc\Server;

$server = new Server(function (string $method, array|stdClass|null $params, ?Context $context) {
    if ($method !== 'sum') {
        throw new MethodNotFoundException('Method not found');
    }

    if (!is_array($params)) {
        throw new InvalidParamsException('Params must be an array');
    }

    return array_sum($params);
});

header('Content-Type: application/json');

try {
    // do not decode as associative array, an array is treated as batch request
    $request = \json_decode(file_get_contents('php://input'), false, 512, JSON_THROW_ON_ERROR);

    $response = $server->invoke($request);
} catch (\JsonException $e) {
    $response = (new Builder())->createError(new ParseErrorException('Parse error'));
}

echo \json_encode($response);
```

A request like `{"jsonrpc": "2.0", "method": "sum", "params": [1, 2], "id": 1}`
returns `{"jsonrpc": "2.0", "result": 3, "id": 1}`. If you send an array of
requests you get back an array of responses. Note that the server also returns a
response for notifications (requests without an `id`).

### Context

You can pass additional data, like the authenticated user, to your function.

```php
$context = new Context();
$context->put('user', $user);

$response = $server->invoke($request, $context);
```

### Errors

Every exception thrown by your function is turned into an error response, which
contains the code and message of the exception. Since the client can see the
message, make sure that your exceptions do not contain sensitive data. If you
pass `true` as second argument to the server the stack trace is added to the
error, which you should only do during development.

The following exceptions of the namespace `PSX\Json\Rpc\Exception` have the
error codes of the specification:

| Exception                 | Code   |
|---------------------------|--------|
| `ParseErrorException`     | -32700 |
| `InvalidRequestException` | -32600 |
| `MethodNotFoundException` | -32601 |
| `InvalidParamsException`  | -32602 |
| `InternalErrorException`  | -32603 |

### Streaming

With `invokeAsync` you get a generator which yields every response as soon as it
is available. The requests of a batch are executed one after another (not in
parallel), each one only when you ask for the next response.

```php
$isBatch = is_array($request) && count($request) > 0;

echo $isBatch ? '[' : '';
foreach ($server->invokeAsync($request) as $index => $response) {
    echo ($index > 0 ? ',' : '') . \json_encode($response);
    flush();
}
echo $isBatch ? ']' : '';
```

### Builder

The builder creates JSON-RPC messages, for example if you want to write a client.

```php
use PSX\Json\Rpc\Builder;

$builder = new Builder();

$builder->createCall('sum', [1, 2], 1);
$builder->createResponse(3, 1);
$builder->createError(new \RuntimeException('Something went wrong', -32000), 1);
```
