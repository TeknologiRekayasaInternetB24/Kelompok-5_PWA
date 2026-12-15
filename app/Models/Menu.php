<?php

namespace App\Models;

use App\Enums\KategoriMenu;
use Database\Factories\MenuFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Menu D.ONYAM beserta pembeda nominal harga (SPEC.md Bagian 3, tabel menus).
 *
 * harga_jual selalu dihitung ulang dari harga_dasar + kode_pembeda pada event saving.
 */
class Menu extends Model
{
    /** @use HasFactory<MenuFactory> */
    use HasFactory;

    public const PUBLIC_CATALOG_CACHE_KEY = 'onyam.public.menus';

    public const PUBLIC_CATALOG_CACHE_TTL_MINUTES = 5;

    protected $table = 'menus';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'nama_menu',
        'kategori',
        'harga_dasar',
        'kode_pembeda',
        'harga_jual',
        'deskripsi',
        'gambar',
        'is_available',
    ];

    /**
     * Nilai bawaan yang sama dengan default kolom di migration.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'kode_pembeda' => 0,
        'is_available' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kategori' => KategoriMenu::class,
            'harga_dasar' => 'integer',
            'kode_pembeda' => 'integer',
            'harga_jual' => 'integer',
            'is_available' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Menu $menu): void {
            $menu->harga_jual = (int) $menu->harga_dasar + (int) $menu->kode_pembeda;
        });

        static::saved(function (): void {
            Cache::forget(self::PUBLIC_CATALOG_CACHE_KEY);
        });

        static::deleted(function (): void {
            Cache::forget(self::PUBLIC_CATALOG_CACHE_KEY);
        });
    }

    /**
     * @return HasMany<OrderItem, $this>
     */
    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /**
     * Hanya menu yang sedang tersedia untuk dipesan.
     *
     * @param  Builder<Menu>  $query
     */
    public function scopeAvailable(Builder $query): void
    {
        $query->where('is_available', true);
    }

    /**
     * URL gambar menu sesuai SPEC.md Bagian 3.4: foto bawaan di public/images,
     * unggahan admin di disk public, dan placeholder bila kosong.
     *
     * @return Attribute<string, never>
     */
    protected function gambarUrl(): Attribute
    {
        return Attribute::make(
            get: function (): string {
                $gambar = $this->gambar;

                if (blank($gambar)) {
                    return asset('images/placeholder-menu.png');
                }

                if (Str::startsWith($gambar, 'images/')) {
                    return asset($gambar);
                }

                return Storage::disk('public')->url($gambar);
            },
        );
    }
}
