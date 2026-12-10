<?php

namespace Tests\Unit;

use App\Support\Phone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PhoneTest extends TestCase
{
    public static function numbers(): array
    {
        return [
            ['0771234567', '94771234567'],
            ['771234567', '94771234567'],
            ['+94 77 123 4567', '94771234567'],
            ['94771234567', '94771234567'],
            ['077-123-4567', '94771234567'],
            ['0112345678', null],   // landline
            ['12345', null],
            ['', null],
        ];
    }

    #[DataProvider('numbers')]
    public function test_normalize(string $input, ?string $expected): void
    {
        $this->assertSame($expected, Phone::normalize($input));
    }

    public function test_display(): void
    {
        $this->assertSame('077 123 4567', Phone::display('94771234567'));
    }
}
