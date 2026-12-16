<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('lokasi_rak')->where('tipe', 'karantina')->update(['tipe' => 'simpan']);
    }

    public function down(): void {}
};
