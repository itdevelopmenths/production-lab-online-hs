<?php

namespace App\Traits;

use App\Models\User;

/**
 * Satu definisi "user gudang murni" untuk modul Purchasing:
 * boleh menerima barang tetapi tidak boleh membuat, mengedit, atau menyetujui PO.
 */
trait ResolvesGudangOnlyUser
{
    private function isGudangOnly(User $user): bool
    {
        return $user->can('purchasing.receive')
            && ! $user->can('purchasing.create')
            && ! $user->can('purchasing.edit')
            && ! $user->can('purchasing.approve');
    }
}
