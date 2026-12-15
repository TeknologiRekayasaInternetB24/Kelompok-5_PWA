<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

class BackupDatabaseCommand extends Command
{
    protected $signature = 'onyam:backup {--path= : Lokasi file JSON tujuan backup}';

    protected $description = 'Mencadangkan data inti D.ONYAM (menus, orders, order_items) ke berkas JSON.';

    public function handle(): int
    {
        $path = $this->option('path')
            ?: storage_path('app/backups/backup-'.now()->format('Ymd-His').'.json');

        File::ensureDirectoryExists(dirname($path));

        $payload = [
            'created_at' => now()->toIso8601String(),
            'app' => config('app.name'),
            'tables' => [
                'menus' => DB::table('menus')->orderBy('id')->get()->all(),
                'orders' => DB::table('orders')->orderBy('id')->get()->all(),
                'order_items' => DB::table('order_items')->orderBy('id')->get()->all(),
            ],
        ];

        File::put($path, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        $this->info("Backup tersimpan di: {$path}");

        return self::SUCCESS;
    }
}
