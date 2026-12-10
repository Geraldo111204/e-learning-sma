<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Symfony\Component\Process\Process;
use ZipArchive;

class RunBackup extends Command
{
    protected $signature = 'backup:run {--keep= : Jumlah paket terbaru yang disimpan (bawaan dari config/backup.php)}';

    protected $description = 'Buat paket backup (dump database + berkas privat) dalam satu berkas zip, lalu rotasi paket lama';

    /** Nama berkas database di dalam zip. */
    private string $entry = 'database.sql';

    public function handle(): int
    {
        if (! class_exists(ZipArchive::class)) {
            $this->error('Ekstensi PHP zip belum aktif. Aktifkan extension=zip di php.ini.');

            return self::FAILURE;
        }

        $dir = (string) config('backup.path');

        if (! is_dir($dir) && ! @mkdir($dir, 0775, true) && ! is_dir($dir)) {
            $this->error('Folder backup tidak bisa dibuat: ' . $dir);

            return self::FAILURE;
        }

        $stamp = date('Ymd_His');
        $dump = $dir . DIRECTORY_SEPARATOR . 'db_' . $stamp . '.tmp';
        $status = $this->dumpDatabase($dump);

        if ($status === 'fail') {
            @unlink($dump);

            return self::FAILURE;
        }

        $zipPath = $dir . DIRECTORY_SEPARATOR . 'backup_' . $stamp . '.zip';
        $zip = new ZipArchive();

        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($dump);
            $this->error('Berkas zip tidak bisa dibuat: ' . $zipPath);

            return self::FAILURE;
        }

        if ($status === 'ok') {
            $zip->addFile($dump, $this->entry);
        }

        $files = $this->addFiles($zip);

        $zip->addFromString('manifest.txt', implode("\n", [
            'Dibuat: ' . date('Y-m-d H:i:s'),
            'Database: ' . ($status === 'ok' ? $this->entry : 'tidak disertakan'),
            'Jumlah berkas privat: ' . $files,
        ]) . "\n");

        $closed = $zip->close();
        @unlink($dump);

        if (! $closed) {
            $this->error('Gagal menulis berkas zip.');

            return self::FAILURE;
        }

        $removed = $this->rotate($dir);

        $this->info('Backup dibuat: ' . $zipPath . ' (' . $files . ' berkas privat'
            . ($status === 'ok' ? ', database disertakan' : ', database TIDAK disertakan') . ', ' . $removed . ' paket lama dihapus).');

        return self::SUCCESS;
    }

    /** Mengembalikan 'ok', 'skip' (tidak didukung/tidak ada berkas), atau 'fail'. */
    private function dumpDatabase(string $target): string
    {
        $name = (string) config('database.default');
        $c = (array) config('database.connections.' . $name);
        $driver = (string) ($c['driver'] ?? '');

        if ($driver === 'sqlite') {
            $db = (string) ($c['database'] ?? '');

            if ($db === '' || $db === ':memory:' || ! is_file($db)) {
                $this->warn('Database SQLite tidak berupa berkas, dump dilewati.');

                return 'skip';
            }

            $this->entry = 'database.sqlite';

            return @copy($db, $target) ? 'ok' : 'fail';
        }

        if (! in_array($driver, ['mysql', 'mariadb'], true)) {
            $this->warn('Driver database "' . $driver . '" belum didukung, dump dilewati.');

            return 'skip';
        }

        $this->entry = 'database.sql';

        $process = new Process([
            (string) config('backup.mysqldump', 'mysqldump'),
            '--host=' . ($c['host'] ?? '127.0.0.1'),
            '--port=' . ($c['port'] ?? '3306'),
            '--user=' . ($c['username'] ?? 'root'),
            '--single-transaction',
            '--default-character-set=utf8mb4',
            (string) ($c['database'] ?? ''),
        ], null, ['MYSQL_PWD' => (string) ($c['password'] ?? '')]);
        $process->setTimeout(900);

        $handle = fopen($target, 'wb');

        try {
            $process->run(function ($type, $buffer) use ($handle) {
                if ($type === Process::OUT) {
                    fwrite($handle, $buffer);
                }
            });
        } catch (\Throwable $e) {
            fclose($handle);
            $this->error('mysqldump tidak bisa dijalankan: ' . $e->getMessage() . '. Atur BACKUP_MYSQLDUMP di .env.');

            return 'fail';
        }

        fclose($handle);

        if (! $process->isSuccessful()) {
            $this->error('mysqldump gagal: ' . trim($process->getErrorOutput()));

            return 'fail';
        }

        return 'ok';
    }

    /** Menambahkan seluruh isi disk privat ke zip di bawah folder files/. Mengembalikan jumlah berkas. */
    private function addFiles(ZipArchive $zip): int
    {
        $configured = (string) config('filesystems.disks.local.root');
        $root = $configured !== '' ? realpath($configured) : false;

        if (! $root || ! is_dir($root)) {
            return 0;
        }

        $count = 0;
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::LEAVES_ONLY
        );

        foreach ($iterator as $file) {
            if (! $file->isFile()) {
                continue;
            }

            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
            $zip->addFile($file->getPathname(), 'files/' . $relative);
            $count++;
        }

        return $count;
    }

    /** Menyisakan paket terbaru saja. Mengembalikan jumlah paket yang dihapus. */
    private function rotate(string $dir): int
    {
        $keep = max(1, (int) ($this->option('keep') ?: config('backup.keep', 14)));

        $list = glob($dir . DIRECTORY_SEPARATOR . 'backup_*.zip') ?: [];
        rsort($list);

        $removed = 0;
        foreach (array_slice($list, $keep) as $old) {
            if (@unlink($old)) {
                $removed++;
            }
        }

        return $removed;
    }
}
