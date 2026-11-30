<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KriteriaPemeriksaan extends Model
{
    protected $table = 'kriteria_pemeriksaan';

    protected $fillable = [
        'kode', 'kategori', 'deskripsi',
        'tipe_cek', 'parameter', 'target',
        'status_gagal', 'pesan_ok', 'pesan_gagal',
        'aktif', 'urutan', 'jenis',
    ];

    /** Jenis publikasi: tiap kriteria hanya dipakai untuk satu jenis. */
    public const JENIS_BUKU   = 'buku';
    public const JENIS_BUKLET = 'buklet';
    public const JENIS = [self::JENIS_BUKU => 'Buku', self::JENIS_BUKLET => 'Buklet'];

    protected $casts = [
        'parameter' => 'array',
        'aktif'     => 'boolean',
    ];

    // ── Scopes ────────────────────────────────────────────────
    /** Kriteria aktif untuk satu jenis publikasi (bawaan buku). */
    public function scopeAktif($q, ?string $jenis = self::JENIS_BUKU)
    {
        $q->where('aktif', true)->orderBy('urutan');
        if (static::punyaKolomJenis()) {
            $q->where('jenis', static::normalJenis($jenis));
        } elseif (static::normalJenis($jenis) === self::JENIS_BUKLET) {
            $q->whereRaw('1 = 0'); // migrasi kriteria buklet belum dijalankan
        }
        return $q;
    }

    /** Kolom jenis sudah ada (migrasi 2026_11_30_090000 sudah dijalankan). */
    public static function punyaKolomJenis(): bool
    {
        static $ada = null;
        return $ada ??= \Illuminate\Support\Facades\Schema::hasColumn('kriteria_pemeriksaan', 'jenis');
    }

    public static function normalJenis(?string $jenis): string
    {
        return isset(self::JENIS[$jenis ?? '']) ? $jenis : self::JENIS_BUKU;
    }

    /**
     * Jenis publikasi yang dipilih petugas; 'otomatis'/kosong → ditebak dari judul / nama file
     * (memuat kata "buklet"/"booklet" → buklet, selain itu buku).
     */
    public static function jenisDari(?string $pilihan, ?string $judul): string
    {
        if (isset(self::JENIS[$pilihan ?? ''])) return $pilihan;
        return preg_match('/(?<!\p{L})b(?:u|oo)klet(?!\p{L})/iu', (string) $judul) ? self::JENIS_BUKLET : self::JENIS_BUKU;
    }

    // ── Helpers ───────────────────────────────────────────────
    public static function tipeOptions(): array
    {
        return [
            'regex'        => 'Regex (cocokkan pola teks)',
            'not_regex'    => 'Not Regex (pola teks TIDAK boleh ditemukan)',
            'contains'     => 'Contains (cari teks tertentu)',
            'not_contains' => 'Not Contains (teks TIDAK boleh ada)',
            'posisi_area'  => 'Posisi Area (cek letak kata di halaman)',
            'min_pages'    => 'Jumlah Halaman (cek min. halaman PDF)',
            'urutan_teks'  => 'Urutan Teks (komponen X harus muncul sebelum komponen Y)',
            'syarat_min'   => 'Syarat Minimal (daftar wajib ada jika item ≥ N buah)',
            'urutan'       => 'Urutan (komponen harus muncul berurutan di halaman)',
            'sama_kover'   => 'Sama dengan Kover (isian harus sama dengan di kover, mis. ISSN)',
            'paritas'      => 'Halaman Ganjil/Genap (bagian dimulai di halaman ganjil/genap)',
            'romawi_genap' => 'Romawi Genap (jumlah halaman romawi di Katalog harus genap)',
            'jumlah_min'   => 'Jumlah Minimal (pola harus ditemukan minimal N kali)',
            'nomor_urut'   => 'Nomor Berurutan (nomor, mis. tabel, berurutan & formatnya konsisten)',
            'bab'          => 'Bab (awal bab di halaman ganjil / nomor bab berurutan)',
            'bulan_rilis'  => 'Bulan Rilis (bulan tanda tangan maks. 1 bulan sebelum rilis, Import BPS)',
            'abjad'        => 'Urut Abjad (entri, mis. daftar pustaka, tersusun menurut abjad)',
            'judul_kover'  => 'Judul seperti Kover (judul & tahun judul sama dengan kover)',
            'sama_api'     => 'Sama dengan Web API (ISSN / nomor katalog / nomor publikasi sama dengan website BPS, Import BPS)',
            'rata_angka'   => 'Perataan Angka Tabel (angka rata kanan & di tengah kolom, diukur dari posisi teks PDF)',
            'nomor_halaman'  => 'Nomor Halaman Berurutan (nomor romawi & arab tanpa loncat/ganda, dari footer/header)',
            'running_title'  => 'Running Title (ada di halaman arab, tidak di romawi, ganjil = judul bab, genap = judul buku)',
            'daftar_halaman' => 'Daftar ↔ Halaman (entri daftar isi/tabel/gambar ada di halaman yang disebut, judul sama)',
            'font_bps'       => 'Huruf Nama BPS (nama BPS penerbit Arial Bold Italic UPPERCASE)',
            'buklet'         => 'Ketentuan Buklet (jumlah halaman, nomor katalog, tanpa ISSN/romawi, kover, anatomi)',
            'manual'       => 'Manual (selalu PERLU DICEK, dicek manusia)',
        ];
    }

    public static function targetOptions(): array
    {
        return [
            'cover' => 'Halaman 1 (Kover)',
            'page2' => 'Halaman 2',
            'front' => 'Bagian awal (20 halaman pertama)',
            'katalog'        => 'Halaman Katalog (dikenali otomatis)',
            'tim_penyusun'   => 'Halaman Tim Penyusun (dikenali otomatis)',
            'kata_sambutan'   => 'Halaman Kata Sambutan (dikenali otomatis)',
            'kata_pengantar'  => 'Halaman Kata Pengantar (dikenali otomatis)',
            'abstraksi'       => 'Halaman Abstraksi (dikenali otomatis)',
            'daftar_isi'      => 'Halaman Daftar Isi (dikenali otomatis)',
            'daftar_tabel'    => 'Halaman Daftar Tabel (dikenali otomatis)',
            'daftar_gambar'   => 'Halaman Daftar Gambar (dikenali otomatis)',
            'daftar_lampiran' => 'Halaman Daftar Lampiran (dikenali otomatis)',
            'daftar_pustaka'  => 'Halaman Daftar Pustaka (dikenali otomatis)',
            'glosarium'       => 'Halaman Glosarium (dikenali otomatis)',
            'indeks'          => 'Halaman Indeks (dikenali otomatis)',
            'lampiran'        => 'Halaman awal Lampiran (dikenali otomatis)',
            'last'  => 'Halaman terakhir (Kover Belakang)',
            'all'   => 'Semua halaman',
        ];
    }

    public static function areaOptions(): array
    {
        return [
            'top'           => 'Atas (30% teratas)',
            'top_right'     => 'Kanan atas',
            'bottom'        => 'Bawah (40% terbawah)',
            'bottom_left'   => 'Kiri bawah',
            'below_katalog' => 'Di bawah Nomor Katalog',
        ];
    }
}