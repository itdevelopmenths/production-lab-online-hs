<?php

namespace App\Services\Purchasing;

use App\Models\Payment;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderTermin;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PurchasingPaymentService
{
    /**
     * Catat pembayaran baru dengan validasi integritas finansial ketat.
     *
     * @param  array{
     *     skema: string,
     *     tanggal_bayar: string,
     *     nominal: float|int,
     *     bukti_file?: string|null,
     *     termin_id?: string|null
     * }  $data
     *
     * @throws ValidationException
     */
    public function recordPayment(PurchaseOrder $po, array $data): Payment
    {
        $nominal = round((float) ($data['nominal'] ?? 0), 2);
        $skema = $data['skema'] ?? 'termin';

        return DB::transaction(function () use ($po, $data, $nominal, $skema) {
            $lockedPo = PurchaseOrder::lockForUpdate()->findOrFail($po->id);

            if ($lockedPo->isCancelled()) {
                throw ValidationException::withMessages([
                    'status' => 'Purchase Order yang sudah dibatalkan tidak dapat menerima pembayaran.',
                ]);
            }

            if (! $lockedPo->isApprovedForPayment()) {
                throw ValidationException::withMessages([
                    'status' => 'Pembayaran belum dapat dicatat. PO harus disetujui Manager (Tahap 2 selesai) terlebih dahulu.',
                ]);
            }

            if ($lockedPo->hasPendingRevision()) {
                throw ValidationException::withMessages([
                    'revisi' => 'Pembayaran dikunci karena masih ada usulan revisi harga atau komitmen yang menunggu keputusan Manager.',
                ]);
            }

            if (! empty($data['termin_id'])) {
                $targetTermin = $lockedPo->termins()->where('id', $data['termin_id'])->first();
                if (! $targetTermin) {
                    throw ValidationException::withMessages([
                        'termin_id' => 'Termin pembayaran tidak valid atau bukan milik Purchase Order ini.',
                    ]);
                }

                // Termin wajib dibayar berurutan: termin sebelumnya harus lunas lebih dulu.
                $terminBelumLunas = $lockedPo->termins()
                    ->where('termin_ke', '<', $targetTermin->termin_ke)
                    ->orderBy('termin_ke')
                    ->get()
                    ->first(fn ($t) => $this->terminMasihBerutang($t));
                if ($terminBelumLunas) {
                    throw ValidationException::withMessages([
                        'termin_id' => "Termin {$targetTermin->termin_ke} belum dapat dibayar. Lunasi Termin {$terminBelumLunas->termin_ke} terlebih dahulu.",
                    ]);
                }
            }

            $valas = null;
            $kurs = null;

            if ($lockedPo->hitungDalamValas()) {
                // PO impor: dibayar dalam mata uang PO dengan kurs bayar sendiri; lunas ditentukan dalam mata uang itu.
                [$nominal, $valas, $kurs] = $this->nominalDalamValas($lockedPo, $data, $skema);
            } else {
                $totalNilai = round($lockedPo->totalNilai(), 2);
                $totalDibayar = round((float) $lockedPo->payments()->sum('nominal'), 2);
                $sisaTagihan = round(max(0, $totalNilai - $totalDibayar), 2);

                if ($sisaTagihan <= 0) {
                    throw ValidationException::withMessages([
                        'nominal' => 'Purchase Order ini sudah lunas atau tidak memiliki sisa tagihan.',
                    ]);
                }

                if ($nominal <= 0) {
                    throw ValidationException::withMessages([
                        'nominal' => 'Nominal pembayaran harus lebih besar dari Rp 0.',
                    ]);
                }

                // Validasi 1: Cegah pembayaran melebihi sisa tagihan (Overpayment)
                if ($nominal > $sisaTagihan) {
                    throw ValidationException::withMessages([
                        'nominal' => sprintf(
                            'Nominal pembayaran (%s) melebihi sisa tagihan PO (%s). Kelebihan bayar tidak diperbolehkan.',
                            'Rp '.number_format($nominal, 0, ',', '.'),
                            'Rp '.number_format($sisaTagihan, 0, ',', '.')
                        ),
                    ]);
                }

                // Validasi 2: Cegah pembayaran kurang pada skema Pelunasan / Tunai
                if (in_array($skema, ['pelunasan', 'cash'], true) && $nominal < $sisaTagihan) {
                    throw ValidationException::withMessages([
                        'nominal' => sprintf(
                            "Skema '%s' harus melunasi sisa tagihan tepat sebesar %s. Jika ingin mencicil sebagian, pilih skema 'Tempo' atau 'Termin'.",
                            $skema === 'cash' ? 'Tunai (Cash / Transfer Penuh)' : 'Pelunasan Penuh',
                            'Rp '.number_format($sisaTagihan, 0, ',', '.')
                        ),
                    ]);
                }
            }

            $payment = $lockedPo->payments()->create([
                'skema' => $skema,
                'tanggal_bayar' => $data['tanggal_bayar'],
                'nominal' => $nominal,
                'nominal_valas' => $valas,
                'kurs_valas' => $kurs,
                'bukti_file' => $data['bukti_file'] ?? null,
            ]);

            // Alokasikan ke termin jika ada
            $this->allocatePaymentToTermins($lockedPo, $nominal, $data['termin_id'] ?? null, $valas, $kurs);

            // Refresh status pembayaran PO secara otoritatif
            $lockedPo->refreshStatusPembayaran();
            $lockedPo->save();

            $po->forceFill($lockedPo->getAttributes());
            $po->unsetRelation('payments');
            $po->unsetRelation('termins');
            $po->unsetRelation('revisis');

            return $payment;
        });
    }

    /**
     * Pembayaran PO impor: nominal mata uang PO + kurs bayar. Rupiah aktual = nominal x kurs bayar.
     *
     * @return array{0: float, 1: float, 2: float} [nominal Rupiah, nominal mata uang PO, kurs bayar]
     */
    private function nominalDalamValas(PurchaseOrder $po, array $data, string $skema): array
    {
        $kurs = round((float) ($data['kurs_valas'] ?? 0), 2);
        if ($kurs <= 0) {
            throw ValidationException::withMessages([
                'kurs_valas' => 'Kurs bayar wajib diisi dan lebih dari 0 untuk PO impor.',
            ]);
        }

        $sisa = $po->sisaValas();
        if ($sisa <= 0.001) {
            throw ValidationException::withMessages([
                'nominal' => 'Purchase Order ini sudah lunas atau tidak memiliki sisa tagihan.',
            ]);
        }

        $valas = round((float) ($data['nominal_valas'] ?? 0), 2);
        if ($valas <= 0) {
            throw ValidationException::withMessages([
                'nominal' => 'Nominal pembayaran ('.$po->mataUang()->value.') wajib diisi untuk PO impor.',
            ]);
        }

        if ($valas > $sisa + 0.001) {
            throw ValidationException::withMessages([
                'nominal' => sprintf(
                    'Nominal pembayaran (%s) melebihi sisa tagihan PO (%s). Kelebihan bayar tidak diperbolehkan.',
                    $po->mataUang()->format($valas),
                    $po->mataUang()->format($sisa)
                ),
            ]);
        }

        if (in_array($skema, ['pelunasan', 'cash'], true) && $valas < $sisa - 0.001) {
            throw ValidationException::withMessages([
                'nominal' => sprintf(
                    "Skema '%s' harus melunasi sisa tagihan tepat sebesar %s. Jika ingin mencicil sebagian, pilih skema 'Tempo' atau 'Termin'.",
                    $skema === 'cash' ? 'Tunai (Cash / Transfer Penuh)' : 'Pelunasan Penuh',
                    $po->mataUang()->format($sisa)
                ),
            ]);
        }

        return [PurchasingImporService::keRupiah($valas, $kurs), $valas, $kurs];
    }

    private function terminMasihBerutang(PurchaseOrderTermin $termin): bool
    {
        return $termin->nominal_valas !== null
            ? $termin->sisaValas() > 0.001
            : $termin->sisaNominal() > 0.0001;
    }

    /**
     * Alokasikan nominal pembayaran ke termin-termin tagihan.
     */
    public function allocatePaymentToTermins(PurchaseOrder $po, float $nominal, ?string $targetTerminId = null, ?float $valas = null, ?float $kurs = null): void
    {
        if ($valas !== null && $kurs !== null) {
            $this->allocateValasToTermins($po, $valas, $kurs, $targetTerminId);

            return;
        }

        $remainingToAllocate = $nominal;

        if ($targetTerminId) {
            $termin = $po->termins()->find($targetTerminId);
            if ($termin) {
                $deficit = $termin->sisaNominal();
                $alloc = min($remainingToAllocate, $deficit);
                $termin->nominal_dibayar = round((float) $termin->nominal_dibayar + $alloc, 2);
                $termin->updateStatusAutomatically();
                $termin->save();
                $remainingToAllocate -= $alloc;
            }
        }

        if ($remainingToAllocate > 0) {
            $unpaidTermins = $po->termins()
                ->where('status', '!=', 'lunas')
                ->orderBy('termin_ke')
                ->get();

            foreach ($unpaidTermins as $term) {
                if ($remainingToAllocate <= 0) {
                    break;
                }

                $deficit = $term->sisaNominal();
                if ($deficit <= 0) {
                    continue;
                }

                $alloc = min($remainingToAllocate, $deficit);
                $term->nominal_dibayar = round((float) $term->nominal_dibayar + $alloc, 2);
                $term->updateStatusAutomatically();
                $term->save();

                $remainingToAllocate -= $alloc;
            }
        }
    }

    /** Alokasi valas ke termin: termin target dulu, sisanya berurutan. Rupiah termin bertambah sesuai kurs bayar. */
    private function allocateValasToTermins(PurchaseOrder $po, float $valas, float $kurs, ?string $targetTerminId): void
    {
        $sisa = $valas;
        $termins = $po->termins()->where('status', '!=', 'lunas')->orderBy('termin_ke')->get();

        if ($targetTerminId) {
            $termins = $termins->sortBy(fn ($t) => $t->id === $targetTerminId ? 0 : 1)->values();
        }

        foreach ($termins as $termin) {
            if ($sisa <= 0.001) {
                break;
            }

            $alokasi = min($sisa, $termin->sisaValas());
            if ($alokasi <= 0) {
                continue;
            }

            $termin->nominal_dibayar_valas = round((float) $termin->nominal_dibayar_valas + $alokasi, 2);
            $termin->nominal_dibayar = round((float) $termin->nominal_dibayar + PurchasingImporService::keRupiah($alokasi, $kurs), 2);
            $termin->updateStatusAutomatically();
            $termin->save();
            $sisa = round($sisa - $alokasi, 2);
        }
    }

    /**
     * Pastikan akumulasi jadwal termin sama persis dengan Grand Total PO.
     * Termin yang melebihi (atau kurang dari) total tagihan membuat AP tidak
     * konsisten: sisa tagihan PO dan sisa per termin tidak akan pernah cocok.
     *
     * @param  array<int, array{nominal_tagihan?: float|int|string|null}>  $terminsData
     *
     * @throws ValidationException
     */
    public function assertTerminsMatchGrandTotal(array $terminsData, float $grandTotal): void
    {
        $totalTermin = round(collect($terminsData)
            ->sum(fn ($row) => round((float) ($row['nominal_tagihan'] ?? 0), 2)), 2);
        $grandTotal = round($grandTotal, 2);

        // Toleransi Rp 1 untuk pembulatan pembagian persentase.
        if (abs($totalTermin - $grandTotal) <= 1) {
            return;
        }

        $arah = $totalTermin > $grandTotal ? 'melebihi' : 'kurang dari';

        throw ValidationException::withMessages([
            'termins' => sprintf(
                'Akumulasi jadwal termin (Rp %s) %s Grand Total PO (Rp %s). Selisih Rp %s — sesuaikan nominal termin agar totalnya sama dengan Grand Total.',
                number_format($totalTermin, 0, ',', '.'),
                $arah,
                number_format($grandTotal, 0, ',', '.'),
                number_format(abs($totalTermin - $grandTotal), 0, ',', '.')
            ),
        ]);
    }

    /**
     * Buat jadwal termin untuk Purchase Order.
     *
     * @param  array<int, array{
     *     termin_ke?: int,
     *     tanggal_tempo: string,
     *     nominal_tagihan: float|int,
     *     keterangan?: string|null
     * }>  $terminsData
     */
    public function createTerminsForPo(PurchaseOrder $po, array $terminsData): void
    {
        if (empty($terminsData)) {
            return;
        }

        $po->termins()->delete();

        foreach ($terminsData as $index => $row) {
            $terminKe = (int) ($row['termin_ke'] ?? ($index + 1));
            $tagihan = round((float) ($row['nominal_tagihan'] ?? 0), 2);
            $tempo = $row['tanggal_tempo'];

            if ($tagihan <= 0) {
                continue;
            }

            PurchaseOrderTermin::create([
                'po_id' => $po->id,
                'termin_ke' => $terminKe,
                'tanggal_tempo' => $tempo,
                'nominal_tagihan' => $tagihan,
                'nominal_valas' => $row['nominal_valas'] ?? null,
                'nominal_dibayar' => 0,
                'status' => 'belum_lunas',
                'keterangan' => $row['keterangan'] ?? "Termin {$terminKe}",
            ]);
        }
    }

    /**
     * Periksa dan perbarui status overdue untuk seluruh termin dan PO aktif.
     */
    public function refreshAllOverdueStatuses(): int
    {
        $overdueCount = 0;
        $poIds = collect();

        // 1. Perbarui status termin yang jatuh tempo sebelum hari ini (kecuali PO dibatalkan)
        $termins = PurchaseOrderTermin::where('status', '!=', 'lunas')
            ->whereDate('tanggal_tempo', '<', now()->toDateString())
            ->whereHas('purchaseOrder', fn ($q) => $q->where('status', '!=', 'dibatalkan'))
            ->get();

        foreach ($termins as $termin) {
            $termin->updateStatusAutomatically();
            $termin->save();
            $poIds->push($termin->po_id);
            $overdueCount++;
        }

        // 2. Kumpulkan PO tempo yang memiliki ETA lewat hari ini dan belum lunas (kecuali PO dibatalkan)
        $posTempo = PurchaseOrder::whereNotIn('status_pembayaran', ['lunas', 'batal'])
            ->where('status', '!=', 'dibatalkan')
            ->whereNotNull('eta')
            ->whereDate('eta', '<', now()->toDateString())
            ->pluck('id');

        foreach ($posTempo as $id) {
            $poIds->push($id);
        }

        // 3. Sinkronkan status pembayaran di purchase_orders
        foreach ($poIds->unique() as $poId) {
            $po = PurchaseOrder::find($poId);
            if ($po && ! $po->isCancelled() && ! $po->isLunas()) {
                $po->refreshStatusPembayaran();
                $po->save();
            }
        }

        return $overdueCount;
    }
}
