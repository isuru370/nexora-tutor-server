<?php

namespace Tests\Unit;

use App\Support\CardNumber;
use PHPUnit\Framework\TestCase;

class CardNumberTest extends TestCase
{
    public function test_typed_and_scanned_numbers(): void
    {
        $this->assertSame('ST001', CardNumber::normalize(' st 001 '));
        $this->assertSame('ST001', CardNumber::normalize('{"name":"nexora_tutor","qr_code":"ST001"}'));
        $this->assertSame('{"name":"nexora_tutor","qr_code":"ST001"}', CardNumber::qrText('ST001'));
        $this->assertSame('ST1000', CardNumber::normalize(CardNumber::qrText('ST1000')));
    }

    public function test_other_qr_codes_are_not_our_cards(): void
    {
        $this->assertNull(CardNumber::normalize('{"std_ID":"SA11045"}'));
        $this->assertNull(CardNumber::normalize('{"name":"other","qr_code":"ST001"}'));
        $this->assertNull(CardNumber::normalize('{broken'));
        $this->assertNull(CardNumber::normalize('   '));
    }
}
