{{-- Method Alpine untuk PO impor; disisipkan ke dalam objek poForm. Rumus sama dengan PurchasingController::terapkanHargaImpor. --}}
petaSimbol: @js(\App\Support\MataUang::peta()),

simbol() {
    return this.petaSimbol[this.mataUang] || this.petaSimbol.USD;
},

// Kurs mata uang lama tidak boleh terpakai; angka yang sudah diketik tidak dikonversi.
gantiMataUang() {
    this.kursValas = '';
},

uangValas(nilai) {
    return this.simbol() + (Number(nilai) || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
},

// Baris ringkasan: PO impor memakai nilai mata uang PO, PO lokal tetap Rupiah.
ringkas(rupiah, valas, tanda = '') {
    return tanda + (this.isImpor()
        ? this.uangValas(Math.abs(parseFloat(valas) || 0))
        : 'Rp ' + this.formatThousand(Math.abs(rupiah)));
},

// HPP tetap Rupiah; ini pratinjaunya dalam mata uang PO. Format sama dengan PurchaseOrder::pratinjauHpp().
pratinjauHppValas(row) {
    const kurs = parseFloat(this.kursValas) || 0;
    const nilai = this.isImpor() && kurs > 0 ? this.calculateRowHpp(row) / kurs : 0;

    return nilai > 0
        ? this.simbol() + nilai.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 4 })
        : '';
},

isImpor() {
    return (this.suppliersList || []).some(s => String(s.id) === String(this.supplierId) && s.kategori === 'impor');
},

totalValas(row) {
    return Math.round((parseFloat(row.valas) || 0) * 100) / 100;
},

keRupiah(valas) {
    const nilai = (parseFloat(valas) || 0) * (parseFloat(this.kursValas) || 0);
    // Sama dengan PurchasingImporService: bulatkan ke sen dulu, lalu setengah menjauhi nol.
    return Math.sign(nilai) * Math.round(Math.round(Math.abs(nilai) * 100) / 100);
},

terapkanValas(row) {
    if (!this.isImpor()) return;

    const rupiah = this.keRupiah(this.totalValas(row));
    if (row.harga === rupiah) return;

    row.harga = rupiah;
    this.$nextTick(() => this.sinkronBiayaImpor());
},

subtotalValas() {
    return Math.round(this.rows.reduce((total, row) => total + this.totalValas(row), 0) * 100) / 100;
},

grandTotalValas() {
    return this.subtotalValas() - (parseFloat(this.diskonValas) || 0) + (parseFloat(this.ppnValas) || 0)
        + (parseFloat(this.ongkirValas) || 0) + (parseFloat(this.adjValas) || 0);
},

// Biaya global PO impor: diisi dalam mata uang PO (nominal atau persen), disimpan ke state Rupiah yang dipakai HPP.
sinkronBiayaImpor() {
    if (!this.isImpor()) return;

    const persen = (dasar, nilai) => Math.round(dasar * (parseFloat(nilai) || 0)) / 100;
    const set = (kunci, nilai) => { if (this[kunci] !== nilai) this[kunci] = nilai; };
    const subtotal = this.subtotalValas();

    if (this.headerDiskonMode === 'persen') set('diskonValas', persen(subtotal, this.headerDiskonVal));
    if (this.headerPpnMode === 'persen') set('ppnValas', persen(Math.max(0, subtotal - (parseFloat(this.diskonValas) || 0)), this.headerPpnVal));

    set('headerDiskon', this.keRupiah(this.diskonValas));
    set('headerPpn', this.keRupiah(this.ppnValas));
    set('headerOngkir', this.keRupiah(this.ongkirValas));
    set('headerAdj', this.keRupiah(this.adjValas));
},

// Jadwal termin mengikuti mata uang PO: mata uang PO untuk impor, Rupiah untuk lokal.
targetTermin() {
    return this.isImpor() ? Math.round(this.grandTotalValas() * 100) / 100 : this.grandTotal();
},

selisihTermin() {
    const selisih = this.targetTermin() - this.totalTermins();
    return this.isImpor() ? Math.round(selisih * 100) / 100 : selisih;
},

uangTermin(nilai) {
    return this.isImpor() ? this.uangValas(nilai) : 'Rp ' + this.formatThousand(nilai);
},
