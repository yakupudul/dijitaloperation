<?php

namespace Tests\Unit;

use App\Models\Page;
use App\Services\Repair\SeoFieldsBatch;
use App\Services\SeoTasks\SeoText;
use PHPUnit\Framework\TestCase;

/** A prepared title keeps the question of the page, starts with a capital and a description does not end like every other. */
final class SeoWordingGateTest extends TestCase
{
    public function test_a_question_keeps_its_particle_and_a_value_starts_with_a_capital(): void
    {
        $page = new Page(['title' => 'Ahşap dolap kullanışlı mı', 'h1' => 'Ahşap dolap kullanışlı mı?']);
        $this->assertSame('soru eki düştü', SeoFieldsBatch::languageProblem('seo_title', $page, 'Ahşap Dolap Kullanışlı | Decco'));
        $this->assertNull(SeoFieldsBatch::languageProblem('seo_title', $page, 'Ahşap Dolap Kullanışlı mı | Decco'));
        $this->assertNull(SeoFieldsBatch::languageProblem('seo_title', $page, 'Ahşap dolap kullanışlı olur mu? | Decco'));
        $this->assertNull(SeoFieldsBatch::languageProblem('meta_description', $page, 'Ahşap dolabın günlük kullanımı ve bakımı.'));
        $this->assertSame('küçük harfle başlıyor', SeoFieldsBatch::languageProblem('meta_description', $page, 'ahşap dolabın günlük kullanımı.'));

        $plain = new Page(['title' => 'Mimari proje çizimi', 'h1' => 'Mimari proje']);
        $this->assertNull(SeoFieldsBatch::languageProblem('seo_title', $plain, 'Mimari Proje Çizimi | Decco'), '"mimari" is not a question');
    }

    public function test_the_tail_of_a_description_is_its_last_words(): void
    {
        $a = SeoText::fold('Ahşap dolap modelleri ve ölçüleri için ayrıntılı bilgi almak üzere bizimle hemen iletişime geçin.');
        $b = SeoText::fold('Mutfak tezgâhı seçenekleri ve fiyat aralığı için ayrıntılı bilgi almak üzere bizimle hemen iletişime geçin.');
        $this->assertSame(SeoFieldsBatch::tail($a), SeoFieldsBatch::tail($b));
        $this->assertSame('', SeoFieldsBatch::tail('kısa bir cümle'));
    }
}
