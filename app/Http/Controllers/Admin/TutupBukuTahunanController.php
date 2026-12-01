<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\TutupBukuTahunanService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TutupBukuTahunanController extends Controller
{
    public function index(TutupBukuTahunanService $service)
    {
        $tahun = now()->year - 1;
        return view('admin.laporan.tutup-buku-tahunan', [
            'tahun' => $tahun,
            'saldos' => $service->saldoSementara($tahun),
            'modal' => DB::table('akun_details')->where('akun_kategori_id', 5)
                ->whereNull('deleted_at')->orderBy('nama')->get(),
            'riwayat' => DB::table('tutup_buku_tahunans as t')
                ->join('akun_details as a', 'a.id', '=', 't.akun_modal_id')
                ->select('t.*', 'a.nama as nama_modal')->orderByDesc('t.tahun')->get(),
        ]);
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
