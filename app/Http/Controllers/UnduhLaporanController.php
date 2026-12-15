<?php

namespace App\Http\Controllers;

use App\Enums\Peran;
use App\Support\Laporan;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\Response;

/**
 * Unduhan laporan peminjaman dalam format PDF (dompdf) dan Excel .xlsx (OpenSpout) — SKPL Tabel 4.17.
 */
class UnduhLaporanController extends Controller
{
    public function __invoke(Request $request, string $format): Response
    {
        Peran::wajib(Peran::Pengelola);

        $mulai = $this->tanggal($request->query('mulai'), CarbonImmutable::today()->subDays(30));
        $selesai = $this->tanggal($request->query('selesai'), CarbonImmutable::today());
        $laporan = Laporan::buat(
            (string) $request->query('jenis', 'daftar'),
            $mulai,
            $selesai,
            (string) $request->query('unit', ''),
            (string) $request->query('kategori', ''),
        );

        $nama = 'laporan-'.str($laporan['judul'])->slug().'-'.$mulai->format('Ymd').'-'.$selesai->format('Ymd');

        return $format === 'pdf'
            ? $this->pdf($laporan, $nama.'.pdf')
            : $this->excel($laporan, $nama.'.xlsx');
    }

    /**
     * @param  array{judul: string, periode: string, ringkasan: array<string, int>, kolom: list<string>, baris: list<list<mixed>>}  $laporan
     */
    private function pdf(array $laporan, string $nama): Response
    {
        $logo = 'data:image/png;base64,'.base64_encode((string) file_get_contents(public_path('images/logo-otban.png')));

        return Pdf::loadView('laporan.pdf', ['laporan' => $laporan, 'logo' => $logo])
            ->setOption('isFontSubsettingEnabled', true) // hanya huruf yang dipakai yang ditanam, berkas jauh lebih kecil
            ->setPaper('a4', 'landscape')
            ->download($nama);
    }

    /**
     * @param  array{judul: string, periode: string, ringkasan: array<string, int>, kolom: list<string>, baris: list<list<mixed>>}  $laporan
     */
    private function excel(array $laporan, string $nama): Response
    {
        $berkas = tempnam(sys_get_temp_dir(), 'laporan').'.xlsx';

        $judul = (new Style)->withFontBold(true)->withFontSize(14)->withFontColor('0B1A4A');
        $tebal = (new Style)->withFontBold(true);
        $kepala = (new Style)->withFontBold(true)->withFontColor('FFFFFF')->withBackgroundColor('102A83');

        $writer = new Writer;
        $writer->openToFile($berkas);

        $writer->addRow(Row::fromValuesWithStyle(['Kantor Otoritas Bandar Udara Wilayah III'], $tebal));
        $writer->addRow(Row::fromValuesWithStyle([$laporan['judul']], $judul));
        $writer->addRow(Row::fromValues(['Periode: '.$laporan['periode']]));
        $writer->addRow(Row::fromValues(['Dicetak: '.now()->translatedFormat('d F Y, H.i').' WIB oleh '.auth()->user()->name]));
        $writer->addRow(Row::fromValues([]));

        foreach ($laporan['ringkasan'] as $label => $nilai) {
            $writer->addRow(Row::fromValuesWithStyles([$label, $nilai], [0 => $tebal]));
        }

        $writer->addRow(Row::fromValues([]));
        $writer->addRow(Row::fromValuesWithStyle($laporan['kolom'], $kepala));

        foreach ($laporan['baris'] as $baris) {
            $writer->addRow(Row::fromValues(array_map(
                fn ($sel) => is_int($sel) ? $sel : Laporan::teks($sel),
                $baris,
            )));
        }

        // Lebar kolom menyesuaikan isi terpanjang (dibatasi agar tetap rapi).
        $isi = [$laporan['kolom'], ...$laporan['baris']];
        foreach (array_keys($laporan['kolom']) as $i) {
            $panjang = max(array_map(fn ($b) => mb_strlen(Laporan::teks($b[$i] ?? '')), $isi));
            $writer->getOptions()->setColumnWidth(min(45, max(10, $panjang + 3)), $i + 1);
        }

        $writer->close();

        return response()->download($berkas, $nama, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }

    private function tanggal(mixed $nilai, CarbonImmutable $bawaan): CarbonImmutable
    {
        try {
            return is_string($nilai) && $nilai !== '' ? CarbonImmutable::createFromFormat('Y-m-d', $nilai)->startOfDay() : $bawaan;
        } catch (\Throwable) {
            return $bawaan;
        }
    }
}
