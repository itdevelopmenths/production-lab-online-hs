<?php

namespace App\Support\Status;

/** Tingkat urgensi status. Warna tiap tingkat ada di kelas `.st--*` (resources/css/app.css). */
enum StatusTone: string
{
    case Urgent = 'urgent';
    case Bad = 'bad';
    case Waiting = 'waiting';
    case Active = 'active';
    case Done = 'done';
    case Idle = 'idle';

    /** Adapter untuk varian lama yang dipakai antrean dashboard. */
    public static function fromVariant(?string $varian): self
    {
        return match ($varian) {
            'danger' => self::Urgent,
            'bad' => self::Bad,
            'warning' => self::Waiting,
            'primary', 'info' => self::Active,
            'success' => self::Done,
            default => self::Idle,
        };
    }
}
