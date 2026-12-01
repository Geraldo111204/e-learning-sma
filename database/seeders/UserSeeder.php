<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $users = [
            ['name' => 'Admin Sekolah', 'email' => 'admin@sekolah.test', 'role' => 'admin'],
            ['name' => 'Guru Contoh',   'email' => 'guru@sekolah.test',  'role' => 'guru'],
            ['name' => 'Siswa Contoh',  'email' => 'siswa@sekolah.test', 'role' => 'siswa'],
        ];

        foreach ($users as $user) {
            User::updateOrCreate(
                ['email' => $user['email']],
                $user + ['password' => Hash::make('password'), 'is_active' => true]
            );
        }
    }
}