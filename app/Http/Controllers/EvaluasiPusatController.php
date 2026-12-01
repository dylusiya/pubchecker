<?php

namespace App\Http\Controllers;

use App\Models\CatatanTambahan;
use App\Models\DetailPemeriksaan;
use App\Models\HasilPemeriksaan;
use App\Models\KriteriaPemeriksaan;
use App\Models\PenugasanPemeriksaan;
use App\Models\SesiPemeriksaan;
use App\Services\EvaluasiPusatService;
use App\Services\SipotretService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Evaluasi pasca rilis dari BPS pusat (teks bernomor dari Excel):
 * - cocokkan: usulan kriteria per poin (dipakai panel tinjauan & daftar Pasca Rilis), tidak menyimpan apa pun.
 * - simpan:   dari daftar Pasca Rilis tanpa meninjau PDF: hasil pemeriksaan baru berisi poin evaluasi
 *             (kriteria Tidak Sesuai + item lainnya), opsional langsung dikirim ke SIPOTRET.
 */
class EvaluasiPusatController extends Controller
{
    // ── POST /checker/evaluasi-pusat/cocokkan ─────────────────
    // body: { teks, kode?: [kode kriteria di hasil yang ditinjau], jenis?: buku|buklet|otomatis, judul? }
    public function cocokkan(Request $request, EvaluasiPusatService $evaluasi): JsonResponse
    {
        $data = $request->validate([
            'teks'   => 'required|string|max:30000',
            'kode'   => 'nullable|array|max:2000',
            'kode.*' => 'string|max:50',
            'jenis'  => 'nullable|string|max:20',
            'judul'  => 'nullable|string|max:500',
        ], ['teks.required' => 'Tempel dulu teks evaluasinya.']);

        $poin = $evaluasi->pecah($data['teks']);
        if (!$poin) {
            return response()->json(['message' => 'Tidak ada poin evaluasi yang terbaca dari teks itu.'], 422);
        }
        $jenis = KriteriaPemeriksaan::jenisDari($data['jenis'] ?? null, $data['judul'] ?? null);

        return response()->json([
            'jenis' => $jenis,
            'poin'  => $evaluasi->cocokkan($poin, $data['kode'] ?? null, $jenis),
            // tanpa hasil pemeriksaan (daftar Pasca Rilis): semua kriteria aktif untuk pilihan manual
            'kriteria' => !empty($data['kode']) ? null : KriteriaPemeriksaan::aktif($jenis)->get(['kode', 'kategori', 'deskripsi'])
                ->map(function ($k) {
                    [$nama, $isi] = array_pad(explode(' — ', (string) $k->deskripsi, 2), 2, '');
                    return ['kode' => $k->kode, 'kategori' => $k->kategori, 'nama' => trim($nama), 'isi' => trim($isi)];
                })->values(),
        ]);
    }

    // ── POST /checker/evaluasi-pusat/simpan ───────────────────
    // body: { pub: {pub_id, title, pdf, domain?, issn?, rl_date?}, jenis, bulan, tahun, kirim?,
    //         kriteria: [{kode, keterangan}], lainnya: [{item, keterangan}] }
    public function simpan(Request $request, SipotretService $sipotret): JsonResponse
    {
        $data = $request->validate([
            'pub.pub_id'   => 'required|string|max:100',
            'pub.title'    => 'required|string|max:1000',
            'pub.pdf'      => 'required|url',
            'pub.domain'   => 'nullable|string|max:10',
            'pub.issn'     => 'nullable|string|max:30',
            'pub.rl_date'  => 'nullable|string|max:30',
            'jenis'        => 'required|in:buku,buklet',
            'bulan'        => 'required|integer|between:1,12',
            'tahun'        => 'required|integer|between:2000,2100',
            'kirim'        => 'nullable|boolean',
            'kriteria'              => 'nullable|array|max:500',
            'kriteria.*.kode'       => 'required|string|max:50',
            'kriteria.*.keterangan' => 'required|string|max:2000',
            'lainnya'               => 'nullable|array|max:200',
            'lainnya.*.item'        => 'required|string|max:' . CatatanTambahan::MAX_NAMA,
            'lainnya.*.keterangan'  => 'required|string|max:2000',
        ]);
        if (empty($data['kriteria']) && empty($data['lainnya'])) {
            return response()->json(['message' => 'Tidak ada poin yang diterapkan (semua diabaikan).'], 422);
        }

        $pub = $data['pub'];
        $t = PenugasanPemeriksaan::untuk([$pub['pub_id']])[$pub['pub_id']] ?? null;
        if ($t && !PenugasanPemeriksaan::boleh($request->user(), $pub['pub_id'], $t)) {
            return response()->json(['message' => $t->pesanTolak()], 403);
        }

        // keterangan per kriteria (beberapa poin ke kriteria yang sama digabung)
        $ket = [];
        foreach ($data['kriteria'] ?? [] as $k) {
            $ket[$k['kode']][] = trim($k['keterangan']);
        }
        $kriteria = KriteriaPemeriksaan::aktif($data['jenis'])->get();
        $takAda = array_diff(array_keys($ket), $kriteria->pluck('kode')->all());
        if ($takAda) {
            return response()->json(['message' => 'Kriteria tidak dikenal / tidak aktif: ' . implode(', ', $takAda)], 422);
        }

        $oleh = $request->user()->name;
        $hasil = DB::transaction(function () use ($data, $pub, $ket, $kriteria, $oleh) {
            $sesi = SesiPemeriksaan::create(['dibuat_oleh' => $oleh, 'nama_sesi' => 'Evaluasi pusat']);
            // nama file seperti BpsImportController::sanitizeFilename (judul hasil = nama file tanpa "_")
            $judul = mb_substr(preg_replace('/\s+/', '_', trim(preg_replace('/[^\w\s\-]/u', '', $pub['title']))), 0, 100);
            $hasil = HasilPemeriksaan::create(HasilPemeriksaan::isianJenis($data['jenis']) + [
                'sesi_id'             => $sesi->id,
                'nama_file'           => $judul . '.pdf',
                'ukuran_file'         => 0,
                'total_halaman'       => 0,
                // tanpa cek otomatis: isinya hanya poin evaluasi pusat
                'metode_ekstraksi'    => 'evaluasi_pusat',
                'total_ok'            => 0,
                'total_perlu_dicek'   => 0,
                'total_tidak_ada'     => 0,
                'total_tdk_diperiksa' => 0,
                'status_akhir'        => 'masalah',
                'pdf_url'             => $pub['pdf'],
                'pub_id_api'          => $pub['pub_id'],
                'pub_domain'          => $pub['domain'] ?? null,
                'pub_issn'            => ($pub['issn'] ?? null) ?: null,
                'pub_tanggal_rilis'   => $this->tanggal($pub['rl_date'] ?? null),
            ] + (!HasilPemeriksaan::punyaKolomPeriode() ? [] : [
                'periode_bulan' => (int) $data['bulan'],
                'periode_tahun' => (int) $data['tahun'],
            ]));

            // semua kriteria jenis ini: poin evaluasi → Tidak Sesuai (sudah ditinjau); sisanya Skip, belum ditinjau
            // (bisa ditinjau lengkap nanti dari Riwayat)
            $now = now();
            DetailPemeriksaan::insert($kriteria->map(fn($k) => [
                'hasil_id'    => $hasil->id,
                'kriteria_id' => $k->kode,
                'kategori'    => $k->kategori,
                'deskripsi'   => $k->deskripsi,
                'status'      => isset($ket[$k->kode]) ? DetailPemeriksaan::STATUS_TIDAK_SESUAI : DetailPemeriksaan::STATUS_TIDAK_DIPERIKSA,
                'catatan'     => isset($ket[$k->kode]) ? 'Dari evaluasi BPS pusat.' : 'Tidak ditinjau (input langsung evaluasi pusat).',
                'keterangan'  => isset($ket[$k->kode]) ? mb_substr(implode("\n", array_unique($ket[$k->kode])), 0, 2000) : null,
                'ditinjau_at' => isset($ket[$k->kode]) ? $now : null,
                'lokasi'      => null,
            ])->all());

            foreach ($data['lainnya'] ?? [] as $l) {
                CatatanTambahan::create([
                    'hasil_id'    => $hasil->id,
                    'item'        => trim($l['item']),
                    'keterangan'  => trim($l['keterangan']),
                    'flag_level'  => 'minor',
                    'dibuat_oleh' => $oleh,
                ]);
            }

            $hasil->recalcFromDetail();
            $sesi->recalcSummary();
            return $hasil;
        });

        $kirim = null;
        if ($request->boolean('kirim')) {
            try {
                $kirim = ['ok' => true] + $sipotret->kirim($hasil->fresh(), (int) $data['bulan'], (int) $data['tahun']);
            } catch (\Throwable $e) {
                report($e);
                $kirim = ['ok' => false, 'error' => $e->getMessage()];
            }
        }
        \Log::info('Evaluasi pusat disimpan', ['hasil_id' => $hasil->id, 'pub_id' => $pub['pub_id'],
            'kriteria' => count($ket), 'lainnya' => count($data['lainnya'] ?? []), 'kirim' => $kirim, 'oleh' => $oleh]);

        return response()->json([
            'hasil_id' => $hasil->id,
            'kriteria' => count($ket),
            'lainnya'  => count($data['lainnya'] ?? []),
            'kirim'    => $kirim,
            'tinjau'   => route('checker.hasil.tinjau', $hasil),
            'riwayat'  => route('checker.riwayat.detail', $hasil->sesi_id),
        ]);
    }

    private function tanggal(?string $v): ?string
    {
        if (!$v) return null;
        try {
            return \Carbon\Carbon::parse($v)->format('Y-m-d');
        } catch (\Throwable) {
            return null;
        }
    }
}
