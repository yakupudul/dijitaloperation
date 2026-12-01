<?php

namespace Tests\Unit;

use App\Support\TurkishSuffix;
use PHPUnit\Framework\TestCase;

final class TurkishSuffixTest extends TestCase
{
    public function test_the_ending_follows_how_the_number_is_read(): void
    {
        $expected = ['1' => "1'i", '2' => "2'si", '3' => "3'ü", '4' => "4'ü", '5' => "5'i", '6' => "6'sı", '7' => "7'si", '8' => "8'i", '9' => "9'u",
            '10' => "10'u", '20' => "20'si", '30' => "30'u", '33' => "33'ü", '40' => "40'ı", '50' => "50'si", '60' => "60'ı", '70' => "70'i", '80' => "80'i", '90' => "90'ı",
            '100' => "100'ü", '1.250' => "1.250'si", '2.000' => "2.000'i", '12,5' => "12,5'i", '0' => "0'ı"];
        foreach ($expected as $number => $text) {
            $this->assertSame($text, TurkishSuffix::with((string) $number));
        }
        $this->assertSame("50'si", TurkishSuffix::with(50));
    }
}
