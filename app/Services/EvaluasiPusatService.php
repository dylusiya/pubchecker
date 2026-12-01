<?php

namespace App\Services;

use App\Models\KriteriaPemeriksaan;
use Illuminate\Support\Collection;

/**
 * Evaluasi pasca rilis dari BPS pusat (teks bernomor yang disalin dari sel Excel) → temuan per kriteria.
 *
 * pecah():     teks → poin temuan. "1." "2." = poin utama; "a." "b." di dalamnya = poin sendiri dengan kalimat
 *              pembuka poin utamanya sebagai konteks (mis. "Pada halaman katalog: …"). Kutip ganda Excel ("" → ") dirapikan.
 * cocokkan():  tiap poin diberi kandidat kriteria terdekat (kata & frasa yang sama dengan nama/deskripsi kriteria,
 *              ditambah petunjuk bagian publikasi: "halaman katalog", "Tabel", "Lampiran", …). Hanya usulan:
 *              petugas memastikan/mengganti kriterianya sebelum diterapkan di panel tinjauan.
 */
class EvaluasiPusatService
{
    /** Kata umum yang tidak membedakan kriteria. */
    private const STOP = ['pada', 'dan', 'yang', 'di', 'ke', 'dari', 'untuk', 'dengan', 'harus', 'sebaiknya', 'perlu',
        'tidak', 'ada', 'seharusnya', 'menggunakan', 'gunakan', 'adalah', 'atau', 'jika', 'bila', 'ini', 'itu', 'juga',
        'seperti', 'yaitu', 'yakni', 'agar', 'supaya', 'dapat', 'bisa', 'akan', 'sudah', 'belum', 'masih', 'oleh', 'dalam',
        'secara', 'hanya', 'saja', 'lain', 'lainnya', 'bagian', 'karena', 'apakah', 'atas', 'para', 'serta', 'tersebut',
        'mohon', 'tolong', 'agar', 'mulai', 'setelah', 'sebelum', 'antara', 'benar', 'yg', 'dgn', 'utk', 'tsb', 'hal',
        'the', 'of', 'and', 'perbaiki', 'tambahkan', 'diperbaiki', 'ditambahkan', 'contoh', 'misal', 'mis', 'kurang',
        'boleh', 'diperbolehkan', 'wajib', 'menjadi', 'jadi', 'sama', 'berbeda', 'beda', 'seluruh', 'semua', 'setiap'];

    /** Ejaan lain → satu bentuk. */
    private const SINONIM = ['cover' => 'kover', 'sampul' => 'kover', 'halaman' => 'halaman', 'hlm' => 'halaman',
        'no' => 'nomor', 'nomer' => 'nomor', 'pustaka' => 'pustaka', 'referensi' => 'pustaka', 'catalogue' => 'katalog',
        'italic' => 'miring', 'bold' => 'tebal', 'website' => 'website', 'web' => 'website', 'situs' => 'website',
        'a4' => 'ukuran', 'b5' => 'ukuran', 'title' => 'judul'];

    /** "halaman <bagian>": penunjuk bagian saja, tidak dipakai sebagai kata kunci. */
    private const FRASA_BAGIAN = '/\bhalaman\s+(judul(\s+utama)?|kover(\s+(depan|belakang))?|cover(\s+(depan|belakang))?|katalog|tim\s+penyusun|kata\s+(pengantar|sambutan)|abstraksi|daftar\s+\w+|lampiran|glosarium|indeks|penjelasan\s+\w+|pembatas\s+bab)\b/iu';

    /** Petunjuk bagian publikasi → nomor kategori kriteria (awalan "18.Tabel"). Yang lebih spesifik di atas. */
    private const BAGIAN = [
        '/kover\s+belakang|cover\s+belakang/u'                     => [24],
        '/halaman\s+judul(\s+utama)?/u'                            => [2],
        '/daftar\s+isi/u'                                          => [8],
        '/daftar\s+tabel/u'                                        => [9],
        '/daftar\s+gambar|daftar\s+grafik/u'                       => [10],
        '/daftar\s+lampiran/u'                                     => [11],
        '/daftar\s+pustaka|referensi/u'                            => [20],
        '/daftar\s+istilah|glosarium/u'                            => [22],
        '/(?<!daftar\s)\bkover\b|(?<!daftar\s)\bcover\b|sampul/u'  => [1],
        '/katalog/u'                                               => [3],
        '/tim\s+penyusun/u'                                        => [4],
        '/kata\s+sambutan/u'                                       => [5],
        '/kata\s+pengantar/u'                                      => [6],
        '/abstraksi|abstrak/u'                                     => [7],
        '/penjelasan\s+umum/u'                                     => [12],
        '/penjelasan\s+teknis/u'                                   => [13],
        '/pembatas\s+bab/u'                                        => [14],
        '/infografis/u'                                            => [15],
        '/running\s+title/u'                                       => [17],
        '/(?<!daftar\s)\btabel\b/u'                                => [18],
        '/(?<!daftar\s)\b(gambar|grafik|peta)\b/u'                 => [19],
        '/\bindeks\b/u'                                            => [21],
        '/(?<!daftar\s)\blampiran\b/u'                             => [23],
    ];

    /**
     * @return array<int, array{no: string, teks: string, konteks: ?string, keterangan: string}>
     */
    public function pecah(string $teks): array
    {
        $teks = $this->rapikanTempelan($teks);
        $baris = preg_split('/\R/u', $teks);

        $poin = [];   // [{no, teks, sub: [{no, teks}]}]
        $kini = null; // indeks poin utama
        $sub  = null; // indeks sub-poin pada poin utama
        foreach ($baris as $b) {
            $b = trim($b);
            if ($b === '') continue;
            if (preg_match('/^(\d{1,3})\s*[.)]\s*(.*)$/u', $b, $m)) {
                $poin[] = ['no' => $m[1], 'teks' => $m[2], 'sub' => []];
                $kini = count($poin) - 1;
                $sub = null;
            } elseif ($kini !== null && preg_match('/^([a-z])\s*[.)]\s+(.*)$/u', $b, $m)) {
                $poin[$kini]['sub'][] = ['no' => $poin[$kini]['no'] . $m[1], 'teks' => $m[2]];
                $sub = count($poin[$kini]['sub']) - 1;
            } elseif ($kini === null) {
                // tanpa nomor: tiap baris satu poin
                $poin[] = ['no' => (string) (count($poin) + 1), 'teks' => $b, 'sub' => []];
            } elseif ($sub !== null) {
                $poin[$kini]['sub'][$sub]['teks'] .= ' ' . $b;
            } else {
                $poin[$kini]['teks'] .= ' ' . $b;
            }
        }

        $hasil = [];
        foreach ($poin as $p) {
            $utama = $this->satuSpasi($p['teks']);
            if (!$p['sub']) {
                if ($utama !== '') $hasil[] = ['no' => $p['no'], 'teks' => $utama, 'konteks' => null, 'keterangan' => $utama];
                continue;
            }
            $konteks = rtrim($utama, " :;,.");
            foreach ($p['sub'] as $s) {
                $isi = $this->satuSpasi($s['teks']);
                if ($isi === '') continue;
                $hasil[] = ['no' => $s['no'], 'teks' => $isi, 'konteks' => $konteks !== '' ? $konteks : null,
                    'keterangan' => $konteks !== '' ? "{$konteks}: {$isi}" : $isi];
            }
        }
        return $hasil;
    }

    /**
     * @param  string[]|null $kodeTersedia kriteria di hasil pemeriksaan yang ditinjau (null = kriteria aktif jenis $jenis)
     * @return array<int, array{no: string, teks: string, konteks: ?string, keterangan: string, kode: ?string, yakin: string, kandidat: array}>
     */
    public function cocokkan(array $poin, ?array $kodeTersedia, string $jenis = KriteriaPemeriksaan::JENIS_BUKU): array
    {
        // bobot kata dihitung dari semua kriteria jenis ini (supaya tidak berubah-ubah menurut daftar yang tersedia);
        // kandidat dibatasi ke kriteria hasil pemeriksaan yang ditinjau
        $kriteria = $this->kriteria($kodeTersedia, $jenis);
        $boleh = $kodeTersedia ? array_flip($kodeTersedia) : null;
        if ($kriteria->isEmpty() || ($boleh && !$kriteria->contains(fn($k) => isset($boleh[$k->kode])))) {
            return array_map(fn($p) => $p + ['kode' => null, 'yakin' => 'rendah', 'kandidat' => []], $poin);
        }

        // indeks kata kriteria: nama (bobot 3), kategori (2), deskripsi (1); frasa dua kata ikut dihitung
        $dok = $kriteria->map(function ($k) {
            [$nama, $isi] = array_pad(explode(' — ', (string) $k->deskripsi, 2), 2, '');
            $bobot = [];
            foreach ([[$isi, 1], [preg_replace('/^\d+\./', '', (string) $k->kategori), 2], [$nama, 3]] as [$teks, $w]) {
                foreach ($this->istilah($teks) as $t) $bobot[$t] = max($bobot[$t] ?? 0, $w);
            }
            return ['kode' => $k->kode, 'kategori' => $k->kategori, 'nama' => trim($nama), 'bagian' => (int) $k->kategori,
                'bobot' => $bobot, 'panjang' => count($bobot)];
        })->values();

        $n = $dok->count();
        $df = [];
        foreach ($dok as $d) foreach (array_keys($d['bobot']) as $t) $df[$t] = ($df[$t] ?? 0) + 1;
        $idf = fn($t) => log(1 + $n / ($df[$t] ?? $n));

        return array_map(function ($p) use ($dok, $idf, $boleh) {
            // "halaman katalog", "halaman Lampiran", … hanya menunjuk bagian (sudah dihitung lewat bonus kategori);
            // bila ikut jadi kata kunci, kriteria yang kebetulan bernama "… Halaman Lampiran" menang
            $teks = preg_replace(self::FRASA_BAGIAN, ' ', ($p['konteks'] ? $p['konteks'] . ' ' : '') . $p['teks']);
            $kata = $this->istilah($teks);
            // petunjuk bagian dari poin itu sendiri lebih kuat daripada dari kalimat pembukanya
            $bagianPoin = $this->bagian($p['teks']);
            $bagianKonteks = $p['konteks'] ? $this->bagian($p['konteks']) : [];

            $skor = $dok->map(function ($d) use ($kata, $idf, $bagianPoin, $bagianKonteks) {
                $s = 0.0;
                foreach ($kata as $t) {
                    if (isset($d['bobot'][$t])) $s += $idf($t) * $d['bobot'][$t] * (str_contains($t, ' ') ? 2 : 1);
                }
                $s /= 1 + 0.015 * $d['panjang']; // deskripsi panjang tidak otomatis menang
                if (in_array($d['bagian'], $bagianPoin, true)) $s *= 1.6;
                elseif (in_array($d['bagian'], $bagianKonteks, true)) $s *= 1.35;
                return ['kode' => $d['kode'], 'kategori' => $d['kategori'], 'nama' => $d['nama'], 'skor' => round($s, 2)];
            })->filter(fn($k) => $k['skor'] > 0)->sortByDesc('skor')->values();

            $terbaik = $skor->first()['skor'] ?? 0; // dari semua kriteria, termasuk yang tidak ada di hasil ini
            $top = ($boleh ? $skor->filter(fn($k) => isset($boleh[$k['kode']]))->values() : $skor)->take(6)->all();
            $a = $top[0]['skor'] ?? 0;
            $b = $top[1]['skor'] ?? 0;
            // skala skor (uji contoh evaluasi): kriteria yang tepat ±50–180, kebetulan sama kata ±10–30.
            // Kandidat jauh di bawah kriteria terbaik (yang tidak ada di hasil ini) → tidak yakin.
            $yakin = match (true) {
                $a < 30 || $a < $terbaik * 0.6 => 'rendah',
                $a >= 50 && $a >= $b * 1.15    => 'tinggi',
                default                        => 'sedang',
            };
            return $p + ['kode' => $yakin !== 'rendah' ? ($top[0]['kode'] ?? null) : null, 'yakin' => $yakin, 'kandidat' => $top];
        }, $poin);
    }

    private function kriteria(?array $kode, string $jenis): Collection
    {
        $aktif = KriteriaPemeriksaan::aktif($jenis)->get(['kode', 'kategori', 'deskripsi']);
        // kriteria hasil pemeriksaan yang sudah tidak aktif / jenis lain tetap bisa dipilih
        $lain = $kode ? KriteriaPemeriksaan::whereIn('kode', array_diff($kode, $aktif->pluck('kode')->all()))
            ->get(['kode', 'kategori', 'deskripsi']) : collect();
        return $aktif->concat($lain)->values();
    }

    /** Nomor kategori yang disebut di teks (mis. "pada halaman katalog" → [3]). */
    private function bagian(string $teks): array
    {
        $teks = mb_strtolower($teks);
        $hasil = [];
        foreach (self::BAGIAN as $pola => $no) {
            if (preg_match($pola, $teks)) array_push($hasil, ...$no);
        }
        return array_values(array_unique($hasil));
    }

    /** Kata dasar penting + frasa dua kata berurutan. */
    private function istilah(string $teks): array
    {
        $teks = mb_strtolower($teks);
        $teks = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $teks);
        $kata = [];
        foreach (preg_split('/\s+/u', $teks, -1, PREG_SPLIT_NO_EMPTY) as $k) {
            $k = self::SINONIM[$k] ?? $k;
            if (in_array($k, self::STOP, true) || mb_strlen($k) < 2 || preg_match('/^\d+$/', $k)) continue;
            $kata[] = $this->dasar($k);
        }
        $hasil = $kata;
        for ($i = 0; $i + 1 < count($kata); $i++) $hasil[] = $kata[$i] . ' ' . $kata[$i + 1];
        return array_values(array_unique($hasil));
    }

    /** Pemotong imbuhan sederhana (cukup konsisten di kedua sisi, bukan stemmer lengkap). */
    private function dasar(string $k): string
    {
        foreach (['nya', 'kan', 'an', 'i'] as $akhir) {
            if (mb_strlen($k) > 5 + mb_strlen($akhir) - 1 && str_ends_with($k, $akhir)) { $k = mb_substr($k, 0, -mb_strlen($akhir)); break; }
        }
        foreach (['peng', 'peny', 'pen', 'pem', 'per', 'pe', 'meng', 'meny', 'men', 'mem', 'me', 'ber', 'ter', 'di', 'ke'] as $awal) {
            if (mb_strlen($k) >= mb_strlen($awal) + 4 && str_starts_with($k, $awal)) { $k = mb_substr($k, mb_strlen($awal)); break; }
        }
        return $k;
    }

    /**
     * Tempelan dari Excel: sel berisi baris baru dibungkus kutip ganda dan kutip di dalamnya digandakan;
     * beberapa sel dipisah tab. Isi semua sel digabung per baris.
     */
    private function rapikanTempelan(string $teks): string
    {
        $teks = str_replace(["\r\n", "\r"], "\n", trim($teks));
        if (!str_contains($teks, "\t") && !str_starts_with($teks, '"')) return $teks;

        $sel = [];
        $buf = '';
        $kutip = false;
        $len = strlen($teks);
        for ($i = 0; $i < $len; $i++) {
            $c = $teks[$i];
            if ($kutip) {
                if ($c === '"' && ($teks[$i + 1] ?? '') === '"') { $buf .= '"'; $i++; }
                elseif ($c === '"') $kutip = false;
                else $buf .= $c;
            } elseif ($c === '"' && trim($buf) === '') {
                $kutip = true;
                $buf = '';
            } elseif ($c === "\t" || $c === "\n") {
                $sel[] = $buf;
                $buf = '';
            } else {
                $buf .= $c;
            }
        }
        $sel[] = $buf;
        return implode("\n", array_filter(array_map('trim', $sel), fn($s) => $s !== ''));
    }

    private function satuSpasi(string $s): string
    {
        return trim(preg_replace('/\s+/u', ' ', $s));
    }
}
