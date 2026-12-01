<?php

namespace App\Panel\Models;

use App\Models\Brand;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/** The panel switch of a brand and the secret address its site form posts to. */
class PanelBrandSetting extends Model
{
    /** Why a brand leaves, and what is worth trying before the leave starts. */
    public const array LEAVE_REASONS = ['price' => 'Fiyat', 'result' => 'Sonuç', 'contact' => 'İletişim', 'other_agency' => 'Başka ajans', 'closed' => 'İşi kapattı', 'other' => 'Diğer'];

    public const array LEAVE_FIRST = [
        'price' => 'Başlatmadan önce bir ay ara vermeyi ya da paketi küçültmeyi öner.',
        'result' => 'Başlatmadan önce son üç ayın sonuç sayfasını gönder ve kısa bir sonuç görüşmesi iste.',
        'contact' => 'Başlatmadan önce haftalık kısa durum mesajı ve sabit bir aylık görüşme günü öner.',
        'other_agency' => 'Başlatmadan önce hesapların müşteride kaldığını hatırlat ve son üç ayın sonuç sayfasını gönder.',
    ];

    /** What the agency can switch off for one brand: key => [label, the permissions it closes for everyone there]. */
    public const array MODULES = [
        'inbox' => ['Gelen kutusu', ['menu.inbox', 'inbox.web_form', 'inbox.call', 'inbox.whatsapp', 'inbox.instagram', 'inbox.meta_form']],
        'performance' => ['Performans', ['menu.performance', 'performance.team']],
        'import' => ['Excel\'den yükleme', ['import.leads']],
        'users' => ['Kendi kullanıcılarını yönetme', ['menu.users']],
    ];

    /** Closed for everyone while a brand is read only (a brand that is leaving still sees and exports its records). */
    public const array WRITES = ['leads.create', 'leads.edit', 'leads.stage', 'leads.assign', 'notes.write', 'reminders.write', 'files.upload', 'import.leads'];

    protected $fillable = ['brand_id', 'is_enabled', 'form_token', 'modules', 'is_read_only', 'ad_feedback'];

    protected function casts(): array
    {
        return ['is_enabled' => 'boolean', 'modules' => 'array', 'is_read_only' => 'boolean', 'ad_feedback' => 'boolean', 'leaving_at' => 'datetime'];
    }

    public function moduleOn(string $module): bool
    {
        return (bool) data_get($this->modules, $module, true);
    }

    /** Whether the brand as a whole may use a permission, before any user's role is asked. */
    public function permits(string $permission): bool
    {
        if ($this->is_read_only && in_array($permission, self::WRITES, true)) {
            return false;
        }
        foreach (self::MODULES as $module => [, $permissions]) {
            if (in_array($permission, $permissions, true) && ! $this->moduleOn($module)) {
                return false;
            }
        }

        return true;
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public static function forBrand(int $brandId): self
    {
        return self::query()->firstOrCreate(['brand_id' => $brandId], ['is_enabled' => true, 'form_token' => Str::random(48)]);
    }
}
