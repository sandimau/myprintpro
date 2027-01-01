<?php

namespace App\Services;

use App\Models\Komplain;
use App\Models\Order;
use App\Models\Penggajian;
use App\Models\ProdukStok;
use App\Models\ProjectMp;
use App\Models\Tunjangan;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class LaporanLabaRugiService
{
    public function tahunan(int $tahun): array
    {
        $total = [];
        for ($bulan = 1; $bulan <= 12; $bulan++) {
            foreach ($this->bulanan(Carbon::create($tahun, $bulan, 1), true) as $pos => $nilai) {
                $total[$pos] = ($total[$pos] ?? 0) + $nilai;
            }
        }

        return $total;
    }

    public function bulanan(Carbon $bulan, bool $semuaCabang = false): array
    {
        $awal = $bulan->copy()->startOfMonth();
        $akhir = $awal->copy()->addMonth();
        $tanggal = [$awal->toDateString(), $akhir->toDateString()];

        $order = Order::query()->where('created_at', '>=', $awal)->where('created_at', '<', $akhir);
        $marketplace = ProjectMp::query()->where('created_at', '>=', $awal)->where('created_at', '<', $akhir);
        $komplain = Komplain::approved()->where('approved_at', '>=', $awal)->where('approved_at', '<', $akhir);
        if ($semuaCabang) {
            $order->withoutGlobalScope('cabang');
            $marketplace->withoutGlobalScope('cabang');
            $komplain->withoutGlobalScope('cabang');
        } else {
            apply_cabang_constraint($komplain, 'komplains.cabang_id');
        }

        $omzet = (clone $order)->sum('total') + (clone $marketplace)->sum('total');
        $potonganOrder = $order->whereNotNull('marketplace')->where('bayar', '>', 0)
            ->whereColumn('total', '>', 'bayar')->sum(DB::raw('total - bayar'));
        $potonganMarketplace = $marketplace->where('bersih', '>', 0)
            ->whereColumn('total', '>', 'bersih')->sum(DB::raw('total - bersih'));
        $total_potonganMP = $potonganOrder + $potonganMarketplace;

        $hpp = abs($this->hpp('orders', 'order_details', 'order_id', $awal, $akhir, $semuaCabang)
            + $this->hpp('project_mps', 'project_mp_details', 'project_id', $awal, $akhir, $semuaCabang));

        $opname = ProdukStok::where('kode', 'opn')->where('created_at', '>=', $awal)->where('created_at', '<', $akhir);
        $beban = DB::table('produks')
            ->join('produk_models', 'produk_model_id', '=', 'produk_models.id')
            ->join('belanja_details', 'produk_id', '=', 'produks.id')
            ->join('belanjas', 'belanja_details.belanja_id', '=', 'belanjas.id')
            ->join('produk_kategoris', 'produk_kategoris.id', '=', 'kategori_id')
            ->join('produk_kategori_utamas', 'produk_kategori_utamas.id', '=', 'kategori_utama_id')
            ->where('belanjas.created_at', '>=', $awal)->where('belanjas.created_at', '<', $akhir)
            ->whereNull('produk_models.stok');
        $sewa = DB::table('produk_sewa_details as detail')
            ->join('produk_sewas as sewa', 'sewa.id', '=', 'detail.sewa_id')
            ->where('detail.kode', 'sst')
            ->where('detail.tanggal', '>=', $tanggal[0])->where('detail.tanggal', '<', $tanggal[1]);

        if (!$semuaCabang) {
            apply_cabang_constraint($opname, 'produk_stoks.cabang_id');
            apply_cabang_constraint($beban, 'belanjas.cabang_id');
            apply_cabang_constraint($sewa, 'sewa.cabang_id');
        }

        $opname = abs($opname->sum(DB::raw('hpp * COALESCE(tambah, 0) - hpp * COALESCE(kurang, 0)')));
        $beban = $beban->sum(DB::raw('belanja_details.harga * belanja_details.jumlah'));
        $bebanSewa = $sewa->sum('detail.kredit');
        $gaji = Penggajian::where('created_at', '>=', $awal)->where('created_at', '<', $akhir)
            ->sum(DB::raw('total + kasbon'));
        $tunjangan = Tunjangan::where('created_at', '>=', $awal)->where('created_at', '<', $akhir)->sum('jumlah');
        $total_komplain = $komplain->sum('kerugian');
        $totalGagalProduksi = $this->kerugianGagalProduksi($awal, $akhir, $semuaCabang);
        $labaBersih = $omzet - $hpp - $opname - $beban - $bebanSewa - $gaji - $tunjangan
            - $total_potonganMP - $total_komplain - $totalGagalProduksi;

        return compact('omzet', 'hpp', 'opname', 'beban', 'bebanSewa', 'gaji', 'tunjangan',
            'total_potonganMP', 'total_komplain', 'totalGagalProduksi', 'labaBersih');
    }

    public function kerugianGagalProduksi(Carbon $awal, Carbon $akhir, bool $semuaCabang = false)
    {
        $query = DB::table('gagal_produksis')
            ->where('tanggal', '>=', $awal->toDateString())->where('tanggal', '<', $akhir->toDateString());
        if (!$semuaCabang) {
            apply_cabang_constraint($query, 'gagal_produksis.cabang_id');
        }

        return $query->sum('kerugian');
    }

    private function hpp(string $header, string $detail, string $fk, Carbon $awal, Carbon $akhir, bool $semuaCabang)
    {
        $query = DB::table("$detail as d")
            ->join("$header as h", "d.$fk", '=', 'h.id')
            ->join('produks as p', 'd.produk_id', '=', 'p.id')
            ->where('d.harga', '>', 0)
            ->where(fn ($q) => $q->where('d.produksi_id', '<>', 4)->orWhereNull('d.produksi_id'))
            ->where('h.created_at', '>=', $awal)->where('h.created_at', '<', $akhir);
        if (!$semuaCabang) {
            apply_cabang_constraint($query, 'h.cabang_id');
        }

        return $query->sum(DB::raw('ABS(COALESCE(NULLIF(d.hpp, 0), p.hpp)) * d.jumlah'));
    }
}
