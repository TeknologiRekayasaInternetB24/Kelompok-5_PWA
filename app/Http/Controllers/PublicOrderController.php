<?php

namespace App\Http\Controllers;

use App\Enums\KategoriMenu;
use App\Enums\MetodePembayaran;
use App\Enums\StatusPembayaran;
use App\Enums\StatusPesanan;
use App\Http\Requests\StorePublicOrderRequest;
use App\Models\Menu;
use App\Models\Order;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class PublicOrderController extends Controller
{
    public function index(): View
    {
        // Cache selektif hanya untuk katalog menu publik dengan TTL 5 menit (auto-hilang).
        // Data transaksional PO (store, show, status bayar) sengaja tidak di-cache agar selalu real-time.
        $menus = Cache::remember(
            Menu::PUBLIC_CATALOG_CACHE_KEY,
            now()->addMinutes(Menu::PUBLIC_CATALOG_CACHE_TTL_MINUTES),
            fn () => Menu::query()
                ->available()
                ->orderBy('kategori')
                ->orderBy('nama_menu')
                ->get(),
        );

        $menusByCategory = $menus->groupBy(
            fn (Menu $menu): string => $menu->kategori->value,
        );

        return view('public.index', [
            'menus' => $menus,
            'menusByCategory' => $menusByCategory,
            'onyam' => config('onyam'),
            'metodeOptions' => MetodePembayaran::options(),
            'kategoriOptions' => KategoriMenu::options(),
        ]);
    }

    public function store(StorePublicOrderRequest $request): RedirectResponse
    {
        $orderedItems = $request->orderedItems();

        $order = DB::transaction(function () use ($request, $orderedItems): Order {
            $order = Order::create([
                'nama_pemesan' => $request->validated('nama_pemesan'),
                'no_wa' => $request->validated('no_wa'),
                'tanggal_ambil' => $request->validated('tanggal_ambil'),
                'lokasi_ambil' => $request->validated('lokasi_ambil'),
                'metode_pembayaran' => $request->validated('metode_pembayaran'),
                'status_pembayaran' => StatusPembayaran::BelumBayar,
                'status_pesanan' => StatusPesanan::Menunggu,
                'catatan' => $request->validated('catatan'),
            ]);

            $menus = Menu::query()
                ->available()
                ->whereIn('id', array_keys($orderedItems))
                ->get()
                ->keyBy('id');

            foreach ($orderedItems as $menuId => $qty) {
                $menu = $menus->get($menuId);

                if ($menu === null) {
                    continue;
                }

                $order->items()->create([
                    'menu_id' => $menu->id,
                    'qty' => $qty,
                    'harga_satuan' => $menu->harga_jual,
                ]);
            }

            return $order->refresh();
        });

        return redirect()->route('po.show', $order);
    }

    public function show(Order $order): View
    {
        $order->load('items.menu');

        $onyam = config('onyam');
        $totalFormatted = 'Rp '.number_format($order->total_harga, 0, ',', '.');
        $pesanWa = "Halo Admin {$onyam['nama_usaha']}, saya ingin konfirmasi Pre-Order {$order->kode_po} atas nama {$order->nama_pemesan} dengan total {$totalFormatted}.";
        $waUrl = 'https://wa.me/'.$onyam['whatsapp_admin'].'?text='.rawurlencode($pesanWa);
        $qrisExists = is_file(public_path($onyam['qris_path']));

        return view('public.show', [
            'order' => $order,
            'onyam' => $onyam,
            'waUrl' => $waUrl,
            'qrisExists' => $qrisExists,
            'totalFormatted' => $totalFormatted,
        ]);
    }
}
