<?php

namespace App\Services;

use App\Models\AkunJurnal;
use App\Models\BukuBesar;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TutupBukuTahunanService
{
    /** Hanya kategori pendapatan (6) dan operasional (7); kategori 8 adalah kas marketplace. */
    public function saldoSementara(int $tahun)
    {
        return DB::table('akun_details as a')
            ->join('akun_kategoris as k', 'k.id', '=', 'a.akun_kategori_id')
            ->join('buku_besars as b', 'b.akun_detail_id', '=', 'a.id')
            ->whereNull('a.deleted_at')
            ->whereNull('k.deleted_at')
            ->whereIn('k.id', [6, 7])
            ->where('b.created_at', '<', ($tahun + 1) . '-01-01')
            ->selectRaw('a.id, a.nama, k.nama as kategori, SUM(COALESCE(b.debet,0) - COALESCE(b.kredit,0)) as saldo')
            ->groupBy('a.id', 'a.nama', 'k.nama')
            ->havingRaw('SUM(COALESCE(b.debet,0) - COALESCE(b.kredit,0)) <> 0')
            ->orderBy('a.id')
            ->get();
    }

    public function tutup(int $tahun, int $akunModalId, ?int $userId): void
    {
        if ($tahun !== (int) now()->year - 1) {
            throw ValidationException::withMessages(['tahun' => 'Hanya tahun sebelumnya yang dapat ditutup.']);
        }

        DB::transaction(function () use ($tahun, $akunModalId, $userId) {
            // Serialisasi antar permintaan, di samping unique constraint pada tahun.
            if (!DB::table('akun_kategoris')->where('id', 5)->lockForUpdate()->first()) {
                throw ValidationException::withMessages(['akun_modal_id' => 'Kategori modal tidak ditemukan.']);
            }
            if (DB::table('tutup_buku_tahunans')->where('tahun', $tahun)->exists()) {
                throw ValidationException::withMessages(['tahun' => 'Tahun ini sudah ditutup.']);
            }

            $modal = DB::table('akun_details')->where('id', $akunModalId)
                ->where('akun_kategori_id', 5)->whereNull('deleted_at')->first();
            if (!$modal) {
                throw ValidationException::withMessages(['akun_modal_id' => 'Pilih akun modal yang aktif.']);
            }

            $saldos = $this->saldoSementara($tahun);
            if ($saldos->isEmpty()) {
                throw ValidationException::withMessages(['tahun' => 'Tidak ada saldo akun pendapatan/operasional di buku besar.']);
            }

            $laba = -(int) $saldos->sum('saldo');
            if ($saldos->contains(fn ($row) => abs((int) $row->saldo) > 2147483647) || abs($laba) > 2147483647) {
                throw ValidationException::withMessages(['tahun' => 'Saldo melebihi kapasitas kolom debet/kredit buku besar.']);
            }
            $jurnal = AkunJurnal::create([
                'nomor' => 'TB-' . $tahun,
                'tanggal' => now()->toDateString(),
                'source_type' => 'tutup_buku_tahunan',
                'source_id' => $tahun,
                'total' => (int) (($saldos->sum(fn ($row) => abs((int) $row->saldo)) + abs($laba)) / 2),
                'keterangan' => 'Penutupan saldo buku besar tahun ' . $tahun,
                'user_id' => $userId,
                'status' => 'posted',
                'posted_at' => now(),
                'idempoten_kunci' => 'tutup_buku_tahunan:' . $tahun,
            ]);

            foreach ($saldos as $row) {
                $saldo = (int) $row->saldo;
                BukuBesar::create([
                    'akun_detail_id' => $row->id,
                    'jurnal_id' => $jurnal->id,
                    'kode' => 'tbt',
                    'ket' => 'Tutup buku tahun ' . $tahun,
                    'debet' => max(0, -$saldo),
                    'kredit' => max(0, $saldo),
                ]);
            }
            if ($laba !== 0) {
                BukuBesar::create([
                    'akun_detail_id' => $modal->id,
                    'jurnal_id' => $jurnal->id,
                    'kode' => 'tbt',
                    'ket' => 'Laba/rugi buku besar tahun ' . $tahun,
                    'debet' => max(0, -$laba),
                    'kredit' => max(0, $laba),
                ]);
            }

            DB::table('tutup_buku_tahunans')->insert([
                'tahun' => $tahun,
                'jurnal_id' => $jurnal->id,
                'akun_modal_id' => $modal->id,
                'laba_buku_besar' => $laba,
                'user_id' => $userId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    }
}
