<?php

namespace Tests\Unit;

use App\Support\Sales\SecretMask;
use PHPUnit\Framework\TestCase;

final class SecretMaskTest extends TestCase
{
    public function test_a_password_value_is_covered_and_a_sentence_is_left_alone(): void
    {
        $this->assertSame(['text' => "Kullanıcı: admin\nŞifre: ••••••", 'masked' => true], SecretMask::mask("Kullanıcı: admin\nŞifre: Kl1nik!2026"));
        $this->assertSame('panel şifresi ••••••', SecretMask::mask('panel şifresi Ab12cd34')['text']);
        $this->assertSame('password=••••••', SecretMask::mask('password=hunter22')['text']);
        foreach (['Şifre gönderir misiniz', 'Şifreyi unuttum', 'Parola sıfırlama bağlantısı geldi mi', 'Fiyat nedir'] as $plain) {
            $this->assertFalse(SecretMask::mask($plain)['masked'], $plain);
        }
    }
}
