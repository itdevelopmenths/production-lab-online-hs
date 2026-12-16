{{-- Data PO impor. Input dimatikan untuk supplier lokal agar tidak ikut terkirim.
     $card mengikuti section lain di halaman pemanggil (create memakai kartu, edit tidak). --}}
<div x-show="isImpor()" x-cloak>
    <x-form-section :card="$card ?? false" title="Data PO Impor" :cols="3">
        <x-form-field label="Mata Uang" name="mata_uang" help="Berlaku untuk barang, biaya, termin, dan pembayaran PO ini">
            <select id="mata_uang" name="mata_uang" x-model="mataUang" @change="gantiMataUang()" :disabled="!isImpor()"
                class="w-full bg-transparent border-0 p-0 text-sm text-foreground outline-none focus:ring-0 cursor-pointer">
                @foreach(\App\Support\MataUang::cases() as $pilihan)
                    <option value="{{ $pilihan->value }}">{{ $pilihan->value }} ({{ $pilihan->simbol() }})</option>
                @endforeach
            </select>
        </x-form-field>
        <x-form-field label="Kurs <span x-text='mataUang'></span> (Rp per 1 <span x-text='mataUang'></span>)" name="kurs_valas" help="Nilai Rupiah = nilai dalam mata uang PO x kurs ini">
            <x-input type="number" name="kurs_valas" variant="seamless" min="0" step="0.01" x-model="kursValas" x-bind:disabled="!isImpor()" placeholder="misal: 16250" />
        </x-form-field>
    </x-form-section>
</div>
