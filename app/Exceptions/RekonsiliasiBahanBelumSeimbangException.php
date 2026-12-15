<?php

namespace App\Exceptions;

/** Batch tidak boleh diselesaikan selama ada bahan yang belum direkonsiliasi. */
class RekonsiliasiBahanBelumSeimbangException extends DomainException
{
    /** @param array<int,string> $rincian */
    public function __construct(array $rincian)
    {
        parent::__construct('Batch belum bisa diselesaikan, rekonsiliasi bahan belum disimpan. '.implode('; ', $rincian).'.');
    }
}
