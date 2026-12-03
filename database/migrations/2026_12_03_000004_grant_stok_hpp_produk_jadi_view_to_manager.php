<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private const PERMISSION = 'stok.hpp_produk_jadi.view';

    public function up(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $permission = Permission::firstOrCreate([
            'name' => self::PERMISSION,
            'guard_name' => 'web',
        ]);

        // Manager tidak bypass lewat Gate, jadi pada database yang sudah berjalan izinnya harus diberikan.
        // Role lain diatur dari UI matriks peran.
        Role::where('name', 'manager')->first()?->givePermissionTo($permission);

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }

    public function down(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        Role::where('name', 'manager')->first()?->revokePermissionTo(self::PERMISSION);

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
