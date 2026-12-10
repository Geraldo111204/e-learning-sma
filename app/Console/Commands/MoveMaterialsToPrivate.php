<?php

namespace App\Console\Commands;

use App\Models\Material;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class MoveMaterialsToPrivate extends Command
{
    protected $signature = 'materials:move-to-private {--dry-run : Hanya tampilkan yang akan dipindah, tanpa mengubah apa pun}';

    protected $description = 'Pindahkan berkas materi lama dari disk publik ke disk privat (aman dijalankan berulang)';

    public function handle(): int
    {
        $public = Storage::disk('public');
        $private = Storage::disk(Material::DISK);
        $dry = (bool) $this->option('dry-run');

        $moved = 0;
        $already = 0;
        $missing = 0;

        foreach (Material::whereNotNull('file_path')->orderBy('id')->cursor() as $material) {
            $path = $material->file_path;

            if ($private->exists($path)) {
                // Sudah ada di disk privat; buang sisa salinan publik bila masih ada.
                if (! $dry && $public->exists($path)) {
                    $public->delete($path);
                }
                $already++;
                continue;
            }

            if (! $public->exists($path)) {
                $this->warn("Berkas tidak ditemukan di mana pun: {$path} (materi #{$material->id})");
                $missing++;
                continue;
            }

            if ($dry) {
                $this->line("Akan dipindah: {$path}");
                $moved++;
                continue;
            }

            $stream = $public->readStream($path);
            $private->writeStream($path, $stream);
            if (is_resource($stream)) {
                fclose($stream);
            }

            if ($private->exists($path)) {
                $public->delete($path);
                $moved++;
            } else {
                $this->error("Gagal menyalin {$path}, berkas asli dibiarkan.");
            }
        }

        $this->info(($dry ? '[simulasi] ' : '') . "Dipindah: {$moved}, sudah privat: {$already}, hilang: {$missing}.");

        return self::SUCCESS;
    }
}
