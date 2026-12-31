<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AkunDetail;
use App\Models\Kontak;
use App\Models\Produk;
use App\Models\ProdukSewa;
use App\Services\Accounting\SewaService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class SewaController extends Controller
{
    public function index()
    {
        $saldo = ProdukSewa::sum('saldo');
        $kontrak = ProdukSewa::with(['produk.produkModel', 'kontak'])
            ->orderByDesc('tanggal_mulai')->orderByDesc('id')->paginate(15);

        return view('admin.sewa.index', compact('kontrak', 'saldo'));
    }

    public function create(Request $request)
    {
        $kas = AkunDetail::whereHas('akun_kategori', fn ($query) => $query->whereIn('id', [1, 8]))
            ->orderBy('nama')->get();
        $produk = Produk::with('produkModel')->find($request->old('produk_id'));
        $supplier = Kontak::find($request->old('kontak_id'));

        return view('admin.sewa.create', compact('kas', 'produk', 'supplier'));
    }

    public function store(Request $request, SewaService $service)
    {
        $data = $request->validate([
            'produk_id' => 'required|integer',
            'kontak_id' => 'required|integer',
            'tanggal_mulai' => 'required|date_format:Y-m-d',
            'waktu_sewa' => 'required|integer|min:1|max:1200',
            'harga' => 'required|integer|min:1|max:2147483647',
            'keterangan' => 'nullable|string|max:255',
            'pembayaran' => 'required|in:tunai,hutang',
            'akun_detail_id' => 'exclude_unless:pembayaran,tunai|required|integer',
        ]);

        $produkValid = Produk::whereKey($data['produk_id'])->where('status', 1)
            ->whereHas('produkModel', fn ($query) => $query->where('beli', 1))->exists();
        if (! $produkValid) {
            throw ValidationException::withMessages(['produk_id' => 'Pilih produk beli yang aktif.']);
        }

        if (! Kontak::whereKey($data['kontak_id'])->where('supplier', 1)->exists()) {
            throw ValidationException::withMessages(['kontak_id' => 'Pilih supplier yang aktif di cabang ini.']);
        }

        $sewa = $service->catat($data);

        return redirect()->route('sewa.show', $sewa)->with('success', 'Sewa berhasil dicatat.');
    }

    public function show(ProdukSewa $sewa)
    {
        $sewa->load(['produk.produkModel', 'kontak', 'akunDetail']);
        $details = $sewa->details()->with('jurnal')->orderBy('tanggal')->orderBy('id')->get();

        return view('admin.sewa.show', compact('sewa', 'details'));
    }
}
