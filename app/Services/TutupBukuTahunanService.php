<?php

namespace App\Services;

use App\Models\AkunJurnal;
use App\Models\BukuBesar;
use App\Services\Accounting\JurnalService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TutupBukuTahunanService
{
    public function labaDitahan(?int $akunModalId = null)
    {
        return DB::table('tutup_laporan_tahunans')
            ->whereNotNull('akun_modal_id')
            ->when($akunModalId !== null, fn ($query) => $query->where('akun_modal_id', $akunModalId))
            ->orderByDesc('tahun')
            ->get(['tahun', 'laporan', 'updated_at'])
            ->map(fn ($arsip) => [
                'tahun' => $arsip->tahun,
                'nilai' => json_decode($arsip->laporan, true)['labaBersih'],
                'tanggal' => $arsip->updated_at,
            ]);
    }

    public function tutupLaporan(int $tahun, string $versi, int $akunModalId, ?int $userId, LaporanLabaRugiService $labaRugi): void
    {
        DB::transaction(function () use ($tahun, $versi, $akunModalId, $userId, $labaRugi) {
            $this->kunciTahun($tahun);
            $arsip = DB::table('tutup_laporan_tahunans')->where('tahun', $tahun)->first();
            if ($arsip?->akun_modal_id !== null) {
                if ((int) $arsip->akun_modal_id === $akunModalId) {
                    return;
                }
                throw ValidationException::withMessages(['akun_modal_laporan_id' => 'Hasil tahun ini sudah disimpan pada akun modal lain.']);
            }

            if (DB::table('tutup_buku_tahunans')->where('tahun', $tahun)->exists()
                || $this->saldoSementara($tahun)->isNotEmpty()) {
                throw ValidationException::withMessages(['tahun' => 'Tahun ini memiliki saldo atau riwayat penutupan buku besar. Gunakan jalur buku besar agar laba/rugi tidak dicatat dua kali.']);
            }
            if (!DB::table('akun_details')->where('id', $akunModalId)->where('akun_kategori_id', 5)
                ->whereNull('deleted_at')->lockForUpdate()->first()) {
                throw ValidationException::withMessages(['akun_modal_laporan_id' => 'Pilih akun modal yang aktif.']);
            }

            $laporan = $arsip ? json_decode($arsip->laporan, true) : $labaRugi->tahunan($tahun);
            if (self::versiLaporan($laporan) !== $versi) {
                throw ValidationException::withMessages(['versi_laporan' => 'Angka laporan berubah. Periksa laporan terbaru lalu klik Tutup Buku lagi.']);
            }

            $data = [
                'akun_modal_id' => $akunModalId,
                'updated_at' => now(),
            ];
            if ($arsip) {
                DB::table('tutup_laporan_tahunans')->where('id', $arsip->id)->update($data);
                return;
            }

            DB::table('tutup_laporan_tahunans')->insert($data + [
                'tahun' => $tahun,
                'laporan' => json_encode($laporan),
                'user_id' => $userId,
                'created_at' => now(),
            ]);
        });
    }

    public static function versiLaporan(array $laporan): string
    {
        ksort($laporan);

        return hash('sha256', json_encode($laporan));
    }

    /** Hanya kategori pendapatan (6) dan operasional (7); kategori 8 adalah kas marketplace. */
    public function saldoSementara(int $tahun)
    {
        return DB::table('akun_details as a')
            ->join('akun_kategoris as k', 'k.id', '=', 'a.akun_kategori_id')
            ->join('buku_besars as b', 'b.akun_detail_id', '=', 'a.id')
            ->leftJoin('akun_jurnals as j', 'j.id', '=', 'b.jurnal_id')
            ->whereNull('a.deleted_at')
            ->whereNull('k.deleted_at')
            ->whereIn('k.id', [6, 7])
            ->whereRaw('COALESCE(j.tanggal, b.created_at) < ?', [($tahun + 1) . '-01-01'])
            ->selectRaw('a.id, a.nama, k.nama as kategori, SUM(COALESCE(b.debet,0) - COALESCE(b.kredit,0)) as saldo')
            ->groupBy('a.id', 'a.nama', 'k.nama')
            ->havingRaw('SUM(COALESCE(b.debet,0) - COALESCE(b.kredit,0)) <> 0')
            ->orderBy('a.id')
            ->get();
    }

    public function akunPenyesuaian()
    {
        return DB::table('akun_details as a')
            ->join('akun_kategoris as k', 'k.id', '=', 'a.akun_kategori_id')
            ->whereNull('a.deleted_at')
            ->whereNull('k.deleted_at')
            ->select('a.id', 'a.nama', 'a.akun_kategori_id', 'k.nama as kategori');
    }

    public function catatPenyesuaian(array $data, JurnalService $jurnalService): void
    {
        $tahun = (int) substr($data['tanggal'], 0, 4);

        DB::transaction(function () use ($data, $tahun, $jurnalService) {
            $this->pastikanTahunMasihTerbuka($tahun);

            $akun = $this->akunPenyesuaian()
                ->whereIn('a.id', [$data['akun_debet_id'], $data['akun_kredit_id']])
                ->get();
            if ($akun->count() !== 2 || $akun->whereIn('akun_kategori_id', [6, 7])->isEmpty()) {
                throw ValidationException::withMessages([
                    'akun_debet_id' => 'Pilih dua akun aktif yang berbeda, dengan minimal satu akun pendapatan atau operasional.',
                ]);
            }

            $jurnalService->post([
                'tanggal' => $data['tanggal'],
                'source_type' => 'penyesuaian_tutup_buku',
                'source_id' => $tahun,
                'keterangan' => $data['keterangan'],
                'idempoten_kunci' => 'penyesuaian_tutup_buku:' . $tahun . ':' . $data['referensi'],
            ], [
                ['akun_detail_id' => $data['akun_debet_id'], 'debet' => $data['jumlah'], 'kode' => 'pytbt'],
                ['akun_detail_id' => $data['akun_kredit_id'], 'kredit' => $data['jumlah'], 'kode' => 'pytbt'],
            ]);
        });
    }

    public function tutup(int $tahun, int $akunModalId, ?int $userId): void
    {
        DB::transaction(function () use ($tahun, $akunModalId, $userId) {
            $this->pastikanTahunMasihTerbuka($tahun);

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

    private function pastikanTahunMasihTerbuka(int $tahun): void
    {
        $this->kunciTahun($tahun);
        if (DB::table('tutup_buku_tahunans')->where('tahun', $tahun)->exists()
            || DB::table('tutup_laporan_tahunans')->where('tahun', $tahun)->whereNotNull('akun_modal_id')->exists()) {
            throw ValidationException::withMessages(['tahun' => 'Tahun ini sudah ditutup.']);
        }
    }

    private function kunciTahun(int $tahun): void
    {
        if ($tahun !== (int) now()->year - 1) {
            throw ValidationException::withMessages(['tahun' => 'Hanya periode tahun sebelumnya yang dapat diproses.']);
        }

        // Gunakan kunci yang sama agar penyesuaian dan penutupan tidak berjalan bersamaan.
        if (!DB::table('akun_kategoris')->where('id', 5)->lockForUpdate()->first()) {
            throw ValidationException::withMessages(['akun_modal_id' => 'Kategori modal tidak ditemukan.']);
        }
    }
}
