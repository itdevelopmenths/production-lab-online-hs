<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /** izin baru => izin lama yang dijadikan syarat pewarisan ke role yang sudah ada */
    private const WARISAN = [
        'lokasi.view' => 'stok.view',
        'lokasi.master.view' => 'lokasi.kelola',
        'lokasi.master.create' => 'lokasi.kelola',
        'lokasi.master.edit' => 'lokasi.kelola',
        'lokasi.master.delete' => 'lokasi.kelola',
    ];

    public function up(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        foreach (self::WARISAN as $baru => $lama) {
            $permission = Permission::firstOrCreate(['name' => $baru, 'guard_name' => 'web']);

            Role::with('permissions')->get()
                ->filter(fn (Role $role) => $role->permissions->contains('name', $lama))
                ->each(fn (Role $role) => $role->givePermissionTo($permission));
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }

    public function down(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        Permission::whereIn('name', array_keys(self::WARISAN))->get()->each->delete();

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
