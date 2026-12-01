<?php

namespace Tests\Unit;

use App\Support\PartialIdolDate;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PartialIdolDateTest extends TestCase
{
    #[DataProvider('dates')]
    public function test_storage_format_preserves_precision(string $input, ?string $expected): void
    {
        $this->assertSame($expected, PartialIdolDate::normalize($input));
    }

    public static function dates(): array
    {
        return [
            ['2008년', '2008'],
            ['2008년 11월', '2008-11'],
            ['2008년11월27일', '2008-11-27'],
            ['２００８年１１月２７日', '2008-11-27'],
            ['2008. 11. 27.', '2008-11-27'],
            ['2008/11/27', '2008-11-27'],
            ['2008-1-3', '2008-01-03'],
            ['November 27, 2008', '2008-11-27'],
            ['27 de noviembre de 2008', '2008-11-27'],
            ['27 de março de 2008', '2008-03-27'],
            ['27 Agustus 2008', '2008-08-27'],
            ['2000-02-29', '2000-02-29'],
            ['1900-02-29', null],
            ['2008-04-31', null],
            ['2008-13', null],
            ['0000-00-00', null],
            ['01/02/2008', null],
            ['2008/1-2', null],
            ['', null],
        ];
    }
}
