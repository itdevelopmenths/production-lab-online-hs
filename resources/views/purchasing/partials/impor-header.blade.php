{{-- Data PO impor. Input dimatikan untuk supplier lokal agar tidak ikut terkirim.
     $card mengikuti section lain di halaman pemanggil (create memakai kartu, edit tidak). --}}
<div x-show="isImpor()" x-cloak>
    <x-form-section :card="$card ?? false" title="Data PO Impor" :cols="3">
        <x-form-field label="Kurs USD (Rp per 1 USD)" name="kurs_valas" help="Harga Rupiah dihitung dari harga USD x kurs ini">
            <x-input type="number" name="kurs_valas" variant="seamless" min="0" step="0.01" x-model="kursValas" x-bind:disabled="!isImpor()" placeholder="misal: 16250" />
        </x-form-field>
    </x-form-section>
</div>
