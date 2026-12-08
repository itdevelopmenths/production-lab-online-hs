<?php

namespace App\Services\Lokasi;

/** Pembaca CSV untuk file hasil simpan Excel: pemisah `,` atau `;`, boleh diawali BOM. */
class BacaCsv
{
    /** @return array<int, array<string, string>> nomor baris di file => [header huruf kecil => nilai] */
    public static function baris(string $path): array
    {
        $isi = preg_replace('/^\xEF\xBB\xBF/', '', (string) file_get_contents($path));

        $handle = fopen('php://temp', 'r+');
        fwrite($handle, $isi);
        rewind($handle);

        $judul = strtok($isi, "\r\n") ?: '';
        $pemisah = substr_count($judul, ';') > substr_count($judul, ',') ? ';' : ',';

        $header = null;
        $baris = [];

        for ($nomor = 1; ($kolom = fgetcsv($handle, null, $pemisah, '"', '')) !== false; $nomor++) {
            $kolom = array_map(fn ($nilai) => trim((string) $nilai), $kolom);

            if ($header === null) {
                $header = array_map('mb_strtolower', $kolom);

                continue;
            }

            if (implode('', $kolom) === '') {
                continue;
            }

            $data = [];
            foreach ($header as $i => $nama) {
                if ($nama !== '') {
                    $data[$nama] = $kolom[$i] ?? '';
                }
            }
            $baris[$nomor] = $data;
        }

        fclose($handle);

        return $baris;
    }
}
