<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('picking_list_items', function (Blueprint $table) {
            // Alasan qty di bawah rekomendasi, terpisah agar tidak menimpa alasan NON FIFO.
            $table->string('alasan_qty')->nullable()->after('alasan_override');
        });

        // Baris FIFO hanya pernah mendapat alasan dari pengurangan qty, jadi alasannya pindah ke kolom baru.
        DB::table('picking_list_items')->where('metode', 'fifo')->whereNotNull('alasan_override')
            ->update(['alasan_qty' => DB::raw('alasan_override'), 'alasan_override' => null]);
    }

    public function down(): void
    {
        DB::table('picking_list_items')->whereNull('alasan_override')->whereNotNull('alasan_qty')
            ->update(['alasan_override' => DB::raw('alasan_qty')]);

        Schema::table('picking_list_items', function (Blueprint $table) {
            $table->dropColumn('alasan_qty');
        });
    }
};
