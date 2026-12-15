{{-- Method Alpine untuk PO impor; disisipkan ke dalam objek poForm. Rumus sama dengan PurchasingController::terapkanHargaImpor. --}}
isImpor() {
    return (this.suppliersList || []).some(s => String(s.id) === String(this.supplierId) && s.kategori === 'impor');
},

qtyBeliRow(row) {
    return parseFloat(row.qty_satuan_beli) || parseFloat(row.qty) || 0;
},

usdAktif(row) {
    return this.isImpor() && (parseFloat(row.usd) || 0) > 0;
},

totalUsd(row) {
    return Math.round(this.qtyBeliRow(row) * (parseFloat(row.usd) || 0) * 100) / 100;
},

keRupiah(usd) {
    const nilai = (parseFloat(usd) || 0) * (parseFloat(this.kursUsd) || 0);
    // Sama dengan PurchasingImporService: bulatkan ke sen dulu, lalu setengah menjauhi nol.
    return Math.sign(nilai) * Math.round(Math.round(Math.abs(nilai) * 100) / 100);
},

terapkanUsd(row) {
    if (!this.isImpor()) return;

    const rupiah = this.keRupiah(this.qtyBeliRow(row) * (parseFloat(row.usd) || 0));
    if (row.harga === rupiah) return;

    row.harga = rupiah;
    this.$nextTick(() => this.sinkronBiayaImpor());
},

subtotalUsd() {
    return Math.round(this.rows.reduce((total, row) => total + this.totalUsd(row), 0) * 100) / 100;
},

grandTotalUsd() {
    return this.subtotalUsd() - (parseFloat(this.diskonUsd) || 0) + (parseFloat(this.ppnUsd) || 0)
        + (parseFloat(this.ongkirUsd) || 0) + (parseFloat(this.adjUsd) || 0);
},

// Biaya global PO impor: diisi USD (nominal atau persen), disimpan ke state Rupiah yang dipakai HPP.
sinkronBiayaImpor() {
    if (!this.isImpor()) return;

    const persen = (dasar, nilai) => Math.round(dasar * (parseFloat(nilai) || 0)) / 100;
    const set = (kunci, nilai) => { if (this[kunci] !== nilai) this[kunci] = nilai; };
    const subtotal = this.subtotalUsd();

    if (this.headerDiskonMode === 'persen') set('diskonUsd', persen(subtotal, this.headerDiskonVal));
    if (this.headerPpnMode === 'persen') set('ppnUsd', persen(Math.max(0, subtotal - (parseFloat(this.diskonUsd) || 0)), this.headerPpnVal));

    set('headerDiskon', this.keRupiah(this.diskonUsd));
    set('headerPpn', this.keRupiah(this.ppnUsd));
    set('headerOngkir', this.keRupiah(this.ongkirUsd));
    set('headerAdj', this.keRupiah(this.adjUsd));
},

// Jadwal termin mengikuti mata uang PO: USD untuk impor, Rupiah untuk lokal.
targetTermin() {
    return this.isImpor() ? Math.round(this.grandTotalUsd() * 100) / 100 : this.grandTotal();
},

selisihTermin() {
    const selisih = this.targetTermin() - this.totalTermins();
    return this.isImpor() ? Math.round(selisih * 100) / 100 : selisih;
},

uangTermin(nilai) {
    return this.isImpor()
        ? '$' + (Number(nilai) || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
        : 'Rp ' + this.formatThousand(nilai);
},
