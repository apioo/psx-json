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

namespace PSX\Json;

use PSX\Record\RecordInterface;

/**
 * Comparator
 *
 * @author  Christoph Kappestein <christoph.kappestein@gmail.com>
 * @license http://www.apache.org/licenses/LICENSE-2.0
 * @link    https://phpsx.org
 */
class Comparator
{
    /**
     * Compares whether two values are equals. Uses the comparsion rules
     * described in the JSON patch RFC. Basically that means that the order of
     * elements in objects does not matter
     *
     * @see https://tools.ietf.org/html/rfc6902#section-4.6
     */
    public static function compare(mixed $left, mixed $right): bool
    {
        if (self::isContainer($left) && self::isContainer($right)) {
            $leftFields  = self::normalize($left) ?? [];
            $rightFields = self::normalize($right) ?? [];

            if (count($leftFields) !== count($rightFields)) {
                return false;
            }

            foreach ($leftFields as $key => $value) {
                if (array_key_exists($key, $rightFields)) {
                    if (!self::compare($value, $rightFields[$key])) {
                        return false;
                    }
                } else {
                    return false;
                }
            }

            return true;
        } else {
            return $left === $right;
        }
    }

    protected static function isContainer(mixed $data): bool
    {
        return is_array($data) || $data instanceof \stdClass || $data instanceof RecordInterface;
    }

    /**
     * @return array<mixed>|null
     */
    protected static function normalize(mixed $data): ?array
    {
        if (is_array($data)) {
            return $data;
        } elseif ($data instanceof \stdClass) {
            return (array) $data;
        } elseif ($data instanceof RecordInterface) {
            $fields = [];
            foreach ($data->keySet() as $key) {
                $fields[$key] = $data->get($key);
            }

            return $fields;
        } else {
            return null;
        }
    }
}
