{{--
    Pilihan jenis publikasi (menentukan set kriteria). Nilai: otomatis | buku | buklet.
    "Otomatis" = buklet bila judul / nama file memuat kata "buklet"/"booklet", selain itu buku (KriteriaPemeriksaan::jenisDari).
    Variabel: $idJenis (opsional, bawaan "jenisPublikasi"). Dibaca JS lewat document.getElementById(id).value.
    Disembunyikan bila kriteria buklet belum dibuat (migrasi 2026_11_30_090000 belum dijalankan).
--}}
@if(\App\Models\KriteriaPemeriksaan::punyaKolomJenis())
<div class="d-inline-flex align-items-center gap-1">
    <label class="small fw-semibold text-nowrap" for="{{ $idJenis ?? 'jenisPublikasi' }}">Jenis</label>
    <select id="{{ $idJenis ?? 'jenisPublikasi' }}" class="form-select form-select-sm w-auto"
            title="Menentukan kriteria yang dipakai. Otomatis: Buklet bila judul/nama file memuat kata &quot;buklet&quot;, selain itu Buku.">
        <option value="otomatis">Otomatis (dari judul)</option>
        <option value="buku">Buku</option>
        <option value="buklet">Buklet</option>
    </select>
</div>
@endif
