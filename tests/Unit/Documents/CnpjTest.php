<?php

namespace Tests\Unit\Documents;

use App\Rules\Cnpj as CnpjRule;
use App\Support\Documents\Cnpj;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class CnpjTest extends TestCase
{
    public function test_valid_cnpj_is_accepted(): void
    {
        $this->assertTrue(Cnpj::isValid('11.222.333/0001-81'));
        $this->assertTrue(Cnpj::isValid('11222333000181'));
        $this->assertTrue(Cnpj::isValid('04.252.011/0001-10'));
    }

    public function test_invalid_cnpj_is_rejected(): void
    {
        $this->assertFalse(Cnpj::isValid('11.222.333/0001-82'));
        $this->assertFalse(Cnpj::isValid('11111111111111'));
        $this->assertFalse(Cnpj::isValid('123'));
        $this->assertFalse(Cnpj::isValid(''));
        $this->assertFalse(Cnpj::isValid(null));
    }

    public function test_normalize_strips_punctuation(): void
    {
        $this->assertSame('11222333000181', Cnpj::normalize('11.222.333/0001-81'));
        $this->assertNull(Cnpj::normalize('   '));
        $this->assertNull(Cnpj::normalize(null));
    }

    public function test_format_applies_the_mask(): void
    {
        $this->assertSame('11.222.333/0001-81', Cnpj::format('11222333000181'));
    }

    public function test_validation_rule_allows_empty_values(): void
    {
        $validator = Validator::make(['document' => null], ['document' => [new CnpjRule]]);

        $this->assertFalse($validator->fails());
    }

    public function test_validation_rule_accepts_a_valid_document(): void
    {
        $validator = Validator::make(['document' => '11.222.333/0001-81'], ['document' => [new CnpjRule]]);

        $this->assertFalse($validator->fails());
    }

    public function test_validation_rule_rejects_an_invalid_document(): void
    {
        $validator = Validator::make(['document' => '11.222.333/0001-82'], ['document' => [new CnpjRule]]);

        $this->assertTrue($validator->fails());
        $this->assertArrayHasKey('document', $validator->errors()->toArray());
    }
}
