<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class HasilPemeriksaan extends Model
{
    protected $table      = 'hasil_pemeriksaan';
    public    $timestamps = false; // hanya punya created_at, diisi manual

    /**
     * Disk privat (storage/app) untuk PDF hasil upload — bukan disk "public", supaya file tidak ikut
     * terbuka bila `php artisan storage:link` dijalankan. Disajikan hanya lewat route yang wajib login.
     */
    public const DISK = 'local';

    protected $fillable = [
        'sesi_id',
        'nama_file',
        'ukuran_file',
        'total_halaman',
        'metode_ekstraksi',
        'total_ok',
        'total_perlu_dicek',
        'total_tidak_ada',
        'total_tdk_diperiksa',
        'status_akhir',
        'error_msg',
        'pdf_path',
        'pdf_url',
        'ocr_lines',
        // identitas publikasi BPS (Import API) — kunci pencocokan ke SIPOTRET
        'pub_id_api',
        'pub_domain',
        'pub_issn',
        'pub_tanggal_rilis',
        'sipotret_terkirim_at',
        'sipotret_history_id',
        // periode catatan SIPOTRET yang dipilih petugas sebagai acuan isian awal tinjauan
        'sipotret_acuan_bulan',
        'sipotret_acuan_tahun',
        // periode pemeriksaan SIPOTRET yang dituju (dicatat saat Periksa ditekan)
        'periode_bulan',
        'periode_tahun',
        // versi draf upload PJK di SIPOTRET (transaksi.tr_id) yang diperiksa
        'sipotret_tr_id',
        // jenis publikasi (buku/buklet) = set kriteria yang dipakai
        'jenis_publikasi',
    ];

    /** Kolom jenis_publikasi sudah ada (migrasi 2026_11_30_090000 sudah dijalankan). */
    public static function punyaKolomJenis(): bool
    {
        static $ada = null;
        return $ada ??= \Illuminate\Support\Facades\Schema::hasColumn('hasil_pemeriksaan', 'jenis_publikasi');
    }

    /** Isian kolom jenis_publikasi untuk create/update; kosong bila kolomnya belum ada. */
    public static function isianJenis(string $jenis): array
    {
        return static::punyaKolomJenis() ? ['jenis_publikasi' => $jenis] : [];
    }

    /** Jenis publikasi hasil ini (buku bila kolom belum ada / kosong). */
    public function jenis(): string
    {
        return \App\Models\KriteriaPemeriksaan::normalJenis($this->jenis_publikasi ?? null);
    }

    /** Kolom sipotret_tr_id sudah ada (migrasi 2026_11_19_090000 sudah dijalankan). */
    public static function punyaKolomDraf(): bool
    {
        static $ada = null;
        return $ada ??= \Illuminate\Support\Facades\Schema::hasColumn('hasil_pemeriksaan', 'sipotret_tr_id');
    }

    /** Kolom periode_bulan/periode_tahun sudah ada (migrasi 2026_11_10_110000 sudah dijalankan). */
    public static function punyaKolomPeriode(): bool
    {
        static $ada = null;
        return $ada ??= \Illuminate\Support\Facades\Schema::hasColumn('hasil_pemeriksaan', 'periode_bulan');
    }

    /** Acuan isian awal dari SIPOTRET: ['bulan' => int, 'tahun' => int] atau null bila tidak dipilih. */
    public function acuanSipotret(): ?array
    {
        return $this->sipotret_acuan_bulan && $this->sipotret_acuan_tahun
            ? ['bulan' => (int) $this->sipotret_acuan_bulan, 'tahun' => (int) $this->sipotret_acuan_tahun]
            : null;
    }

    protected $casts = [
        'created_at'           => 'datetime',
        'ocr_lines'            => 'array',
        'pub_tanggal_rilis'    => 'date',
        'sipotret_terkirim_at' => 'datetime',
    ];

    public function sesi()
    {
        return $this->belongsTo(SesiPemeriksaan::class, 'sesi_id');
    }

    public function detail()
    {
        return $this->hasMany(DetailPemeriksaan::class, 'hasil_id');
    }

    /** Temuan petugas di luar daftar kriteria. */
    public function catatanTambahan()
    {
        return $this->hasMany(CatatanTambahan::class, 'hasil_id')->orderBy('id');
    }

    /**
     * Judul publikasi yang mudah dibaca dari nama file
     * (nama file BPS import memakai '_' sebagai pengganti spasi).
     */
    public function getJudulAttribute(): string
    {
        $judul = preg_replace('/\.pdf$/i', '', $this->nama_file);
        return trim(str_replace('_', ' ', $judul));
    }

    /** Sumber PDF: 'BPS' (import web BPS), 'SIPOTRET' (draf upload PJK) atau 'Upload'. */
    public function getSumberAttribute(): ?string
    {
        if ($this->pdf_url)  return 'BPS';
        if ($this->sipotret_tr_id ?? null) return 'SIPOTRET';
        if ($this->pdf_path) return 'Upload';
        return null;
    }

    /**
     * PDF tersedia untuk ditinjau ulang (file upload tersimpan atau URL BPS).
     */
    public function hasPdf(): bool
    {
        return ($this->pdf_path && Storage::disk(self::DISK)->exists($this->pdf_path)) || (bool) $this->pdf_url;
    }

    /** Hasil dari Import API BPS yang identitasnya lengkap, bisa dikirim ke SIPOTRET. */
    public function bisaKirimSipotret(): bool
    {
        return $this->pub_id_api && $this->pub_domain;
    }

    /**
     * Tentukan status_akhir berdasarkan jumlah temuan.
     */
    public static function resolveStatus(int $tidakAda, int $perluDicek): string
    {
        if ($tidakAda > 0)   return 'masalah';
        if ($perluDicek > 0) return 'perlu_dicek';
        return 'ok';
    }

    /**
     * Hitung ulang total status dari detail (dipakai setelah review manual).
     */
    public function recalcFromDetail(): void
    {
        $detail = $this->detail()->get();

        $ok   = $detail->where('status', DetailPemeriksaan::STATUS_OK)->count();
        $warn = $detail->where('status', DetailPemeriksaan::STATUS_PERLU_DICEK)->count();
        // "Tidak Ada" (otomatis) & "Tidak Sesuai" (verifikasi petugas) sama-sama dihitung masalah
        $err  = $detail->whereIn('status', DetailPemeriksaan::STATUS_MASALAH)->count();
        $skip = $detail->where('status', DetailPemeriksaan::STATUS_TIDAK_DIPERIKSA)->count();

        $this->total_ok            = $ok;
        $this->total_perlu_dicek   = $warn;
        $this->total_tidak_ada     = $err;
        $this->total_tdk_diperiksa = $skip;
        $this->status_akhir        = self::resolveStatus($err, $warn);
        $this->save();
    }
}