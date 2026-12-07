@php($perusahaan = config('dokumen.perusahaan'))
<table style="border-bottom: 1.5px solid #000000;">
    <tr>
        <td style="width: 70px; padding-bottom: 6px; vertical-align: middle;">
            <img src="{{ public_path($perusahaan['logo']) }}" height="55" alt="">
        </td>
        <td class="tengah" style="padding-bottom: 6px; font-family: 'Times', serif; font-size: 8.5pt;">
            <div style="font-size: 15pt; font-weight: bold;">{{ $perusahaan['nama'] }}</div>
            <div>{{ $perusahaan['alamat_kop'] }}</div>
            <div>Kode Pos {{ $perusahaan['kode_pos'] }}</div>
            <div>Email : {{ $perusahaan['email'] }} &nbsp; Telp : {{ $perusahaan['telepon_kop'] }}</div>
        </td>
        {{-- Kolom penyeimbang agar teks kop tetap di tengah halaman. --}}
        <td style="width: 70px;"></td>
    </tr>
</table>
