{{-- Tom Select (pilihan yang bisa dicari), aset lokal karena jaringan BPS bisa memblokir CDN:
     CSS dasar Tom Select + tema Tabler (tabler-vendors), lalu js/pilih-cari.js (PilihCari).
     Boleh di-include berkali-kali: dimuat sekali (kunci @pushOnce berlaku lintas stack → beda untuk CSS & JS).
     File yang belum diunggah ke server tidak membuat error 500, hanya tercatat di log. --}}
@php
    $tsAset = function (string $path): string {
        if (is_file($file = public_path($path))) return asset($path) . '?v=' . filemtime($file);
        \Illuminate\Support\Facades\Log::warning("Aset Tom Select belum ada di server: public/{$path}");
        return asset($path);
    };
@endphp
@pushOnce('plugin-styles', 'tom-select-css')
    <link rel="stylesheet" href="{{ $tsAset('assets/vendors/tom-select/tom-select.bootstrap5.min.css') }}">
    <link rel="stylesheet" href="{{ $tsAset('assets/vendors/tabler/css/tabler-vendors.min.css') }}">
    <style>.ts-dropdown .optgroup-header { font-weight: 600; }</style>
@endPushOnce
@pushOnce('plugin-scripts', 'tom-select-js')
    <script src="{{ $tsAset('assets/vendors/tom-select/tom-select.complete.min.js') }}"></script>
    <script src="{{ $tsAset('js/pilih-cari.js') }}"></script>
@endPushOnce
