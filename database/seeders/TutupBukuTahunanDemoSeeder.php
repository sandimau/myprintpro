<?php

namespace Database\Seeders;

use App\Services\TutupBukuTahunanService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Data uji lokal saja. Jalankan manual, jangan daftarkan di DatabaseSeeder. */
class TutupBukuTahunanDemoSeeder extends Seeder
{
    public function run(): void
    {
        $connection = DB::connection();
        $host = $connection->getConfig('host');
        if (!in_array($host, ['127.0.0.1', 'localhost', '::1'], true)
            || $connection->getDatabaseName() !== 'myprintpro'
            || (int) now()->year !== 2026) {
            throw new RuntimeException('Seeder demo hanya untuk database lokal myprintpro pada tahun 2026.');
        }

        DB::transaction(function () {
            if (DB::table('tutup_buku_tahunans')->where('tahun', 2025)->exists()
                || DB::table('akun_details')->where('nama', 'like', 'DEMO TUTUP BUKU %')->exists()
                || app(TutupBukuTahunanService::class)->saldoSementara(2025)->isNotEmpty()) {
                throw new RuntimeException('Demo dibatalkan: data demo sudah ada, tahun telah ditutup, atau ada saldo asli 2025.');
            }

            $contoh = [
                ['nama' => 'DEMO TUTUP BUKU - Pendapatan 2025', 'kategori' => 6, 'debet' => 0, 'kredit' => 1000000],
                ['nama' => 'DEMO TUTUP BUKU - Operasional 2025', 'kategori' => 7, 'debet' => 400000, 'kredit' => 0],
                ['nama' => 'DEMO TUTUP BUKU - Modal Tujuan', 'kategori' => 5, 'debet' => 0, 'kredit' => 0],
            ];

            foreach ($contoh as $item) {
                $saldo = $item['debet'] - $item['kredit'];
                $id = DB::table('akun_details')->insertGetId([
                    'nama' => $item['nama'],
                    'akun_kategori_id' => $item['kategori'],
                    'saldo' => $saldo,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                if ($saldo !== 0) {
                    DB::table('buku_besars')->insert([
                        'akun_detail_id' => $id,
                        'kode' => 'demo',
                        'ket' => 'Data uji tutup buku 2025',
                        'debet' => $item['debet'],
                        'kredit' => $item['kredit'],
                        'created_at' => '2025-12-15 12:00:00',
                        'updated_at' => '2025-12-15 12:00:00',
                    ]);
                }

                foreach ([2025, 2026] as $tahun) {
                    DB::table('akun_last_saldos')->insert([
                        'akun_detail_id' => $id,
                        'tahun' => $tahun,
                        'saldo' => $saldo,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }
        });
    }
}
