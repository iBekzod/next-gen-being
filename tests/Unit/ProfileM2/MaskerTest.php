<?php

namespace Tests\Unit\ProfileM2;

use App\Domain\Profile\Pii\Masker;
use PHPUnit\Framework\TestCase;

class MaskerTest extends TestCase
{
    public function test_passport_pinfl_card_and_birth_date_are_masked(): void
    {
        [$t, $flags] = Masker::mask('Pasport AA1234567, PINFL 32501851234567, karta 4111 1111 1111 1111, tug\'ilgan sana: 14.03.1990');
        $this->assertStringNotContainsString('AA1234567', $t);
        $this->assertStringNotContainsString('32501851234567', $t);
        $this->assertStringNotContainsString('4111', $t);
        $this->assertStringNotContainsString('1990', $t);
        $this->assertStringContainsString('[REDACTED:passport]', $t);
        $this->assertStringContainsString('[REDACTED:pinfl]', $t);
        $this->assertStringContainsString('[REDACTED:card]', $t);
        $this->assertStringContainsString('[REDACTED:birth_date]', $t);
        $this->assertEqualsCanonicalizing(['passport', 'pinfl', 'card', 'birth_date'], $flags);
    }

    public function test_non_luhn_digit_runs_and_ordinary_numbers_survive(): void
    {
        [$t, $flags] = Masker::mask('Tel +998 90 123 45 67, 2019-2023 yillar, 5 yil tajriba, buyurtma 4111 1111 1111 1112');
        $this->assertSame('Tel +998 90 123 45 67, 2019-2023 yillar, 5 yil tajriba, buyurtma 4111 1111 1111 1112', $t);
        $this->assertSame([], $flags);
    }

    public function test_job_dates_are_not_mistaken_for_birth_dates(): void
    {
        [$t] = Masker::mask('Ishlagan: 03.2019 - 12.2022, diplom 15.06.2018');
        $this->assertSame('Ishlagan: 03.2019 - 12.2022, diplom 15.06.2018', $t);
    }

    public function test_mask_deep_walks_arrays_and_collects_flags(): void
    {
        [$v, $flags] = Masker::maskDeep(['reply' => 'AB 7654321', 'ops' => [['value' => 'karta 5555555555554444']]]);
        $this->assertSame('[REDACTED:passport]', $v['reply']);
        $this->assertSame('karta [REDACTED:card]', $v['ops'][0]['value']);
        $this->assertEqualsCanonicalizing(['passport', 'card'], $flags);
    }

    public function test_cyrillic_birth_keyword(): void
    {
        [$t] = Masker::mask('Родился 01.02.1985 в Ташкенте');
        $this->assertStringNotContainsString('1985', $t);
    }
}
