<?php

namespace App\Exceptions;

/** Batch tidak boleh diselesaikan selama ada bahan yang belum jelas ujungnya. */
class RekonsiliasiBahanBelumSeimbangException extends DomainException
{
    /** @param array<int,string> $rincian */
    public function __construct(array $rincian)
    {
        parent::__construct('Batch belum bisa diselesaikan, rekonsiliasi bahan belum seimbang. '.implode('; ', $rincian).'.');
    }
}
