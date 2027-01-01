<?php
/*
 * PSX is an open source PHP framework to develop RESTful APIs.
 * For the current version and information visit <https://phpsx.org>
 *
 * Copyright (c) Christoph Kappestein <christoph.kappestein@gmail.com>
 *
 * Licensed under the Apache License, Version 2.0 (the "License");
 * you may not use this file except in compliance with the License.
 * You may obtain a copy of the License at
 *
 *     http://www.apache.org/licenses/LICENSE-2.0
 *
 * Unless required by applicable law or agreed to in writing, software
 * distributed under the License is distributed on an "AS IS" BASIS,
 * WITHOUT WARRANTIES OR CONDITIONS OF ANY KIND, either express or implied.
 * See the License for the specific language governing permissions and
 * limitations under the License.
 */

namespace PSX\Json\Tests\Rpc;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PSX\Json\Rpc\Exception\InvalidRequestException;
use PSX\Json\Rpc\Exception\MethodNotFoundException;
use PSX\Json\Rpc\Exception\ParseErrorException;
use PSX\Json\Rpc\Server;
use stdClass;

/**
 * ServerTest
 *
 * @author  Christoph Kappestein <christoph.kappestein@gmail.com>
 * @license http://www.apache.org/licenses/LICENSE-2.0
 * @link    https://phpsx.org
 */
class ServerTest extends TestCase
{
    #[DataProvider('invokeProvider')]
    public function testInvoke(string $request, string $expect, callable $callable): void
    {
        $invoker = new Server($callable);
        $actual  = $invoker->invoke(\json_decode($request));

        $this->assertJsonStringEqualsJsonString($expect, \json_encode($actual, JSON_THROW_ON_ERROR));
    }

    #[DataProvider('invokeProvider')]
    public function testInvokeAsync(string $request, string $expect, callable $callable): void
    {
        $invoker = new Server($callable);
        $data    = \json_decode($request);
        $results = iterator_to_array($invoker->invokeAsync($data));
        $actual  = is_array($data) && count($data) > 0 ? $results : $results[0];

        $this->assertJsonStringEqualsJsonString($expect, \json_encode($actual, JSON_THROW_ON_ERROR));
    }

    public function testInvokeAsyncIsLazy(): void
    {
        $calls = [];
        $invoker = new Server(function (string $method) use (&$calls) {
            $calls[] = $method;
            return $method;
        });

        $generator = $invoker->invokeAsync([
            (object) ['jsonrpc' => '2.0', 'method' => 'foo', 'id' => 1],
            (object) ['jsonrpc' => '2.0', 'method' => 'bar', 'id' => 2],
        ]);

        $this->assertSame([], $calls);

        $generator->current();
        $this->assertSame(['foo'], $calls);

        $generator->next();
        $this->assertSame(['foo', 'bar'], $calls);
    }

    /**
     * @return array<mixed>
     */
    public static function invokeProvider(): array
    {
        return [
            'rpc call with positional parameters' => [
                '{"jsonrpc": "2.0", "method": "subtract", "params": [42, 23], "id": 1}',
                '{"jsonrpc": "2.0", "result": 19, "id": 1}',
                function (string $method, array $arguments) {
                    return $arguments[0] - $arguments[1];
                }
            ],
            'rpc call with positional parameters reverse' => [
                '{"jsonrpc": "2.0", "method": "subtract", "params": [23, 42], "id": 2}',
                '{"jsonrpc": "2.0", "result": -19, "id": 2}',
                function (string $method, array $arguments) {
                    return $arguments[0] - $arguments[1];
                }
            ],
            'rpc call with named parameters' => [
                '{"jsonrpc": "2.0", "method": "subtract", "params": {"subtrahend": 23, "minuend": 42}, "id": 3}',
                '{"jsonrpc": "2.0", "result": 19, "id": 3}',
                function (string $method, stdClass $arguments) {
                    return $arguments->minuend - $arguments->subtrahend;
                }
            ],
            'rpc call with named parameters reverse' => [
                '{"jsonrpc": "2.0", "method": "subtract", "params": {"minuend": 42, "subtrahend": 23}, "id": 4}',
                '{"jsonrpc": "2.0", "result": 19, "id": 4}',
                function (string $method, stdClass $arguments) {
                    return $arguments->minuend - $arguments->subtrahend;
                }
            ],
            'a Notification' => [
                '{"jsonrpc": "2.0", "method": "update", "params": [1,2,3,4,5]}',
                '{"jsonrpc":"2.0","result":null,"id":null}',
                function (string $method, array|stdClass|null $arguments) {
                    return null;
                }
            ],
            'rpc call without params' => [
                '{"jsonrpc": "2.0", "method": "foobar"}',
                '{"jsonrpc":"2.0","result":null,"id":null}',
                function (string $method, array|stdClass|null $arguments) {
                    return null;
                }
            ],
            'rpc call of non-existent method' => [
                '{"jsonrpc": "2.0", "method": "foobar", "id": 1}',
                '{"jsonrpc": "2.0", "error": {"code": -32601, "message": "Method not found"}, "id": 1}',
                function (string $method, array|stdClass|null $arguments) {
                    throw new MethodNotFoundException('Method not found');
                }
            ],
            'rpc call with invalid JSON' => [
                '{"jsonrpc": "2.0", "method": "foobar, "params": "bar", "baz]',
                '{"jsonrpc": "2.0", "error": {"code": -32600, "message": "Provided invalid request data, must be either an object or array for batch requests"}, "id": null}',
                function (string $method, array|stdClass|null $arguments) {
                    throw new ParseErrorException('Parse error');
                }
            ],
            'rpc call with invalid Request object' => [
                '{"jsonrpc": "2.0", "method": 1, "params": "bar"}',
                '{"jsonrpc": "2.0", "error": {"code": -32600, "message": "Provided method must be a string"}, "id": null}',
                function (string $method, array|stdClass|null $arguments) {
                    throw new InvalidRequestException('Invalid Request');
                }
            ],
            'rpc call with invalid json' => [
                '[
  {"jsonrpc": "2.0", "method": "sum", "params": [1,2,4], "id": "1"},
  {"jsonrpc": "2.0", "method"
]',
                '{"jsonrpc": "2.0", "error": {"code": -32600, "message": "Provided invalid request data, must be either an object or array for batch requests"}, "id": null}',
                function (string $method, array|stdClass|null $arguments) {
                    throw new ParseErrorException('Parse error');
                }
            ],
            'rpc call with an empty Array' => [
                '[]',
                '{"jsonrpc": "2.0", "error": {"code": -32600, "message": "Provided no values for batch request"}, "id": null}',
                function (string $method, array|stdClass|null $arguments) {
                    throw new InvalidRequestException('Invalid Request');
                }
            ],
            'rpc call with an invalid Batch (but not empty)' => [
                '[1]',
                '[
  {"jsonrpc": "2.0", "error": {"code": -32600, "message": "Provided an invalid payload, must be an object"}, "id": null}
]',
                function (string $method, array|stdClass|null $arguments) {
                    throw new InvalidRequestException('Invalid Request');
                }
            ],
            'rpc call with invalid Batch' => [
                '[1,2,3]',
                '[
  {"jsonrpc": "2.0", "error": {"code": -32600, "message": "Provided an invalid payload, must be an object"}, "id": null},
  {"jsonrpc": "2.0", "error": {"code": -32600, "message": "Provided an invalid payload, must be an object"}, "id": null},
  {"jsonrpc": "2.0", "error": {"code": -32600, "message": "Provided an invalid payload, must be an object"}, "id": null}
]',
                function (string $method, array|stdClass|null $arguments) {
                    throw new InvalidRequestException('Invalid Request');
                }
            ],
        ];
    }
}
