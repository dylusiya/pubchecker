/**
 * EvaluasiPusat — tempel evaluasi pasca rilis dari BPS pusat langsung dari daftar Pasca Rilis (tanpa meninjau PDF).
 * Markup: partials/evaluasi-pusat-modal.blade.php. Server: EvaluasiPusatController (cocokkan, simpan).
 *
 *   EvaluasiPusat.init({ csrf, onSimpan?: (balasan, pub) => … });
 *   EvaluasiPusat.buka({ pub_id, title, pdf, domain, issn, rl_date, jenis? });
 * Dipakai daftar Pasca Rilis (bps-import) & detail publikasi (bps-detail).
 */
const EvaluasiPusat = (() => {
    const LAIN = '__lain', ABAIKAN = '__abaikan';
    const YAKIN = { tinggi: ['bg-green-lt', 'cocok'], sedang: ['bg-yellow-lt', 'mungkin'], rendah: ['bg-secondary-lt', 'tidak yakin'] };
    let csrf = '';
    let onSimpan = null; // dipanggil setelah tersimpan (r: balasan server, pub) — mis. detail publikasi memuat ulang riwayat SIPOTRET
    let pub = null;      // publikasi yang sedang diisi
    let poin = [];       // [{no, teks, konteks, keterangan, kandidat, yakin, pilih}]
    let kriteria = [];   // semua kriteria aktif jenis ini [{kode, kategori, nama}]
    let jenis = 'buku';  // jenis hasil cocokkan (buku/buklet)

    const $ = id => document.getElementById(id);
    const modal = () => $('modalEvaluasiPusat');
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    function init(opts = {}) {
        csrf = opts.csrf || document.querySelector('meta[name=csrf-token]')?.content || '';
        onSimpan = typeof opts.onSimpan === 'function' ? opts.onSimpan : null;
        if (!modal()) return;
        $('epCocokkan').addEventListener('click', cocokkan);
        $('epSimpan').addEventListener('click', simpan);
        $('epKembali').addEventListener('click', () => langkah(1));
        $('epTabel').addEventListener('change', e => {
            const s = e.target.closest('[data-ep-kode]');
            if (s) { poin[+s.dataset.epKode].pilih = s.value; ringkas(); }
        });
        $('epTabel').addEventListener('input', e => {
            const t = e.target.closest('[data-ep-ket]');
            if (t) poin[+t.dataset.epKet].keterangan = t.value;
        });
        if (!modal().dataset.sipotret) { $('epKirim').checked = false; $('epKirimWrap').hidden = true; }
    }

    function buka(p) {
        if (!modal()) return;
        if (!pub || String(pub.pub_id) !== String(p.pub_id)) { poin = []; $('epTeks').value = ''; }
        pub = p;
        // jenis yang dipilih di halaman (buku/buklet/otomatis) ikut terbawa
        const j = p.jenis ?? document.getElementById('jenisPublikasi')?.value;
        if (j && [...$('epJenis').options].some(o => o.value === j)) $('epJenis').value = j;
        $('epJudul').textContent = p.title || '';
        $('epJudul').title = p.title || '';
        langkah(poin.length ? 2 : 1);
        bootstrap.Modal.getOrCreateInstance(modal()).show();
        if (!poin.length) setTimeout(() => $('epTeks').focus(), 300);
    }

    function langkah(n) {
        [1, 2, 3].forEach(i => { $('epLangkah' + i).hidden = i !== n; });
        $('epCocokkan').hidden = n !== 1;
        $('epSimpan').hidden = n !== 2;
        $('epKembali').hidden = n !== 2;
        $('epTutup').textContent = n === 3 ? 'Tutup' : 'Batal';
        pesan(null);
    }

    function pesan(cls, teks) {
        const b = $('epPesan');
        b.hidden = !cls;
        if (cls) { b.className = `alert ${cls} py-2 small mt-2 mb-0`; b.textContent = teks; }
    }

    async function kirimJson(url, body) {
        const res = await fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify(body),
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok) {
            const err = data.errors ? Object.values(data.errors).flat()[0] : null;
            throw new Error(err || data.message || data.error || `Server membalas ${res.status}`);
        }
        return data;
    }

    async function cocokkan() {
        const teks = $('epTeks').value.trim();
        if (!teks) { pesan('alert-warning', 'Tempel dulu teks evaluasinya.'); return; }
        const btn = $('epCocokkan');
        btn.disabled = true;
        try {
            const data = await kirimJson(modal().dataset.cocokkanUrl, { teks, jenis: $('epJenis').value, judul: pub.title });
            jenis = data.jenis;
            kriteria = data.kriteria || [];
            poin = data.poin.map(p => ({ ...p, pilih: p.kode || LAIN }));
            render();
            langkah(2);
        } catch (e) {
            pesan('alert-danger', 'Gagal mencocokkan: ' + e.message);
        } finally {
            btn.disabled = false;
        }
    }

    /** Pilihan selain kriteria (paling atas di pemilih kriteria). */
    const KHUSUS = [
        { v: LAIN, t: '➕ Item lainnya (catatan tambahan)' },
        { v: ABAIKAN, t: '✕ Abaikan poin ini' },
    ];

    function render() {
        // daftar semua kriteria disimpan sekali; tiap baris hanya membawa kode usulannya (PilihCari.htmlKriteria)
        PilihCari.daftarKriteria('ep', kriteria);
        $('epTabel').innerHTML = `
            <p class="small text-secondary mb-2">Pastikan kriteria tiap poin (jenis <strong>${esc(jenis)}</strong>). Kriteria yang dipilih
                disimpan <strong>Tidak Sesuai</strong> dengan keterangan di sampingnya; poin tanpa kriteria bisa dijadikan
                <strong>item lainnya</strong>. Kriteria lain disimpan Skip (bisa ditinjau lengkap nanti dari Riwayat).</p>
            <div class="table-responsive"><table class="table table-sm table-vcenter mb-0">
                <thead><tr><th style="width:3rem">No</th><th>Keterangan (bisa diedit)</th><th style="width:38%">Kriteria</th></tr></thead>
                <tbody>${poin.map((p, i) => {
                    const [cls, lbl] = YAKIN[p.yakin] || YAKIN.rendah;
                    return `<tr>
                        <td class="fw-semibold align-top">${esc(p.no)}</td>
                        <td class="align-top"><textarea class="form-control form-control-sm" rows="2" data-ep-ket="${i}">${esc(p.keterangan)}</textarea></td>
                        <td class="align-top">
                            ${PilihCari.htmlKriteria(`data-ep-kode="${i}"`, 'ep', p.kandidat.map(k => k.kode), p.pilih, KHUSUS)}
                            <div class="small mt-1"><span class="badge ${cls}">${lbl}</span></div>
                        </td></tr>`;
                }).join('')}</tbody></table></div>`;
        ringkas();
    }

    function ringkas() {
        const nK = new Set(poin.filter(p => !p.pilih.startsWith('__')).map(p => p.pilih)).size;
        const nL = poin.filter(p => p.pilih === LAIN).length;
        $('epSimpan').querySelector('span').textContent = `Simpan: ${nK} kriteria Tidak Sesuai${nL ? ` + ${nL} item lainnya` : ''}`;
    }

    /** Nama item lainnya: kalimat pembuka poin (mis. "Halaman Lampiran") atau awal poinnya. */
    const namaItem = p => (p.konteks || p.teks).replace(/^pada\s+/i, '').replace(/^./, s => s.toUpperCase()).slice(0, 120);

    async function simpan() {
        const dipakai = poin.filter(p => p.pilih !== ABAIKAN && (p.keterangan || '').trim());
        const body = {
            pub: { pub_id: String(pub.pub_id), title: pub.title, pdf: pub.pdf, domain: String(pub.domain || pub._domain || ''),
                   issn: pub.issn || null, rl_date: pub.rl_date || null },
            jenis,
            bulan: +$('epBulan').value,
            tahun: +$('epTahun').value,
            kirim: $('epKirim').checked,
            kriteria: dipakai.filter(p => p.pilih !== LAIN).map(p => ({ kode: p.pilih, keterangan: p.keterangan.trim() })),
            lainnya: dipakai.filter(p => p.pilih === LAIN).map(p => ({ item: namaItem(p), keterangan: p.keterangan.trim() })),
        };
        if (!body.kriteria.length && !body.lainnya.length) { pesan('alert-warning', 'Semua poin diabaikan, tidak ada yang disimpan.'); return; }
        const periode = $('epBulan').selectedOptions[0].textContent + ' ' + body.tahun;
        if (body.kirim && typeof Dialog !== 'undefined' && !(await Dialog.confirm(
            `${body.kriteria.length} kriteria Tidak Sesuai dan ${body.lainnya.length} item lainnya dikirim ke SIPOTRET periode ${periode}.`,
            { title: 'Simpan & kirim ke SIPOTRET?', okText: 'Simpan & kirim' }))) return;

        const btn = $('epSimpan');
        btn.disabled = true;
        try {
            const r = await kirimJson(modal().dataset.simpanUrl, body);
            const k = r.kirim;
            $('epLangkah3').innerHTML = `
                <div class="alert alert-success mb-2"><i class="ti ti-circle-check me-1"></i>
                    Tersimpan: ${r.kriteria} kriteria Tidak Sesuai${r.lainnya ? ` + ${r.lainnya} item lainnya` : ''}.</div>
                ${!k ? `<div class="alert alert-secondary mb-2">Belum dikirim ke SIPOTRET. Kirim dari Riwayat bila sudah siap.</div>`
                    : k.ok ? `<div class="alert alert-success mb-2"><i class="ti ti-send me-1"></i>Terkirim ke SIPOTRET ${esc(periode)}:
                        ${k.ditambah} catatan baru${k.sama ? `, ${k.sama} sudah ada` : ''}${k.beda ? `, ${k.beda} sudah ada dengan keterangan berbeda (tidak diubah)` : ''}.</div>`
                    : `<div class="alert alert-danger mb-2">Tersimpan di pubchecker, tetapi gagal dikirim ke SIPOTRET: ${esc(k.error)}.
                        Kirim ulang dari Riwayat.</div>`}
                <div class="d-flex gap-2">
                    <a href="${esc(r.riwayat)}" class="btn btn-sm"><i class="ti ti-history me-1"></i>Buka di Riwayat</a>
                    <a href="${esc(r.tinjau)}" class="btn btn-sm btn-outline-primary"><i class="ti ti-clipboard-check me-1"></i>Tinjau lengkap dengan PDF</a>
                </div>`;
            poin = [];
            $('epTeks').value = '';
            langkah(3);
            // halaman pemakai menyegarkan datanya (mis. riwayat SIPOTRET di detail publikasi); gagalnya tidak mengganggu modal
            try { await onSimpan?.(r, pub); } catch (err) { console.warn('EvaluasiPusat onSimpan gagal', err); }
        } catch (e) {
            pesan('alert-danger', 'Gagal menyimpan: ' + e.message);
        } finally {
            btn.disabled = false;
        }
    }

    return { init, buka };
})();
