<?php

namespace App\Services\Integrations\WordPress;

use InvalidArgumentException;

/**
 * Why a site was not paired, in words its admin can act on (yakup 2026-12-26: a new site on kralsoftware.com was refused
 * for its permalink setting, but the plugin told him to check the address and the code). The connector shows the message
 * as it is from 1.42.1. Anything about the site is told only to someone who holds its code.
 */
final class WordPressPairingRefused extends InvalidArgumentException
{
    private function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }

    public static function unknownCode(): self
    {
        return new self('code_unknown', 'MoxDOP bu kodu tanımadı. Kod daha önce kullanılmış ya da bu site için sonradan yeni bir kod üretilmiş olabilir. MoxDOP\'ta yeni kod üretip onu yapıştır.');
    }

    public static function expiredCode(): self
    {
        return new self('code_expired', 'Kodun süresi dolmuş, her kod '.WordPressConnectorPairingService::codeMinutes().' dakika geçerli. MoxDOP\'ta yeni kod üretip hemen yapıştır.');
    }

    public static function otherSite(string $expected, string $given): self
    {
        return new self('other_site', ($expected !== '' ? 'Bu kod başka bir site için üretilmiş. MoxDOP\'ta seçilen adres '.$expected : 'MoxDOP\'ta seçilen sitenin adresi yazılı değil')
            .', bu sitenin adresi '.$given.'. MoxDOP\'ta doğru siteyi seçip yeni kod üret.');
    }

    public static function restAddress(string $given): self
    {
        return new self('rest_address', 'Bu sitenin REST adresi değiştirilmiş: '.$given.'. MoxDOP /wp-json/ adresini kullanır. Adresi değiştiren güvenlik eklentisinin bu ayarını kapatıp yeniden dene.');
    }
}
