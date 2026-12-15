<?php

use App\Enums\StatusPembayaran;
use App\Models\Menu;
use App\Models\Order;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

it('menyimpan password user dalam bentuk hash dan mendukung MFA Filament di panel admin', function (): void {
    $user = User::factory()->create([
        'password' => 'RahasiaAman123!',
    ]);

    expect($user->getRawOriginal('password'))->not->toBe('RahasiaAman123!')
        ->and(Hash::check('RahasiaAman123!', $user->getRawOriginal('password')))->toBeTrue();

    $user->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXP');
    $user->saveAppAuthenticationRecoveryCodes(['CODE-1111', 'CODE-2222']);

    $fresh = $user->fresh();
    expect($fresh->getAppAuthenticationSecret())->toBe('JBSWY3DPEHPK3PXP')
        ->and($fresh->getRawOriginal('app_authentication_secret'))->not->toBe('JBSWY3DPEHPK3PXP')
        ->and($fresh->getAppAuthenticationRecoveryCodes())->toBe(['CODE-1111', 'CODE-2222']);

    $panel = Filament::getPanel('admin');
    expect($panel->hasMultiFactorAuthentication())->toBeTrue();
});

it('menerapkan cache selektif ber-TTL untuk katalog menu publik dan tidak meng-cache status pesanan PO', function (): void {
    Cache::flush();

    $menu = Menu::factory()->create([
        'nama_menu' => 'Chicken Katsu Sandwich',
        'harga_dasar' => 15000,
        'kode_pembeda' => 0,
        'is_available' => true,
    ]);

    expect(Cache::has(Menu::PUBLIC_CATALOG_CACHE_KEY))->toBeFalse();

    $this->get('/')->assertOk()->assertSee('Chicken Katsu Sandwich');
    expect(Cache::has(Menu::PUBLIC_CATALOG_CACHE_KEY))->toBeTrue();

    // Saat menu diubah admin, cache otomatis dihapus agar data publik selalu sinkron.
    $menu->update(['nama_menu' => 'Chicken Katsu Crispy']);
    expect(Cache::has(Menu::PUBLIC_CATALOG_CACHE_KEY))->toBeFalse();

    $this->get('/')->assertOk()->assertSee('Chicken Katsu Crispy');
    expect(Cache::has(Menu::PUBLIC_CATALOG_CACHE_KEY))->toBeTrue();

    // Data transaksional PO tidak di-cache: perubahan status langsung tampil real-time.
    $order = Order::factory()->create([
        'status_pembayaran' => StatusPembayaran::BelumBayar,
    ]);
    $this->get(route('po.show', $order))->assertOk()->assertSee('Belum Bayar');

    $order->update(['status_pembayaran' => StatusPembayaran::Lunas]);
    $this->get(route('po.show', $order))->assertOk()->assertSee('Lunas');
});

it('berhasil melakukan backup, simulasi hapus data, dan restore data secara utuh', function (): void {
    $menu = Menu::factory()->create([
        'nama_menu' => 'Nasi Kepal Ayam Suwir',
        'harga_dasar' => 6000,
        'kode_pembeda' => 0,
    ]);
    $order = Order::factory()->create([
        'nama_pemesan' => 'Pembeli Backup Test',
    ]);
    $order->items()->create([
        'menu_id' => $menu->id,
        'qty' => 2,
        'harga_satuan' => $menu->harga_jual,
    ]);

    $backupPath = storage_path('app/backups/test-backup.json');
    File::delete($backupPath);

    expect(Artisan::call('onyam:backup', ['--path' => $backupPath]))->toBe(0);
    expect(File::exists($backupPath))->toBeTrue();

    // Simulasi kehilangan data
    Order::query()->delete();
    Menu::query()->delete();
    expect(Menu::count())->toBe(0)
        ->and(Order::count())->toBe(0);

    // Restore dari berkas backup
    expect(Artisan::call('onyam:restore', ['file' => $backupPath]))->toBe(0);
    expect(Menu::where('nama_menu', 'Nasi Kepal Ayam Suwir')->exists())->toBeTrue()
        ->and(Order::where('nama_pemesan', 'Pembeli Backup Test')->exists())->toBeTrue();

    File::delete($backupPath);
});
