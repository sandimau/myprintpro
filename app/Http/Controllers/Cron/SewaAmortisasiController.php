<?php

namespace App\Http\Controllers\Cron;

use App\Http\Controllers\Controller;
use App\Services\Accounting\SewaService;

class SewaAmortisasiController extends Controller
{
    public function __invoke(SewaService $service)
    {
        $hasil = $service->amortisasi();

        return response()->json($hasil, $hasil['gagal'] > 0 ? 500 : 200);
    }
}
