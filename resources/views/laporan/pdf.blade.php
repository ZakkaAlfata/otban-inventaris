{{-- Templat PDF laporan (dompdf). Tata letak memakai tabel karena dompdf tidak mendukung flexbox. --}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $laporan['judul'] }} — OTBAN III</title>
    <style>
        @page { margin: 14mm 12mm; }
        body { font-family: 'DejaVu Sans', sans-serif; color: #0f172a; font-size: 9.5px; }
        .kop { width: 100%; border-bottom: 2.5px solid #102a83; padding-bottom: 8px; margin-bottom: 12px; }
        .kop td { vertical-align: middle; }
        .kop img { width: 46px; height: 46px; }
        .kop h1 { margin: 0; font-size: 14px; color: #0b1a4a; }
        .kop p { margin: 2px 0 0; color: #475569; }
        h2 { font-size: 13px; margin: 0 0 2px; color: #0b1a4a; }
        .periode { color: #475569; margin-bottom: 10px; }
        .ringkasan { width: 100%; border-collapse: separate; border-spacing: 6px 0; margin: 0 -6px 12px; }
        .ringkasan td { border: 1px solid #e9edf3; border-left: 3px solid #1e3a8a; padding: 5px 8px; width: 25%; }
        .ringkasan b { display: block; font-size: 14px; color: #1e3a8a; }
        .data { width: 100%; border-collapse: collapse; }
        .data th, .data td { border: 1px solid #e2e8f0; padding: 5px 6px; text-align: left; }
        .data th { background: #102a83; color: #ffffff; }
        .data tr:nth-child(even) td { background: #f8fafc; }
        .kaki { margin-top: 14px; color: #475569; font-size: 8.5px; }
    </style>
</head>
<body>
    <table class="kop">
        <tr>
            <td style="width: 54px"><img src="{{ $logo }}" alt="Logo OTBAN III"></td>
            <td>
                <h1>Kantor Otoritas Bandar Udara Wilayah III</h1>
                <p>Sistem Peminjaman Inventaris dan Fasilitas Kantor</p>
            </td>
        </tr>
    </table>

    <h2>{{ $laporan['judul'] }}</h2>
    <div class="periode">Periode: {{ $laporan['periode'] }}</div>

    <table class="ringkasan">
        <tr>
            @foreach ($laporan['ringkasan'] as $label => $nilai)
                <td>{{ $label }}<b>{{ $nilai }}</b></td>
            @endforeach
        </tr>
    </table>

    <table class="data">
        <thead>
            <tr>@foreach ($laporan['kolom'] as $k)<th>{{ $k }}</th>@endforeach</tr>
        </thead>
        <tbody>
            @forelse ($laporan['baris'] as $baris)
                <tr>@foreach ($baris as $sel)<td>{{ \App\Support\Laporan::teks($sel) }}</td>@endforeach</tr>
            @empty
                <tr><td colspan="{{ count($laporan['kolom']) }}">Tidak ada data pada periode ini.</td></tr>
            @endforelse
        </tbody>
    </table>

    <p class="kaki">Dicetak {{ now()->translatedFormat('d F Y, H.i') }} WIB oleh {{ auth()->user()->name }} (Pengelola Inventaris).</p>
</body>
</html>
