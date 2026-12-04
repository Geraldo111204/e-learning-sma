<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

class StoredFile
{
    /** Simpan ke disk privat (storage/app/private) dengan awalan acak 6 karakter. */
    public static function store(UploadedFile $file, string $directory): string
    {
        $name = Str::random(6) . '_' . preg_replace('/[^A-Za-z0-9._-]/', '_', $file->getClientOriginalName());

        return $file->storeAs($directory, $name, 'local');
    }

    /** Nama asli berkas (tanpa awalan acak) untuk ditampilkan. */
    public static function name(?string $path): string
    {
        return $path ? preg_replace('/^[A-Za-z0-9]{6}_/', '', basename($path)) : '';
    }
}
