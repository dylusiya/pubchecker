{{--
    Tempel evaluasi pusat langsung dari daftar Pasca Rilis, tanpa meninjau PDF (js/evaluasi-pusat.js):
    1 tempel teks → 2 pastikan kriteria tiap poin + periode SIPOTRET → 3 tersimpan (opsional terkirim ke SIPOTRET).
--}}
{{-- Tom Select untuk pilihan kriteria yang bisa dicari --}}
@include('checker.partials.tom-select')
<div class="modal modal-blur fade" id="modalEvaluasiPusat" tabindex="-1" aria-hidden="true"
     data-cocokkan-url="{{ route('checker.evaluasi_pusat.cocokkan') }}"
     data-simpan-url="{{ route('checker.evaluasi_pusat.simpan') }}"
     data-sipotret="{{ app(\App\Services\SipotretService::class)->enabled() ? '1' : '' }}">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <div style="min-width:0;">
                    <h5 class="modal-title"><i class="ti ti-clipboard-text text-orange me-1"></i>Tempel evaluasi pusat</h5>
                    <div class="small text-secondary text-truncate" id="epJudul"></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                {{-- 1. tempel --}}
                <div id="epLangkah1">
                    <p class="small text-secondary mb-2">
                        Salin sel catatan evaluasi dari Excel lalu tempel di sini. Poin <strong>1.</strong> <strong>2.</strong> …
                        dan sub-poin <strong>a.</strong> <strong>b.</strong> dipisah otomatis lalu dicocokkan ke kriteria.
                        PDF tidak diperiksa; yang tersimpan hanya poin evaluasi ini.
                    </p>
                    <textarea id="epTeks" class="form-control font-monospace small mb-2" rows="14"
                              placeholder="1. Pada halaman kover …&#10;2. Pada halaman katalog:&#10;    a. Nomor publikasi …&#10;    b. …"></textarea>
                    <div class="d-flex align-items-center gap-2 small">
                        <label for="epJenis" class="text-secondary">Jenis publikasi</label>
                        <select id="epJenis" class="form-select form-select-sm w-auto">
                            <option value="otomatis">Otomatis (dari judul)</option>
                            @foreach(\App\Models\KriteriaPemeriksaan::JENIS as $v => $l)
                                <option value="{{ $v }}">{{ $l }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                {{-- 2. pastikan kriteria --}}
                <div id="epLangkah2" hidden>
                    <div id="epTabel"></div>
                    <div class="border rounded p-2 mt-3 d-flex flex-wrap align-items-center gap-2 small bg-light">
                        <span class="text-secondary">Periode SIPOTRET</span>
                        <select id="epBulan" class="form-select form-select-sm w-auto" aria-label="Bulan">
                            @for($m = 1; $m <= 12; $m++)
                                <option value="{{ $m }}" @selected($m === now()->month)>{{ \Carbon\Carbon::create()->month($m)->translatedFormat('F') }}</option>
                            @endfor
                        </select>
                        <select id="epTahun" class="form-select form-select-sm w-auto" aria-label="Tahun">
                            @for($y = now()->year + 1; $y >= now()->year - 2; $y--)
                                <option value="{{ $y }}" @selected($y === now()->year)>{{ $y }}</option>
                            @endfor
                        </select>
                        <label class="form-check form-switch m-0 ms-md-3" id="epKirimWrap">
                            <input class="form-check-input" type="checkbox" id="epKirim" checked>
                            <span class="form-check-label">Langsung kirim ke SIPOTRET</span>
                        </label>
                    </div>
                </div>

                {{-- 3. selesai --}}
                <div id="epLangkah3" hidden></div>

                <div id="epPesan" class="alert py-2 small mt-2 mb-0" hidden></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-link me-auto" id="epKembali" hidden><i class="ti ti-arrow-left me-1"></i>Ubah teks</button>
                <button type="button" class="btn" data-bs-dismiss="modal" id="epTutup">Batal</button>
                <button type="button" class="btn btn-primary" id="epCocokkan"><i class="ti ti-wand me-1"></i>Cocokkan ke kriteria</button>
                <button type="button" class="btn btn-danger" id="epSimpan" hidden><i class="ti ti-device-floppy me-1"></i><span>Simpan</span></button>
            </div>
        </div>
    </div>
</div>
