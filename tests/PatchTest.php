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

namespace PSX\Json\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PSX\Json\Exception\JsonException;
use PSX\Json\Exception\PatchException;
use PSX\Json\Patch;
use PSX\Record\Record;

/**
 * PatchTest
 *
 * @author  Christoph Kappestein <christoph.kappestein@gmail.com>
 * @license http://www.apache.org/licenses/LICENSE-2.0
 * @link    https://phpsx.org
 */
class PatchTest extends TestCase
{
    /**
     * @param array<object> $patch
     */
    #[DataProvider('patchProvider')]
    public function testPatch(mixed $doc, array $patch, mixed $expected, ?string $error, string $comment): void
    {
        $data = (new Patch($patch))->patch($doc);

        if ($expected !== null) {
            $this->assertEquals($expected, $data, $comment);
        } else {
            $this->assertInstanceOf(\stdClass::class, $data, $comment);
        }
    }

    /**
     * @return array<mixed>
     */
    public static function patchProvider(): array
    {
        return self::getTestCases(false);
    }

    /**
     * @param array<object> $patch
     */
    #[DataProvider('patchErrorProvider')]
    public function testPatchError(mixed $doc, array $patch, mixed $expected, ?string $error, string $comment): void
    {
        $this->expectException(JsonException::class);

        (new Patch($patch))->patch($doc);
    }

    /**
     * @return array<mixed>
     */
    public static function patchErrorProvider(): array
    {
        return self::getTestCases(true);
    }

    /**
     * @return array<mixed>
     */
    private static function getTestCases(bool $includeError): array
    {
        $json = file_get_contents(__DIR__ . '/patch_tests.json');
        self::assertIsString($json);

        $tests  = json_decode($json);
        self::assertIsArray($tests);

        $result = [];

        foreach ($tests as $testCase) {
            self::assertInstanceOf(\stdClass::class, $testCase);

            $error    = $testCase->error ?? null;
            $expected = $testCase->expected ?? null;
            $disabled = $testCase->disabled ?? null;

            if ($disabled) {
                continue;
            }

            if (($includeError && $error !== null) || (!$includeError && $expected !== null)) {
                $result[] = [
                    $testCase->doc,
                    $testCase->patch,
                    $expected,
                    $error,
                    $testCase->comment ?? '',
                ];
            }
        }

        return $result;
    }

    #[DataProvider('replaceMissingProvider')]
    public function testReplaceMissing(mixed $doc, string $path): void
    {
        $this->expectException(PatchException::class);

        (new Patch([(object) ['op' => 'replace', 'path' => $path, 'value' => 'foo']]))->patch($doc);
    }

    /**
     * @return array<mixed>
     */
    public static function replaceMissingProvider(): array
    {
        return [
            'array' => [['a'], '/1'],
            'array append key' => [['a'], '/-'],
            'object' => [(object) ['a' => 1], '/b'],
            'nested object' => [(object) ['a' => (object) []], '/a/b'],
            'record' => [Record::fromArray(['a' => 1]), '/b'],
            'scalar parent' => [(object) ['a' => 'bar'], '/a/b'],
        ];
    }

    public function testReplaceNullValue(): void
    {
        $patch = new Patch([(object) ['op' => 'replace', 'path' => '/a', 'value' => 'foo']]);

        $this->assertEquals(['a' => 'foo'], (array) $patch->patch((object) ['a' => null]));
        $record = $patch->patch(Record::fromArray(['a' => null]));
        $this->assertInstanceOf(Record::class, $record);
        $this->assertEquals('foo', $record->get('a'));
    }
}
