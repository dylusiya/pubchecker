/**
 * PilihCari — pilihan yang bisa dicari.
 *
 * 1. Tom Select (aset lokal: public/assets/vendors/tom-select, partials/tom-select.blade.php) untuk daftar pendek:
 *    <select data-cari> dipasang otomatis saat halaman dimuat (partials/combo.blade.php: PJK, ISSN, katalog);
 *    select yang dibuat belakangan: PilihCari.pasang(elemenInduk). Atribut: data-placeholder, data-kosong.
 *
 * 2. Pemilih kriteria (tabel Tempel evaluasi pusat), ringan seperti "Cari kriteria" di panel tinjauan: hasil baru
 *    digambar saat mengetik (maks. 40) dan tiap hasil menampilkan kode · kategori + deskripsi lengkap.
 *      PilihCari.daftarKriteria('nama', [{ kode, kategori, nama, isi }])   // sekali per tabel
 *      PilihCari.htmlKriteria(attrs, 'nama', usulan[kode], nilai, khusus[{ v, t }])
 *    Nilai ada di <input type="hidden" {attrs}>; saat dipilih memicu "change" yang bubbling (seperti select biasa).
 */
const PilihCari = (() => {
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    // ── 1. Tom Select ─────────────────────────────────────────
    function pengaturan(el) {
        const plugins = {};
        if (el.dataset.kosong) plugins.clear_button = { title: el.dataset.kosong };
        return {
            plugins,
            create: false,               // harus dari daftar
            maxOptions: null,
            searchField: ['text'],       // semua kata harus cocok, urutan bebas
            dropdownParent: 'body',      // tidak terpotong tabel / modal yang bisa digulir
            placeholder: el.dataset.placeholder || 'Ketik untuk mencari…',
            allowEmptyOption: false,
            render: { no_results: () => '<div class="no-results small text-secondary">Tidak ada yang cocok</div>' },
        };
    }

    /** Pasang Tom Select ke semua select[data-cari] di dalam root yang belum terpasang. */
    function pasang(root = document) {
        if (typeof TomSelect === 'undefined') return;
        root.querySelectorAll('select[data-cari]:not(.tomselected)').forEach(el => new TomSelect(el, pengaturan(el)));
    }

    // ── 2. Pemilih kriteria ───────────────────────────────────
    const DAFTAR = new Map();   // nama daftar → { list: [...], perKode: Map }
    const MAKS = 40;
    const sorot = (teks, kata) => {
        const s = esc(teks);
        const pola = kata.map(k => esc(k).replace(/[.*+?^${}()|[\]\\]/g, '\\$&')).filter(Boolean);
        return pola.length ? s.replace(new RegExp(`(${pola.join('|')})`, 'gi'), '<mark class="p-0">$1</mark>') : s;
    };

    function daftarKriteria(nama, list) {
        const isi = list.map((k, i) => ({ ...k, _i: i, _nama: `${k.kode} ${k.nama}`.toLowerCase(),
            _cari: `${k.kode} ${k.kategori} ${k.nama} ${k.isi || ''}`.toLowerCase() }));
        DAFTAR.set(nama, { list: isi, perKode: new Map(isi.map(k => [k.kode, k])) });
    }

    /** Isi kotak pilihan: kriteria terpilih (kode · nama, kategori, deskripsi) atau pilihan khusus. */
    function tampilan(daftar, khusus, nilai) {
        const k = DAFTAR.get(daftar)?.perKode.get(nilai);
        if (k) return `<div class="fw-semibold"><span class="font-monospace">${esc(k.kode)}</span> · ${esc(k.nama)}</div>
            <div class="text-secondary">${esc(k.kategori)}</div>
            ${k.isi ? `<div class="text-secondary text-wrap">${esc(k.isi)}</div>` : ''}`;
        const s = khusus.find(x => x.v === nilai);
        return s ? `<div class="fw-semibold">${esc(s.t)}</div>` : '<div class="text-secondary">Pilih kriteria…</div>';
    }

    function htmlKriteria(attrs, daftar, usulan, nilai, khusus = []) {
        return `<div class="pk" data-pk-daftar="${esc(daftar)}" data-pk-usulan="${esc((usulan || []).join(','))}"
                     data-pk-khusus="${esc(JSON.stringify(khusus))}">
            <input type="hidden" ${attrs} value="${esc(nilai ?? '')}">
            <button type="button" class="form-control form-control-sm text-start h-auto small pk-tampil" title="Klik untuk mengganti / mencari kriteria">
                ${tampilan(daftar, khusus, nilai)}
            </button>
            <div class="pk-panel border rounded mt-1 p-1 bg-body" hidden>
                <input type="search" class="form-control form-control-sm pk-cari mb-1" autocomplete="off"
                       placeholder="Cari kode, kategori, atau kata di deskripsi…">
                <div class="pk-list list-group list-group-flush overflow-auto" style="max-height:300px;"></div>
            </div>
        </div>`;
    }

    const khususDari = box => { try { return JSON.parse(box.dataset.pkKhusus || '[]'); } catch { return []; } };

    function barisKriteria(k, kata, aktif) {
        return `<button type="button" class="list-group-item list-group-item-action py-2 small ${aktif ? 'active' : ''}" data-pk-v="${esc(k.kode)}">
            <div><span class="font-monospace text-secondary">${sorot(k.kode, kata)}</span> · <span class="text-secondary">${sorot(k.kategori, kata)}</span></div>
            <div class="fw-semibold">${sorot(k.nama, kata)}</div>
            ${k.isi ? `<div class="text-wrap text-break text-secondary">${sorot(k.isi, kata)}</div>` : ''}
        </button>`;
    }

    function render(box) {
        const d = DAFTAR.get(box.dataset.pkDaftar);
        const list = box.querySelector('.pk-list');
        const nilai = box.querySelector('input[type=hidden]').value;
        const kata = box.querySelector('.pk-cari').value.trim().toLowerCase().split(/\s+/).filter(Boolean);
        const judul = t => `<div class="list-group-item py-1 px-2 small fw-semibold text-secondary bg-light">${t}</div>`;
        let html;
        if (!kata.length) {
            // tanpa kata kunci: pilihan khusus + usulan saja (cepat); kriteria lain lewat pencarian
            const usul = (box.dataset.pkUsulan || '').split(',').filter(Boolean).map(v => d?.perKode.get(v)).filter(Boolean);
            html = khususDari(box).map(s => `<button type="button" class="list-group-item list-group-item-action py-2 small ${s.v === nilai ? 'active' : ''}" data-pk-v="${esc(s.v)}">${esc(s.t)}</button>`).join('')
                + (usul.length ? judul('Usulan') + usul.map(k => barisKriteria(k, [], k.kode === nilai)).join('') : '')
                + `<div class="list-group-item small text-secondary">Ketik untuk mencari di ${d?.list.length ?? 0} kriteria.</div>`;
        } else {
            // yang kode/namanya memuat semua kata di atas (mis. "nomor kolom" → P-261 Penomoran Nomor Kolom), lalu sebagian,
            // lalu yang hanya cocok di kategori/deskripsi; sisanya menurut urutan kriteria
            const skor = k => kata.filter(w => k._nama.includes(w)).length;
            const hasil = (d?.list || []).filter(k => kata.every(w => k._cari.includes(w)))
                .map(k => [skor(k), k]).sort((a, b) => b[0] - a[0] || a[1]._i - b[1]._i).map(([, k]) => k);
            html = hasil.length
                ? hasil.slice(0, MAKS).map(k => barisKriteria(k, kata, k.kode === nilai)).join('')
                  + (hasil.length > MAKS ? `<div class="list-group-item small text-secondary">… ${hasil.length - MAKS} lainnya, perjelas kata kunci</div>` : '')
                : '<div class="list-group-item small text-secondary">Tidak ada kriteria yang cocok.</div>';
        }
        list.innerHTML = html;
        box._sorot = -1;
    }

    function buka(box) {
        document.querySelectorAll('.pk-panel:not([hidden])').forEach(p => { if (p.closest('.pk') !== box) p.hidden = true; });
        const panel = box.querySelector('.pk-panel');
        panel.hidden = false;
        const cari = box.querySelector('.pk-cari');
        cari.value = '';
        render(box);
        cari.focus();
    }

    function tutup(box) { box.querySelector('.pk-panel').hidden = true; }

    function pilih(box, v) {
        const hidden = box.querySelector('input[type=hidden]');
        hidden.value = v;
        box.querySelector('.pk-tampil').innerHTML = tampilan(box.dataset.pkDaftar, khususDari(box), v);
        tutup(box);
        hidden.dispatchEvent(new Event('change', { bubbles: true }));
    }

    function geser(box, n) {
        const b = [...box.querySelectorAll('[data-pk-v]')];
        if (!b.length) return;
        box._sorot = Math.max(0, Math.min(b.length - 1, (box._sorot ?? -1) + n));
        b.forEach((x, i) => x.classList.toggle('bg-azure-lt', i === box._sorot));
        b[box._sorot].scrollIntoView({ block: 'nearest' });
    }

    let tunda = null;
    document.addEventListener('click', e => {
        const tampil = e.target.closest('.pk-tampil');
        if (tampil) { const box = tampil.closest('.pk'); box.querySelector('.pk-panel').hidden ? buka(box) : tutup(box); return; }
        const opsi = e.target.closest('.pk [data-pk-v]');
        if (opsi) { pilih(opsi.closest('.pk'), opsi.dataset.pkV); return; }
        if (!e.target.closest('.pk')) document.querySelectorAll('.pk-panel:not([hidden])').forEach(p => { p.hidden = true; });
    });
    document.addEventListener('input', e => {
        const cari = e.target.closest('.pk-cari');
        if (!cari) return;
        clearTimeout(tunda);
        tunda = setTimeout(() => { tunda = null; render(cari.closest('.pk')); }, 80);
    });
    document.addEventListener('keydown', e => {
        const cari = e.target.closest('.pk-cari');
        if (!cari) return;
        const box = cari.closest('.pk');
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); geser(box, e.key === 'ArrowDown' ? 1 : -1); }
        else if (e.key === 'Enter') {
            e.preventDefault();
            // ketikan terakhir belum diproses (jeda 80 ms) → gambar dulu, lalu ambil hasil pertama
            if (tunda) { clearTimeout(tunda); tunda = null; render(box); }
            const b = box.querySelectorAll('[data-pk-v]')[Math.max(0, box._sorot ?? 0)];
            if (b) pilih(box, b.dataset.pkV);
        } else if (e.key === 'Escape') {
            e.preventDefault(); e.stopPropagation(); // jangan ikut menutup modal
            tutup(box); box.querySelector('.pk-tampil').focus();
        }
    }, true);

    document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', () => pasang()) : pasang();

    return { pasang, daftarKriteria, htmlKriteria };
})();
