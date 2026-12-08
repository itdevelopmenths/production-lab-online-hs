<x-form-section card :cols="1" title="Identitas Lokasi" subtitle="Kode dibentuk otomatis: Rak-Level-Bin">
    <div class="grid grid-cols-3 gap-2.5">
        <x-form-field name="rak" label="Rak" :required="true">
            <x-input name="rak" variant="seamless" x-model="form.rak" placeholder="RB01" maxlength="10" :required="true" />
        </x-form-field>
        <x-form-field name="level" label="Level" :required="true">
            <x-input name="level" variant="seamless" x-model="form.level" placeholder="L01" maxlength="10" :required="true" />
        </x-form-field>
        <x-form-field name="bin" label="Bin" :required="true">
            <x-input name="bin" variant="seamless" x-model="form.bin" placeholder="B01" maxlength="10" :required="true" />
        </x-form-field>
    </div>
    <x-form-field name="tipe" label="Tipe" :required="true">
        <select name="tipe" x-model="form.tipe" class="w-full rounded-lg border border-border bg-white dark:bg-gray-900 px-3 py-2 text-sm">
            <option value="simpan">Simpan</option>
            <option value="karantina">Karantina</option>
        </select>
    </x-form-field>
    <x-form-field name="keterangan" label="Keterangan">
        <x-input name="keterangan" variant="seamless" x-model="form.keterangan" maxlength="255" />
    </x-form-field>
    <label class="flex items-center gap-2 text-sm" x-show="form.url">
        <input type="hidden" name="is_active" value="0">
        <input type="checkbox" name="is_active" value="1" x-model="form.is_active" class="size-4 rounded-[4px]">
        Lokasi aktif
    </label>
</x-form-section>
