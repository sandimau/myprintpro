<?php

namespace App\Services\Accounting;

use App\Models\AkunDetail;
use App\Models\Hutang;
use App\Models\ProdukSewa;
use App\Services\BukuBesarService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class SewaService
{
    public function __construct(
        private JurnalService $jurnal,
        private AsetAkunService $akun
    ) {
    }

    public function catat(array $data): ProdukSewa
    {
        return DB::transaction(function () use ($data) {
            $tunai = $data['pembayaran'] === 'tunai';
            $harga = (int) $data['harga'];
            $mulai = $data['tanggal_mulai'];
            // Kas yang dibayar sebelum masa sewa dicatat pada tanggal pembayaran.
            $tanggal = $tunai ? min($mulai, now()->toDateString()) : $mulai;

            $akunKredit = $tunai
                ? $this->kasPembayaran((int) $data['akun_detail_id'], $harga)
                : $this->akun->hutangUsaha();
            $dimuka = $this->akunSewa('11501');

            $sewa = ProdukSewa::create([
                'produk_id' => $data['produk_id'],
                'kontak_id' => $data['kontak_id'],
                'tanggal_mulai' => $mulai,
                'waktu_sewa' => $data['waktu_sewa'],
                'harga' => $harga,
                'saldo' => $harga,
                'keterangan' => $data['keterangan'] ?? null,
                'akun_detail_id' => $tunai ? $akunKredit->id : null,
                'akun_dimuka_id' => $dimuka->id,
            ]);

            $keterangan = 'Sewa #' . $sewa->id . ' - ' . $sewa->kontak->nama;

            if (! $tunai) {
                Hutang::create([
                    'kontak_id' => $sewa->kontak_id,
                    'tanggal' => $tanggal,
                    'jumlah' => $harga,
                    'keterangan' => $keterangan,
                    'jenis' => 'sewa',
                    'akun_detail_id' => $akunKredit->id,
                    'detail_id' => $sewa->id,
                ]);
            }

            $this->catatMutasi($sewa, $tanggal, 'sld', $harga, $dimuka->id, $akunKredit->id, $keterangan);

            return $sewa;
        }, 3);
    }

    public function amortisasi(?Carbon $sampai = null): array
    {
        $sampai ??= now();
        $hasil = ['diproses' => 0, 'gagal' => 0];
        ProdukSewa::withoutGlobalScope('cabang')
            ->where('saldo', '>', 0)
            ->whereDate('tanggal_mulai', '<=', $sampai->toDateString())
            ->chunkById(100, function ($daftar) use ($sampai, &$hasil) {
                foreach ($daftar as $sewa) {
                    try {
                        $hasil['diproses'] += $this->amortisasiKontrak($sewa->id, $sampai);
                    } catch (Throwable $exception) {
                        $hasil['gagal']++;
                        report($exception);
                    }
                }
            });

        return $hasil;
    }

    private function amortisasiKontrak(int $id, Carbon $sampai): int
    {
        return DB::transaction(function () use ($id, $sampai) {
            $sewa = ProdukSewa::withoutGlobalScope('cabang')->lockForUpdate()->findOrFail($id);
            $tercatat = $sewa->details()->where('kode', 'sst')->pluck('tanggal')
                ->map(fn (Carbon $tanggal) => $tanggal->toDateString())->flip();
            $jumlah = 0;

            for ($bulan = 0; $bulan < $sewa->waktu_sewa && $sewa->saldo > 0; $bulan++) {
                $tanggal = $sewa->tanggal_mulai->startOfMonth()->addMonths($bulan)->endOfMonth()->toDateString();
                if ($tanggal > $sampai->toDateString()) {
                    break;
                }

                // Selisih alokasi kumulatif membagi rupiah tanpa sisa pada bulan terakhir.
                $nilai = intdiv($sewa->harga * ($bulan + 1), $sewa->waktu_sewa)
                    - intdiv($sewa->harga * $bulan, $sewa->waktu_sewa);

                if ($nilai === 0 || $tercatat->has($tanggal)) {
                    continue;
                }

                $this->catatMutasi(
                    $sewa, $tanggal, 'sst', $nilai, $this->akunSewa('52204')->id, $sewa->akun_dimuka_id,
                    'Amortisasi sewa #' . $sewa->id
                );
                $sewa->saldo -= $nilai;
                $jumlah++;
            }

            if ($jumlah > 0) {
                $sewa->save();
            }

            return $jumlah;
        }, 3);
    }

    private function catatMutasi(ProdukSewa $sewa, string $tanggal, string $kode, int $nilai, int $debet, int $kredit, string $keterangan): void
    {
        $awal = $kode === 'sld';
        $detail = $sewa->details()->create([
            'tanggal' => $tanggal,
            'kode' => $kode,
            'debet' => $awal ? $nilai : 0,
            'kredit' => $awal ? 0 : $nilai,
        ]);

        $jurnal = $this->jurnal->post([
            'tanggal' => $tanggal,
            'source_type' => $awal ? 'sewa' : 'sewa_amortisasi',
            'source_id' => $awal ? $sewa->id : $detail->id,
            'keterangan' => $keterangan,
            'cabang_id' => $sewa->cabang_id,
            'idempoten_kunci' => "sewa-{$sewa->id}-{$kode}-{$tanggal}",
        ], [
            ['akun_detail_id' => $debet, 'debet' => $nilai, 'kode' => $awal ? 'swa' : 'sst'],
            ['akun_detail_id' => $kredit, 'kredit' => $nilai, 'kode' => $awal ? 'swa' : 'sst'],
        ]);

        $detail->update(['jurnal_id' => $jurnal->id]);
    }

    private function akunSewa(string $kode): AkunDetail
    {
        return AkunDetail::where('nama', 'like', $kode . ' %')->orderBy('id')->first()
            ?? throw new RuntimeException("Akun sewa {$kode} belum tersedia.");
    }

    public function kasPembayaran(int $id, int $jumlah): AkunDetail
    {
        $kas = AkunDetail::whereHas('akun_kategori', fn ($query) => $query->whereIn('id', [1, 8]))
            ->lockForUpdate()->find($id);

        if (! $kas) {
            throw ValidationException::withMessages(['akun_detail_id' => 'Pilih akun kas yang aktif.']);
        }

        if (app(BukuBesarService::class)->saldoTersedia($kas->id) < $jumlah) {
            throw ValidationException::withMessages(['akun_detail_id' => 'Saldo akun kas tidak cukup.']);
        }

        return $kas;
    }
}
