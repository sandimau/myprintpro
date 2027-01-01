<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Accounting\JurnalService;
use App\Services\LaporanLabaRugiService;
use App\Services\TutupBukuTahunanService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TutupBukuTahunanController extends Controller
{
    public function index(Request $request, TutupBukuTahunanService $service, LaporanLabaRugiService $labaRugi)
    {
        $tahun = now()->year - 1;
        $riwayatLaporan = DB::table('tutup_laporan_tahunans')->orderByDesc('tahun')->get();
        $arsipLaporan = $riwayatLaporan->firstWhere('tahun', $request->integer('laporan', $tahun))
            ?? $riwayatLaporan->firstWhere('tahun', $tahun);
        $laporan = $arsipLaporan ? json_decode($arsipLaporan->laporan, true) : $labaRugi->tahunan($tahun);
        $riwayat = DB::table('tutup_buku_tahunans as t')
            ->join('akun_details as a', 'a.id', '=', 't.akun_modal_id')
            ->select('t.*', 'a.nama as nama_modal')->orderByDesc('t.tahun')->get();

        return view('admin.laporan.tutup-buku-tahunan', [
            'tahun' => $tahun,
            'saldos' => $service->saldoSementara($tahun),
            'akunPenyesuaian' => $service->akunPenyesuaian()->orderBy('k.nama')->orderBy('a.nama')->get(),
            'referensiPenyesuaian' => (string) Str::uuid(),
            'laporan' => $laporan,
            'arsipLaporan' => $arsipLaporan,
            'riwayatLaporan' => $riwayatLaporan,
            'laporanMasukModal' => $riwayatLaporan->firstWhere('tahun', $tahun)?->akun_modal_id !== null,
            'versiLaporan' => TutupBukuTahunanService::versiLaporan($laporan),
            'modal' => DB::table('akun_details')->where('akun_kategori_id', 5)
                ->whereNull('deleted_at')->orderBy('nama')->get(),
            'riwayat' => $riwayat,
        ]);
    }

    public function storeLaporan(Request $request, TutupBukuTahunanService $service, LaporanLabaRugiService $labaRugi)
    {
        $data = $request->validate([
            'tahun' => 'required|integer|min:2000',
            'versi_laporan' => 'required|string|size:64',
            'akun_modal_laporan_id' => 'required|integer',
        ]);

        $service->tutupLaporan((int) $data['tahun'], $data['versi_laporan'], (int) $data['akun_modal_laporan_id'], auth()->id(), $labaRugi);

        return redirect()->route('tutup-buku-tahunan.index')->withSuccess('Laporan tahunan ditutup dan laba/rugi disimpan pada akun modal.');
    }

    public function storePenyesuaian(Request $request, TutupBukuTahunanService $service, JurnalService $jurnalService)
    {
        $data = $request->validate([
            'tanggal' => 'required|date_format:Y-m-d',
            'akun_debet_id' => 'required|integer',
            'akun_kredit_id' => 'required|integer|different:akun_debet_id',
            'jumlah' => 'required|integer|min:1|max:2147483647',
            'keterangan' => 'required|string|max:255',
            'referensi' => 'required|uuid',
            'rekonsiliasi' => 'accepted',
        ]);

        $service->catatPenyesuaian($data, $jurnalService);

        return redirect()->route('tutup-buku-tahunan.index')
            ->withSuccess('Jurnal penyesuaian berhasil dicatat. Periksa saldo sebelum menutup buku.');
    }

    public function store(Request $request, TutupBukuTahunanService $service)
    {
        $data = $request->validate([
            'tahun' => 'required|integer|min:2000',
            'akun_modal_id' => 'required|integer|exists:akun_details,id',
            'konfirmasi' => 'accepted',
        ]);
        $service->tutup((int) $data['tahun'], (int) $data['akun_modal_id'], auth()->id());

        return redirect()->route('tutup-buku-tahunan.index')
            ->withSuccess('Penutupan saldo buku besar berhasil dicatat.');
    }
}
