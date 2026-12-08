<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private const PERAN = [
        'lokasi.kelola' => ['manager', 'gudang'],
        'lokasi.mutasi' => ['manager', 'gudang'],
        'lokasi.koreksi' => ['manager'],
    ];

    public function up(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        foreach (self::PERAN as $nama => $peran) {
            $permission = Permission::firstOrCreate(['name' => $nama, 'guard_name' => 'web']);
            Role::with('permissions')->whereIn('name', $peran)->get()->each(fn (Role $role) => $role->givePermissionTo($permission));
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }

    public function down(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        Permission::whereIn('name', array_keys(self::PERAN))->get()->each->delete();

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
