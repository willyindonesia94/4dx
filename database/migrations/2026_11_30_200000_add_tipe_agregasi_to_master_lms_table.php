<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('master_lms', function (Blueprint $table) {
            if (!Schema::hasColumn('master_lms', 'tipe_agregasi')) {
                $table->string('tipe_agregasi', 20)->default('sum')->after('polaritas');
            }
        });

        // Set default tipe agregasi untuk data yang sudah ada:
        // Default awal: 'sum'
        DB::table('master_lms')->update(['tipe_agregasi' => 'sum']);

        // Set 'average' untuk satuan non-summable umum (seperti persentase, menit/jam)
        // KECUALI Safety Patrol / WIG 4 LM 1 yang merupakan frekuensi kegiatan (tetap 'sum')
        DB::table('master_lms')
            ->whereIn('satuan_id', [1, 2, 14])
            ->where(function($q) {
                $q->where('judul_lm', 'NOT LIKE', '%safety patrol%')
                  ->where('judul_lm', 'NOT LIKE', '%LM-1%')
                  ->where('judul_lm', 'NOT LIKE', '%LM 1%');
            })
            ->update(['tipe_agregasi' => 'average']);

        // Pastikan Safety Patrol selalu 'sum'
        DB::table('master_lms')
            ->where('judul_lm', 'LIKE', '%safety patrol%')
            ->update(['tipe_agregasi' => 'sum']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('master_lms', function (Blueprint $table) {
            if (Schema::hasColumn('master_lms', 'tipe_agregasi')) {
                $table->dropColumn('tipe_agregasi');
            }
        });
    }
};
