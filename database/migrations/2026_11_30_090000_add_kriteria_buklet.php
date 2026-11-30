<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Kriteria khusus publikasi buklet (Instrumen Pemeriksaan Mandiri Standardisasi Publikasi Buklet, Ketentuan Umum 1–8).
 *   kriteria_pemeriksaan.jenis   — 'buku' (semua kriteria lama) / 'buklet'; satu pemeriksaan hanya memakai kriteria satu jenis
 *   hasil_pemeriksaan.jenis_publikasi — jenis yang dipakai saat diperiksa (scan ulang memakai jenis yang sama)
 *   tipe_cek 'buklet' (parameter cek: maks_halaman, kelipatan, katalog_nopub, tanpa_issn, tanpa_romawi, kover, anatomi,
 *   bebas_paritas) — lihat PdfCheckerService::evalBuklet.
 */
return new class extends Migration
{
    private const TIPE_LAMA = "'regex','not_regex','contains','not_contains','posisi_area','min_pages','manual','urutan','sama_kover','paritas','romawi_genap','jumlah_min','nomor_urut','bab','bulan_rilis','abjad','judul_kover','sama_api','rata_angka','nomor_halaman','running_title','daftar_halaman','font_bps'";
    private const TIPE_BARU = "'regex','not_regex','contains','not_contains','posisi_area','min_pages','manual','urutan','sama_kover','paritas','romawi_genap','jumlah_min','nomor_urut','bab','bulan_rilis','abjad','judul_kover','sama_api','rata_angka','nomor_halaman','running_title','daftar_halaman','font_bps','buklet'";
    private const KATEGORI  = 'Buklet – Ketentuan Umum';

    private function baru(): array
    {
        $k = fn(int $no, string $nama, string $deskripsi, array $param, string $gagal, string $ok, string $salah) => [
            'kode' => sprintf('BKL-%02d', $no), 'kategori' => self::KATEGORI, 'deskripsi' => "{$nama} — {$deskripsi}",
            'tipe_cek' => 'buklet', 'parameter' => json_encode($param), 'target' => 'all', 'status_gagal' => $gagal,
            'pesan_ok' => $ok, 'pesan_gagal' => $salah, 'aktif' => true, 'urutan' => $no * 10, 'jenis' => 'buklet',
            'created_at' => now(), 'updated_at' => now(),
        ];
        return [
            $k(1, 'Jumlah Halaman Maksimal', 'Jumlah halaman maksimal 48 halaman.',
                ['cek' => 'maks_halaman', 'max' => 48], 'TIDAK ADA',
                'Jumlah halaman tidak lebih dari 48', 'Jumlah halaman buklet seharusnya maksimal 48 halaman'),
            $k(2, 'Halaman Kelipatan 4', 'Halaman dibuat bolak-balik dan jumlah halaman merupakan kelipatan 4 (empat).',
                ['cek' => 'kelipatan', 'n' => 4], 'TIDAK ADA',
                'Jumlah halaman kelipatan 4', 'Jumlah halaman buklet seharusnya kelipatan 4'),
            $k(3, 'Nomor Katalog dan Nomor Publikasi', 'Harus diberikan nomor katalog dan nomor publikasi.',
                ['cek' => 'katalog_nopub'], 'TIDAK ADA',
                'Nomor katalog dan nomor publikasi tercantum', 'Buklet seharusnya diberi nomor katalog dan nomor publikasi'),
            $k(4, 'Tanpa ISBN/ISSN', 'Tidak diberikan penomoran ISBN maupun ISSN.',
                ['cek' => 'tanpa_issn'], 'TIDAK ADA',
                'Tidak ada ISBN/ISSN', 'Buklet seharusnya tidak diberi ISBN maupun ISSN'),
            $k(5, 'Tanpa Halaman Romawi', 'Tidak menggunakan halaman romawi, hanya menggunakan halaman arab.',
                ['cek' => 'tanpa_romawi'], 'TIDAK ADA',
                'Hanya memakai nomor halaman arab', 'Buklet seharusnya tidak memakai nomor halaman romawi'),
            $k(6, 'Halaman Dimulai dari Kover', 'Halaman pertama dimulai dari kover depan dan halaman berakhir di kover belakang.',
                ['cek' => 'kover'], 'TIDAK ADA',
                'Nomor halaman dihitung dari kover depan sampai kover belakang', 'Halaman pertama buklet seharusnya kover depan'),
            $k(7, 'Anatomi Buklet', 'Anatomi buklet adalah kover depan, halaman katalog, kata pengantar, daftar isi, halaman isi, dan kover belakang dengan ketentuan mengikuti buku.',
                ['cek' => 'anatomi'], 'TIDAK ADA',
                'Kover depan, Katalog, Kata Pengantar, Daftar Isi, isi, dan kover belakang lengkap dan berurutan',
                'Anatomi buklet seharusnya kover depan, Katalog, Kata Pengantar, Daftar Isi, isi, kover belakang'),
            $k(8, 'Peletakan Halaman Bebas', 'Peletakan halaman katalog, kata pengantar, daftar isi, dan awal bab tidak perlu dimulai dari halaman ganjil.',
                ['cek' => 'bebas_paritas'], 'PERLU DICEK',
                'Halaman katalog, kata pengantar, daftar isi, dan awal bab boleh di halaman genap maupun ganjil', 'Tidak ada'),
        ];
    }

    public function up(): void
    {
        DB::statement("ALTER TABLE kriteria_pemeriksaan ADD COLUMN jenis VARCHAR(10) NOT NULL DEFAULT 'buku' AFTER kode");
        DB::statement('ALTER TABLE kriteria_pemeriksaan ADD INDEX kriteria_pemeriksaan_jenis_index (jenis)');
        DB::statement("ALTER TABLE hasil_pemeriksaan ADD COLUMN jenis_publikasi VARCHAR(10) NOT NULL DEFAULT 'buku' AFTER nama_file");
        DB::statement('ALTER TABLE kriteria_pemeriksaan MODIFY tipe_cek ENUM(' . self::TIPE_BARU . ") NOT NULL DEFAULT 'manual'");
        foreach ($this->baru() as $row) {
            if (!DB::table('kriteria_pemeriksaan')->where('kode', $row['kode'])->exists()) {
                DB::table('kriteria_pemeriksaan')->insert($row);
            }
        }
    }

    public function down(): void
    {
        DB::table('kriteria_pemeriksaan')->where('jenis', 'buklet')->delete();
        DB::statement('ALTER TABLE kriteria_pemeriksaan MODIFY tipe_cek ENUM(' . self::TIPE_LAMA . ") NOT NULL DEFAULT 'manual'");
        DB::statement('ALTER TABLE hasil_pemeriksaan DROP COLUMN jenis_publikasi');
        DB::statement('ALTER TABLE kriteria_pemeriksaan DROP INDEX kriteria_pemeriksaan_jenis_index');
        DB::statement('ALTER TABLE kriteria_pemeriksaan DROP COLUMN jenis');
    }
};
