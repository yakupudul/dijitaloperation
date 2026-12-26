<?php

namespace Tests\Unit;

use MoxDOP_Connector_Admin;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Connector 1.42.1 (yakup 2026-12-26): a pairing that failed says what to do about it. Pure function, no WordPress.
 */
final class WordPressConnectorPairingScreenTest extends TestCase
{
    #[Test]
    public function a_failed_pairing_shows_moxdops_own_reason_or_what_the_answer_says_about_the_address(): void
    {
        if (! defined('ABSPATH')) {
            define('ABSPATH', sys_get_temp_dir().'/moxdop-wp-stub/');
        }
        require_once dirname(__DIR__, 2).'/connectors/wordpress/moxdop-connector/includes/class-moxdop-connector-admin.php';

        $this->assertSame('Kodun süresi dolmuş.', MoxDOP_Connector_Admin::refusal(422, ['message' => 'Kodun süresi dolmuş.', 'reason' => 'code_expired']));
        $this->assertStringContainsString('Bir dakika bekleyip', MoxDOP_Connector_Admin::refusal(429, ['message' => 'Too Many Attempts.']));
        $this->assertStringContainsString('(HTTP 404). Adres https://app.moximu.com olmalı', MoxDOP_Connector_Admin::refusal(404, []));
        $this->assertStringContainsString('(HTTP 422)', MoxDOP_Connector_Admin::refusal(422, []));
    }
}
