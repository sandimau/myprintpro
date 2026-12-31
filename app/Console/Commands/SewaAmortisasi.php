<?php

namespace App\Console\Commands;

use App\Services\Accounting\SewaService;
use Illuminate\Console\Command;

class SewaAmortisasi extends Command
{
    protected $signature = 'sewa:amortisasi';

    protected $description = 'Posting beban sewa untuk bulan yang sudah jatuh tempo';

    public function handle(SewaService $service): int
    {
        $hasil = $service->amortisasi();
        $this->info("Jurnal sewa diposting: {$hasil['diproses']}; kontrak gagal: {$hasil['gagal']}.");

        return $hasil['gagal'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
