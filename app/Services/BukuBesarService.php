<?php

namespace App\Services;

use App\Models\BukuBesar;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class BukuBesarService
{
    public function debet(int $akun_detail_id, $jumlah, string $kode, ?string $ket = null, ?int $detail_id = null, array $extra = []): BukuBesar
    {
        return $this->buatMutasi(array_merge([
            'akun_detail_id' => $akun_detail_id,
            'debet' => $jumlah,
            'kredit' => 0,
            'kode' => $kode,
            'ket' => $ket,
            'detail_id' => $detail_id,
        ], $extra));
    }

    public function kredit(int $akun_detail_id, $jumlah, string $kode, ?string $ket = null, ?int $detail_id = null, array $extra = []): BukuBesar
    {
        return $this->buatMutasi(array_merge([
            'akun_detail_id' => $akun_detail_id,
            'debet' => 0,
            'kredit' => $jumlah,
            'kode' => $kode,
            'ket' => $ket,
            'detail_id' => $detail_id,
        ], $extra));
    }

    public function updateLastSaldo($akun_detail_id): void
    {
        if (!$akun_detail_id || !DB::table('akun_details')->where('id', $akun_detail_id)->exists()) {
            return;
        }

        $tahun = (int) date('Y');
        $saldo = $this->saldoTersedia($akun_detail_id);

        $payload = [
            'saldo' => $saldo,
            'updated_at' => now(),
        ];

        $exists = DB::table('akun_last_saldos')
            ->where('akun_detail_id', $akun_detail_id)
            ->where('tahun', $tahun)
            ->exists();

        if ($exists) {
            DB::table('akun_last_saldos')
                ->where('akun_detail_id', $akun_detail_id)
                ->where('tahun', $tahun)
                ->update($payload);
        } else {
            DB::table('akun_last_saldos')->insert(array_merge($payload, [
                'akun_detail_id' => $akun_detail_id,
                'tahun' => $tahun,
                'created_at' => now(),
            ]));
        }

        DB::table('akun_details')
            ->where('id', $akun_detail_id)
            ->update(['saldo' => $saldo]);
    }

    public function saldoTersedia($akun_detail_id, ?CarbonInterface $sampai = null): float
    {
        $tahun = $sampai?->year ?? (int) date('Y');
        $saldoTahunLalu = (float) ($this->saldoBawaan($akun_detail_id, $tahun)?->saldo ?? 0);

        $mutasiTahunIni = (float) (DB::table('buku_besars')
            ->where('akun_detail_id', $akun_detail_id)
            ->whereYear('created_at', $tahun)
            ->when($sampai, fn ($query) => $query->where('created_at', '<=', $sampai))
            ->selectRaw('COALESCE(SUM(COALESCE(debet, 0) - COALESCE(kredit, 0)), 0) as saldo')
            ->value('saldo') ?? 0);

        return $saldoTahunLalu + $mutasiTahunIni;
    }

    public function saldoBawaan(int $akunDetailId, int $tahun): ?object
    {
        return DB::table('akun_last_saldos')
            ->where('akun_detail_id', $akunDetailId)
            ->where('tahun', '<', $tahun)
            ->orderByDesc('tahun')
            ->first(['tahun', 'saldo']);
    }

    private function buatMutasi(array $data): BukuBesar
    {
        return BukuBesar::create($data);
    }
}
