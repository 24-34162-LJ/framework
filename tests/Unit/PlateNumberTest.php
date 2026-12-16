<?php

/*
 * FILE PURPOSE
 * File   : tests/Unit/PlateNumberTest.php
 * Feature: Testing - Delivery
 * Purpose: LTO plate numbers: current (ABC 1234) and older (ABC 123) four-wheel plates are accepted
 *          and saved as "ABC 1234"; anything else is refused.
 */

namespace Tests\Unit;

use App\Support\PlateNumber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PlateNumberTest extends TestCase
{
    public static function valid(): array
    {
        return [
            'current series' => ['ABC 1234', 'ABC 1234'],
            'lower case, no space' => ['nbc1234', 'NBC 1234'],
            'dash and extra spaces' => ['  xyz - 5678 ', 'XYZ 5678'],
            'older series' => ['abc 123', 'ABC 123'],
        ];
    }

    #[DataProvider('valid')]
    public function test_accepts_and_cleans_lto_plates(string $typed, string $saved): void
    {
        $this->assertSame($saved, PlateNumber::normalize($typed));
    }

    public static function invalid(): array
    {
        return [['AB 1234'], ['ABCD 1234'], ['ABC 12'], ['ABC 12345'], ['123 ABC'], ['ABC 0000'], ['A1C 1234'], [''], ['ÑBC 1234']];
    }

    #[DataProvider('invalid')]
    public function test_refuses_anything_else(string $typed): void
    {
        $this->assertFalse(PlateNumber::isValid($typed));
    }
}
