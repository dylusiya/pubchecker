{{--
    Breadcrumb Tabler di atas judul halaman, disusun dari nama rute (satu peta untuk semua halaman).
    Bagian terakhir = judul halaman (@section('page-title')). Halaman baru: tambahkan rutenya di $induk.
    Halaman boleh menimpa seluruh jejak dengan @section('breadcrumbs') berisi <li class="breadcrumb-item">…</li>.
    Kosong (mis. Dashboard, atau rute belum dipetakan) → pretitle halaman yang tampil, seperti sebelumnya.
--}}
@php
    $rute  = request()->route();
    $nama  = $rute?->getName();
    $link  = fn(string $r, ...$p) => Route::has($r) ? route($r, $p) : null;
    $sesi  = fn() => ($s = $rute?->parameter('sesi')) ? (is_object($s) ? $s : \App\Models\SesiPemeriksaan::find($s))
        : (($h = $rute?->parameter('hasil')) ? (is_object($h) ? $h->sesi : \App\Models\HasilPemeriksaan::find($h)?->sesi) : null);

    // jejak induk tiap halaman: [label, url|null] — urut dari yang paling luar
    $praRilis   = ['Pra Rilis', $link('checker.sipotret_draf.index')];
    $pascaRilis = ['Pasca Rilis', $link('checker.bps.index')];
    $riwayat    = ['Riwayat', $link('checker.riwayat')];
    $admin      = ['Administrator', null];
    $kriteria   = ['Kelola Kriteria', $link('admin.kriteria.index')];
    $users      = ['Manajemen User', $link('admin.users.index')];
    $induk = match ($nama) {
        'checker.sipotret_draf.index', 'checker.bps.index', 'checker.tugas', 'checker.riwayat', 'profile.index' => [],
        'checker.sipotret_draf.show', 'checker.sipotret_draf.notifikasi' => [$praRilis],
        'checker.bps.detail.show'  => [$pascaRilis],
        // Upload Manual juga dipakai memeriksa draf Pra Rilis (?draf=…)
        'checker.index'            => !empty($dariPraRilis) ? [$praRilis] : [],
        'checker.riwayat.detail'   => [$riwayat],
        'checker.riwayat.tinjau', 'checker.hasil.tinjau' => array_filter([$riwayat,
            ($s = $sesi()) ? ['Sesi #' . $s->id, $link('checker.riwayat.detail', $s)] : null]),
        'dashboard.sipotret'       => [['Dashboard', $link('dashboard')]],
        'laporan.arc'              => [['Laporan', null]],
        'admin.kriteria.index', 'admin.users.index' => [$admin],
        'admin.kriteria.create', 'admin.kriteria.edit', 'admin.kriteria.contoh.index' => [$admin, $kriteria],
        'admin.users.create', 'admin.users.edit' => [$admin, $users],
        default => null, // belum dipetakan (atau Dashboard) → tanpa breadcrumb
    };
    $kini = \Illuminate\Support\Str::limit(trim(strip_tags($__env->yieldContent('page-title'))), 70);
@endphp
@hasSection('breadcrumbs')
    <ol class="breadcrumb breadcrumb-arrows mb-1" aria-label="breadcrumbs">@yield('breadcrumbs')</ol>
@elseif(is_array($induk) && $kini !== '')
    <ol class="breadcrumb breadcrumb-arrows mb-1" aria-label="breadcrumbs">
        <li class="breadcrumb-item"><a href="{{ route('dashboard') }}" title="Dashboard"><i class="ti ti-home"></i></a></li>
        @foreach($induk as [$label, $url])
            <li class="breadcrumb-item">@if($url)<a href="{{ $url }}">{{ $label }}</a>@else<span class="text-secondary">{{ $label }}</span>@endif</li>
        @endforeach
        <li class="breadcrumb-item active" aria-current="page"><span>{{ $kini }}</span></li>
    </ol>
@elseif($__env->hasSection('pretitle'))
    <div class="page-pretitle">@yield('pretitle')</div>
@endif
