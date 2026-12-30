<?php

namespace Tests\Unit;

use App\Services\Social\SlidesPdf;
use App\Services\Social\SocialGraphException;
use PHPUnit\Framework\TestCase;
use Smalot\PdfParser\Parser;

final class SlidesPdfTest extends TestCase
{
    private function picture(string $format, int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefilledrectangle($image, 0, 0, $width, $height, (int) imagecolorallocate($image, 253, 207, 60));
        ob_start();
        $format === 'png' ? imagepng($image) : imagejpeg($image, null, 95);

        return (string) ob_get_clean();
    }

    public function test_every_picture_becomes_a_page_of_its_own_proportions(): void
    {
        $slide = $this->picture('jpeg', 1080, 1350);
        $pdf = SlidesPdf::make([$slide, $this->picture('png', 1080, 1080)], 'Sağlıkta 2026’nın kazanan anahtar kelimeleri');

        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertStringContainsString($slide, $pdf, 'JPEG data is not compressed a second time');
        $read = (new Parser)->parseContent($pdf);
        $this->assertSame('Sağlıkta 2026’nın kazanan anahtar kelimeleri', $read->getDetails()['Title']);
        $boxes = array_map(static fn ($page): array => array_map(floatval(...), $page->getDetails()['MediaBox']), $read->getPages());
        $this->assertSame([[0.0, 0.0, 810.0, 1012.5], [0.0, 0.0, 810.0, 810.0]], $boxes);
    }

    public function test_an_unreadable_picture_stops_the_document(): void
    {
        $this->expectException(SocialGraphException::class);
        SlidesPdf::make(['bu bir görsel değil']);
    }
}
