{{-- Pilihan dari master SIPOTRET yang bisa dicari (Tom Select, js/pilih-cari.js): ketik kode atau nama, nilai yang dikirim = kode.
     Parameter: $name, $value, $data (kode => nama), $placeholder, $kosong (teks tombol kosongkan), $wajib (true = wajib diisi, tanpa kosongkan),
     $id (opsional), $kode (false = kode cuma id, tampilkan & cari nama saja; mis. user). --}}
@php
    $value = (string) ($value ?? '');
    $kode  = $kode ?? true;
    $opsi  = collect($data)->map(fn($nama, $k) => ['v' => (string) $k, 't' => $kode ? $k . ($nama ? ' · ' . $nama : '') : ($nama ?: (string) $k)]);
    // kode hanya id (mis. user): urut nama
    if (!$kode) $opsi = $opsi->sortBy('t', SORT_NATURAL | SORT_FLAG_CASE);
    // nilai tersimpan yang tidak ada di master tetap tampil supaya tidak hilang diam-diam
    if ($value !== '' && !isset($data[$value])) $opsi->prepend(['v' => $value, 't' => $value . ' (tidak ada di master)']);
@endphp
<select name="{{ $name }}" @isset($id) id="{{ $id }}" @endisset class="form-select" data-cari
        data-placeholder="{{ $placeholder ?? 'Ketik untuk mencari…' }}"
        @if(empty($wajib)) data-kosong="{{ $kosong ?? 'Kosongkan' }}" @else required @endif>
    <option value="">{{ $placeholder ?? 'Ketik untuk mencari…' }}</option>
    @foreach($opsi as $o)
        <option value="{{ $o['v'] }}" @selected($o['v'] === $value)>{{ $o['t'] }}</option>
    @endforeach
</select>
@include('checker.partials.tom-select')
