<?php

namespace App\Services\Social;

/**
 * Pictures into one PDF, one page each at the picture's own proportions: LinkedIn shows it as a post people swipe
 * through (pictures posted together stand there as a still grid). JPEG data goes in untouched, so the slides look
 * exactly like the approved files; any other format is drawn on white and stored as JPEG first.
 */
final class SlidesPdf
{
    /** PDF points per pixel at 96 dpi. */
    private const float POINTS = 0.75;

    /** @param  list<string>  $files  picture bytes in slide order */
    public static function make(array $files, string $title = ''): string
    {
        $objects = [1 => '<< /Type /Catalog /Pages 2 0 R >>', 2 => '', 3 => '<< /Title '.self::text($title).' >>'];
        $pages = [];
        foreach ($files as $bytes) {
            [$jpeg, $width, $height, $space] = self::jpeg($bytes);
            $w = self::number($width * self::POINTS);
            $h = self::number($height * self::POINTS);
            $draw = "q {$w} 0 0 {$h} 0 0 cm /S Do Q";
            $n = count($objects) + 1;
            $objects[$n] = "<< /Type /XObject /Subtype /Image /Width {$width} /Height {$height} /ColorSpace /{$space} /BitsPerComponent 8 /Filter /DCTDecode /Length ".strlen($jpeg)." >>\nstream\n".$jpeg."\nendstream";
            $objects[$n + 1] = '<< /Length '.strlen($draw)." >>\nstream\n".$draw."\nendstream";
            $objects[$n + 2] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 {$w} {$h}] /Resources << /XObject << /S {$n} 0 R >> >> /Contents ".($n + 1).' 0 R >>';
            $pages[] = ($n + 2).' 0 R';
        }
        $objects[2] = '<< /Type /Pages /Kids ['.implode(' ', $pages).'] /Count '.count($pages).' >>';

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $index = "0000000000 65535 f \n";
        foreach ($objects as $n => $body) {
            $index .= sprintf("%010d 00000 n \n", strlen($pdf));
            $pdf .= $n." 0 obj\n".$body."\nendobj\n";
        }
        $size = count($objects) + 1;

        return $pdf."xref\n0 {$size}\n".$index."trailer\n<< /Size {$size} /Root 1 0 R /Info 3 0 R >>\nstartxref\n".strlen($pdf)."\n%%EOF\n";
    }

    /** @return array{0: string, 1: int, 2: int, 3: string} JPEG bytes, width, height, PDF colour space */
    private static function jpeg(string $bytes): array
    {
        $info = @getimagesizefromstring($bytes);
        $channels = (int) ($info['channels'] ?? 0);
        if (is_array($info) && $info[2] === IMAGETYPE_JPEG && in_array($channels, [1, 3], true)) {
            return [$bytes, $info[0], $info[1], $channels === 1 ? 'DeviceGray' : 'DeviceRGB'];
        }
        $source = @imagecreatefromstring($bytes);
        if ($source === false) {
            throw new SocialGraphException('Kaydırmalı gönderinin görseli okunamadı.');
        }
        $width = imagesx($source);
        $height = imagesy($source);
        $page = imagecreatetruecolor($width, $height);
        imagefilledrectangle($page, 0, 0, $width, $height, (int) imagecolorallocate($page, 255, 255, 255));
        imagecopy($page, $source, 0, 0, 0, 0, $width, $height);
        ob_start();
        imagejpeg($page, null, 95);

        return [(string) ob_get_clean(), $width, $height, 'DeviceRGB'];
    }

    private static function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }

    /** PDF text string: UTF-16 with its mark, written as hex, so Turkish letters and quotes stay right. */
    private static function text(string $value): string
    {
        return '<FEFF'.strtoupper(bin2hex(mb_convert_encoding($value, 'UTF-16BE', 'UTF-8'))).'>';
    }
}
