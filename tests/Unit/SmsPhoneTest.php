<?php

namespace Tests\Unit;

use App\Services\Sms\SmsPhone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SmsPhoneTest extends TestCase
{
    #[DataProvider('phoneProvider')]
    public function test_it_normalizes_kenyan_and_international_numbers(string $input, ?string $expected): void
    {
        $this->assertSame($expected, SmsPhone::normalize($input));
    }

    /**
     * @return array<string, array{0: string, 1: ?string}>
     */
    public static function phoneProvider(): array
    {
        return [
            'local 07' => ['0712 345 678', '+254712345678'],
            'local 01' => ['0110 123 456', '+254110123456'],
            '254 prefix' => ['254722000111', '+254722000111'],
            'plus 254' => ['+254 733 000 222', '+254733000222'],
            'nine digits' => ['712345678', '+254712345678'],
            'international' => ['+44 7700 900123', '+447700900123'],
            'blank' => ['', null],
            'letters' => ['not-a-number', null],
            'too short' => ['0712345', null],
            'plus invalid' => ['+0123456789', null],
        ];
    }

    public function test_it_calculates_gsm_segments(): void
    {
        $short = SmsPhone::segments(str_repeat('a', 160));
        $this->assertSame(['length' => 160, 'segments' => 1, 'encoding' => 'GSM-7'], $short);

        $long = SmsPhone::segments(str_repeat('a', 161));
        $this->assertSame(['length' => 161, 'segments' => 2, 'encoding' => 'GSM-7'], $long);

        $this->assertSame(
            ['length' => 0, 'segments' => 0, 'encoding' => 'GSM-7'],
            SmsPhone::segments(''),
        );
    }

    public function test_it_calculates_unicode_segments(): void
    {
        $single = SmsPhone::segments(str_repeat('😀', 70));
        $this->assertSame(['length' => 70, 'segments' => 1, 'encoding' => 'UCS-2'], $single);

        $double = SmsPhone::segments(str_repeat('😀', 71));
        $this->assertSame(['length' => 71, 'segments' => 2, 'encoding' => 'UCS-2'], $double);
    }
}
