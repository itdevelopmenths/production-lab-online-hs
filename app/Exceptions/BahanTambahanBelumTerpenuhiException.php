<?php

namespace App\Exceptions;

/** Batch tidak boleh diselesaikan selama bahan tambahan belum dipenuhi. */
class BahanTambahanBelumTerpenuhiException extends DomainException
{
    /** @param array<int,string> $rincian */
    public function __construct(array $rincian)
    {
        parent::__construct('Batch belum bisa diselesaikan, bahan tambahan belum dipenuhi. '.implode('; ', $rincian).'.');
    }
}
