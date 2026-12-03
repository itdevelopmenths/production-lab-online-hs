<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private const PERMISSION = 'stok.hpp_produk_jadi.view';

    public function up(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        // Tanpa grant ke role mana pun: manager lolos lewat Gate::before; role lain diatur dari UI matriks peran.
        Permission::firstOrCreate([
            'name' => self::PERMISSION,
            'guard_name' => 'web',
        ]);

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }

    public function down(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        Permission::where('name', self::PERMISSION)->first()?->delete();

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
