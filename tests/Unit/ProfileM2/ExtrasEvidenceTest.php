<?php

namespace Tests\Unit\ProfileM2;

use App\Domain\Profile\Doc\ExtrasEvidence;
use PHPUnit\Framework\TestCase;

class ExtrasEvidenceTest extends TestCase
{
    private function m(string $from, string $to, string $unit = 'ms'): array
    {
        return ['label' => 'javob vaqti', 'from' => $from, 'to' => $to, 'unit' => $unit];
    }

    public function test_numbers_are_matched_on_word_boundaries(): void
    {
        $this->assertTrue(ExtrasEvidence::verify($this->m('420', '110'), 'Javob vaqtini 420 ms dan 110 ms gacha tushirdim'));
        $this->assertFalse(ExtrasEvidence::verify($this->m('420', '110'), 'Javob vaqti 1420 ms dan 110 ms gacha'), '1420 does not contain 420');
        $this->assertFalse(ExtrasEvidence::verify($this->m('420', '110'), 'Javob vaqti 4200 ms dan 110 ms gacha'));
        $this->assertFalse(ExtrasEvidence::verify($this->m('420', '110'), 'faqat 420 ms'), 'both numbers are needed');
    }

    public function test_thousand_separators_are_normalised_on_both_sides(): void
    {
        foreach (['1,420', '1.420', '1 420', "1\u{00A0}420", '1420'] as $written) {
            $this->assertTrue(ExtrasEvidence::verify($this->m('1420', '900', 'ms'), "Avval $written ms edi, endi 900 ms"), $written);
        }
        $this->assertTrue(ExtrasEvidence::verify($this->m('1 420', '900', 'ms'), 'Avval 1.420 ms, endi 900 ms'), 'the metric may be written with separators too');
        $this->assertFalse(ExtrasEvidence::verify($this->m('420', '110'), 'Avval 1 420 ms, endi 110 ms'), 'a grouped 1 420 is 1420, not 420');
    }

    public function test_short_numbers_need_a_unit_next_to_them(): void
    {
        $this->assertFalse(ExtrasEvidence::verify($this->m('6', '40', 'yil'), 'Men 6 ta loyiha va 40 ta jamoa bilan ishladim'));
        $this->assertTrue(ExtrasEvidence::verify($this->m('6', '40', '%'), 'Xarajat 6% dan 40% gacha'));
        $this->assertTrue(ExtrasEvidence::verify($this->m('6', '10', 'yil'), '6 yil oldin boshladim, endi 10 yil'));
        $this->assertTrue(ExtrasEvidence::verify($this->m('6', '10', 'yil'), '6yil va 10 YIL'), 'case-insensitive, space optional');
        $this->assertFalse(ExtrasEvidence::verify($this->m('6', '10', ''), '6 yil va 10 yil'), 'no unit configured -> short numbers never match');
        $this->assertTrue(ExtrasEvidence::verify($this->m('110', '420', ''), '110 va 420'), '3+ digits match without a unit');
    }

    public function test_decimals_and_empty_evidence(): void
    {
        $this->assertTrue(ExtrasEvidence::verify($this->m('4,8', '120', 'ms'), 'Baho 4.8 ms dan 120 ms'));
        $this->assertFalse(ExtrasEvidence::verify($this->m('420', '110'), ''));
        $this->assertFalse(ExtrasEvidence::verify($this->m('420', '110'), null));
        $this->assertFalse(ExtrasEvidence::verify(['label' => 'x', 'from' => 'ko\'p', 'to' => 'oz', 'unit' => ''], 'ko\'p dan oz gacha'), 'non-numeric metrics are never verified');
    }

    public function test_same_from_to_helper(): void
    {
        $this->assertTrue(ExtrasEvidence::sameValues($this->m('420', '110'), ['label' => 'boshqa', 'from' => '420', 'to' => '110', 'unit' => 'sek']));
        $this->assertTrue(ExtrasEvidence::sameValues($this->m('1 420', '110'), $this->m('1420', '110')));
        $this->assertFalse(ExtrasEvidence::sameValues($this->m('420', '110'), $this->m('420', '111')));
        $this->assertFalse(ExtrasEvidence::sameValues($this->m('420', '110'), []));
    }
}
