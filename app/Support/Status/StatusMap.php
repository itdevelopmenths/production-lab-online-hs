<?php

namespace App\Support\Status;

/**
 * Satu-satunya aturan status → label + urgensi. Status baru cukup ditambah di PETA;
 * perender (StatusBadge) tidak perlu diubah.
 */
class StatusMap
{
    private const PETA = [
        'po' => [
            'draft' => ['Draft', StatusTone::Idle],
            'diajukan' => ['Approval', StatusTone::Waiting],
            'disetujui' => ['Disetujui', StatusTone::Active],
            'berjalan' => ['Berjalan', StatusTone::Active],
            'dikirim_ke_gudang' => ['Dikirim', StatusTone::Active],
            'diterima' => ['Diterima', StatusTone::Done],
            'selesai' => ['Selesai', StatusTone::Done],
            'dibatalkan' => ['Batal', StatusTone::Idle],
            'revisi' => ['Revisi', StatusTone::Waiting],
        ],
        'bayar' => [
            'belum_lunas' => ['Belum lunas', StatusTone::Waiting],
            'belum_dibayar' => ['Belum lunas', StatusTone::Waiting],
            'parsial' => ['Parsial', StatusTone::Waiting],
            'overdue' => ['Overdue', StatusTone::Urgent],
            'lunas' => ['Lunas', StatusTone::Done],
            'batal' => ['Batal', StatusTone::Idle],
        ],
        'revisi' => [
            'menunggu' => ['Approval', StatusTone::Waiting],
            'disetujui' => ['Disetujui', StatusTone::Done],
            'ditolak' => ['Ditolak', StatusTone::Bad],
            'dibatalkan' => ['Batal', StatusTone::Idle],
        ],
        'request' => [
            'draft' => ['Draft', StatusTone::Idle],
            'diajukan' => ['Diajukan', StatusTone::Waiting],
            'disetujui' => ['Disetujui', StatusTone::Active],
            'diproses' => ['Diproses', StatusTone::Active],
            'selesai' => ['Selesai', StatusTone::Done],
            'ditolak' => ['Ditolak', StatusTone::Bad],
            'dibatalkan' => ['Batal', StatusTone::Idle],
        ],
        'batch' => [
            'rencana' => ['Rencana', StatusTone::Waiting],
            'release' => ['Release', StatusTone::Active],
            'selesai' => ['Selesai', StatusTone::Done],
            'dibatalkan' => ['Batal', StatusTone::Idle],
        ],
        'alokasi' => [
            'aktif' => ['Aktif', StatusTone::Active],
            'dilepas' => ['Dilepas', StatusTone::Done],
            'dibatalkan' => ['Batal', StatusTone::Idle],
        ],
        'transfer' => [
            'draft' => ['Draft', StatusTone::Idle],
            'dikirim' => ['Dikirim', StatusTone::Active],
            'selesai' => ['Selesai', StatusTone::Done],
            'dibatalkan' => ['Batal', StatusTone::Idle],
        ],
        'picking' => [
            'draft' => ['Draft', StatusTone::Idle],
            'siap_ambil' => ['Siap ambil', StatusTone::Waiting],
            'selesai' => ['Selesai', StatusTone::Done],
            'dibatalkan' => ['Batal', StatusTone::Idle],
        ],
        'analisa' => [
            'order' => ['Order', StatusTone::Urgent],
            'po' => ['Order', StatusTone::Urgent],
            'tidak' => ['Aman', StatusTone::Done],
            'aman' => ['Aman', StatusTone::Done],
        ],
        'stok' => [
            'perlu_order' => ['Order', StatusTone::Urgent],
            'aman' => ['Aman', StatusTone::Done],
        ],
        'hpp' => [
            'estimasi' => ['Estimasi', StatusTone::Waiting],
            'biaya_kurang' => ['Biaya kurang', StatusTone::Bad],
        ],
        'master' => [
            'aktif' => ['Aktif', StatusTone::Done],
            'nonaktif' => ['Nonaktif', StatusTone::Idle],
            'belum_aktif' => ['Belum aktif', StatusTone::Idle],
            'terisi' => ['Terisi', StatusTone::Idle],
            'kosong' => ['Kosong', StatusTone::Idle],
            'tanpa_supplier' => ['0 Supplier', StatusTone::Waiting],
        ],
    ];

    /** @return array{label: string, tone: StatusTone} */
    public static function get(string $domain, ?string $value): array
    {
        if ($value === null || $value === '') {
            return ['label' => '—', 'tone' => StatusTone::Idle];
        }

        [$label, $tone] = self::PETA[$domain][$value]
            ?? [ucfirst(str_replace('_', ' ', $value)), StatusTone::Idle];

        return ['label' => $label, 'tone' => $tone];
    }

    /** Peta satu domain untuk dikirim ke JavaScript. @return array<string, array{label: string, tone: string}> */
    public static function domain(string $domain): array
    {
        return array_map(
            fn (array $baris) => ['label' => $baris[0], 'tone' => $baris[1]->value],
            self::PETA[$domain] ?? []
        );
    }
}
