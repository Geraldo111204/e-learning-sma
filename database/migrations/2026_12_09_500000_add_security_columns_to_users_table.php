<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Akun yang sudah ada tidak dipaksa ganti password (default false).
            $table->boolean('must_change_password')->default(false)->after('is_active');
            // NIS (siswa) atau NIP (guru), opsional dan unik.
            $table->string('identity_number', 30)->nullable()->unique()->after('email');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['identity_number']);
            $table->dropColumn(['must_change_password', 'identity_number']);
        });
    }
};
