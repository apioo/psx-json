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
use PSX\Json\Rpc\Builder;
use PSX\Json\Rpc\Exception\MethodNotFoundException;
use Throwable;

/**
 * BuilderTest
 *
 * @author  Christoph Kappestein <christoph.kappestein@gmail.com>
 * @license http://www.apache.org/licenses/LICENSE-2.0
 * @link    https://phpsx.org
 */
class BuilderTest extends TestCase
{
    #[DataProvider('callProvider')]
    public function testCreateCall(string $method, mixed $arguments, ?int $id, string $expect): void
    {
        $return = (new Builder())->createCall($method, $arguments, $id);

        $this->assertJsonStringEqualsJsonString($expect, \json_encode($return, JSON_THROW_ON_ERROR));
    }

    /**
     * @return array<mixed>
     */
    public static function callProvider(): array
    {
        return [
            ['foo', [1, 2], null, '{"jsonrpc":"2.0","method":"foo","params":[1,2],"id":null}'],
            ['foo', [1, 2], 1, '{"jsonrpc":"2.0","method":"foo","params":[1,2],"id":1}'],
        ];
    }

    #[DataProvider('responseProvider')]
    public function testCreateResponse(mixed $result, ?int $id, string $expect): void
    {
        $return = (new Builder())->createResponse($result, $id);

        $this->assertJsonStringEqualsJsonString($expect, \json_encode($return, JSON_THROW_ON_ERROR));
    }

    /**
     * @return array<mixed>
     */
    public static function responseProvider(): array
    {
        return [
            ['foo', null, '{"jsonrpc":"2.0","result":"foo","id":null}'],
            ['foo', 1, '{"jsonrpc":"2.0","result":"foo","id":1}'],
        ];
    }

    #[DataProvider('errorProvider')]
    public function testCreateError(Throwable $exception, ?int $id, string $expect): void
    {
        $return = (new Builder())->createError($exception, $id);

        $this->assertJsonStringEqualsJsonString($expect, \json_encode($return, JSON_THROW_ON_ERROR));
    }

    /**
     * @return array<mixed>
     */
    public static function errorProvider(): array
    {
        return [
            [new MethodNotFoundException('Method not found'), null, '{"jsonrpc":"2.0","error":{"code":-32601,"message":"Method not found"},"id":null}'],
            [new MethodNotFoundException('Method not found'), 1, '{"jsonrpc":"2.0","error":{"code":-32601,"message":"Method not found"},"id":1}'],
        ];
    }
}
