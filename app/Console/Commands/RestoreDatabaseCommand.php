<?php

namespace App\Console\Commands;

use App\Models\Menu;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

class RestoreDatabaseCommand extends Command
{
    protected $signature = 'onyam:restore {file : Lokasi file JSON hasil onyam:backup}';

    protected $description = 'Memulihkan data inti D.ONYAM (menus, orders, order_items) dari berkas backup JSON.';

    public function handle(): int
    {
        $file = (string) $this->argument('file');

        if (! File::exists($file)) {
            $this->error("Berkas backup tidak ditemukan: {$file}");

            return self::FAILURE;
        }

        $data = json_decode(File::get($file), true);

        if (! is_array($data) || ! isset($data['tables'])) {
            $this->error('Format berkas backup tidak valid.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($data): void {
            DB::table('order_items')->delete();
            DB::table('orders')->delete();
            DB::table('menus')->delete();

            foreach (['menus', 'orders', 'order_items'] as $table) {
                $rows = $data['tables'][$table] ?? [];

                if (! empty($rows)) {
                    DB::table($table)->insert($rows);
                }
            }
        });

        Cache::forget(Menu::PUBLIC_CATALOG_CACHE_KEY);

        $this->info("Restore berhasil dari: {$file}");

        return self::SUCCESS;
    }
}
