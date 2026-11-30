<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private const PERMISSION = 'analisa.periode_impor';

    /** Key periode impor berbasis tanggal (Mulai/Akhir) yang digantikan jumlah hari bergulir. */
    private const SETTING_LAMA = ['impor_periode_mulai', 'impor_periode_akhir'];

    public function up(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $permission = Permission::firstOrCreate([
            'name' => self::PERMISSION,
            'guard_name' => 'web',
        ]);

        // Default: hanya manager (juga lolos lewat Gate::before); role lain diatur dari UI matriks peran.
        Role::where('name', 'manager')->first()?->givePermissionTo($permission);

        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        DB::table('analisa_setting')->whereIn('key', self::SETTING_LAMA)->delete();
    }

    /**
     * Hanya menghapus permission. Key setting lama (impor_periode_mulai/akhir) yang dihapus di up()
     * tidak dikembalikan: mekanisme periode berbasis tanggal sudah tidak ada, jadi penghapusan itu permanen.
     */
    public function down(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        Permission::where('name', self::PERMISSION)->first()?->delete();

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
