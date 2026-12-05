<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('po_pengiriman', function (Blueprint $table) {
            $table->dropColumn('ekspedisi');
        });
    }

    public function down(): void
    {
        // Hanya mengembalikan kolom; data ekspedisi lama tidak bisa dipulihkan.
        Schema::table('po_pengiriman', function (Blueprint $table) {
            $table->string('ekspedisi', 100)->nullable();
        });
    }
};
