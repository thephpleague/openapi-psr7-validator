<?php

declare(strict_types=1);

namespace League\OpenAPIValidation\Tests\Schema\TypeFormats;

use League\OpenAPIValidation\Schema\TypeFormats\StringUUID;
use PHPUnit\Framework\TestCase;

final class StringUUIDTest extends TestCase
{
    /**
     * @dataProvider uuidGreenDataProvider
     */
    public function testGreenUUIDTypeFormat(string $uuid): void
    {
        $this->assertTrue((new StringUUID())($uuid));
    }

    /**
     * @return string[][]
     */
    public function uuidGreenDataProvider(): array
    {
        return [
            ['c4a760a8-dbcf-4e14-9f39-645a8e946da3'],
            ['C4A760A8-DBCF-4E14-9F39-645A8E946DA3'],
        ];
    }

    /**
     * @dataProvider uuidRedDataProvider
     */
    public function testRedUUIDTypeFormat(string $uuid): void
    {
        $this->assertFalse((new StringUUID())($uuid));
    }

    /**
     * @return string[][]
     */
    public function uuidRedDataProvider(): array
    {
        return [
            [''],
            ['c4a760a8-dbcf-4e14-9f39-645a8e946da'],
            ["c4a760a8-dbcf-4e14-9f39-645a8e946da3\n"],
            ["\nc4a760a8-dbcf-4e14-9f39-645a8e946da3"],
        ];
    }
}
