<?php

namespace App\Exceptions;

/** Batch tidak boleh diselesaikan selama stok Gudang Operasional tidak cukup untuk Loss. */
class BahanTambahanBelumTerpenuhiException extends DomainException
{
    /** @param array<int,string> $rincian */
    public function __construct(array $rincian)
    {
        parent::__construct('Batch belum bisa diselesaikan, stok Gudang Operasional kurang untuk loss. '.implode('; ', $rincian).'.');
    }
}
