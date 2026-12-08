<?php

namespace App\Http\Controllers\Cron;

use App\Http\Controllers\Controller;
use App\Models\Absensi;
use App\Models\Member;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

class AbsensiJamPulangController extends Controller
{
    /**
     * Endpoint untuk cron eksternal (mis. cron-job.org): melengkapi jam_pulang
     * pada absensi yang sudah dibuat dari data clock_in.
     *
     * API absensi mengembalikan baris clock_in dan clock_out pada satu payload:
     * { "attendances": [ { "type": "clock_out", "attendance_date": "...", "attendance_time": "...", "user": { "email": "..." } } ] }
     */
    public function __invoke(Request $request)
    {
        $expected = (string) config('app.cron_token');

        if ($expected !== '' && ! hash_equals($expected, (string) $request->query('token', ''))) {
            abort(403, 'Token cron tidak valid.');
        }

        $apiUrls = config('services.absensi.api_urls', []);
        if ($apiUrls === []) {
            return response()->json([
                'success' => false,
                'message' => 'Tidak ada URL API absensi yang dikonfigurasi (ABSENSI_API_URLS)',
                'updated' => 0,
            ], 500);
        }

        $attendances = [];
        $errors = [];

        foreach ($apiUrls as $url) {
            try {
                $response = Http::timeout(30)->get($url);
            } catch (\Throwable $e) {
                $errors[] = "{$url}: {$e->getMessage()}";
                continue;
            }

            if (! $response->successful()) {
                $errors[] = "{$url}: HTTP {$response->status()}";
                continue;
            }

            $data = $response->json();
            if (! is_array($data) || ! isset($data['attendances']) || ! is_array($data['attendances'])) {
                $errors[] = "{$url}: response bukan JSON absensi (key 'attendances' tidak ada)";
                continue;
            }

            $attendances = array_merge($attendances, $data['attendances']);
        }

        if ($attendances === [] && $errors !== []) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengambil data dari semua API absensi',
                'errors' => $errors,
                'updated' => 0,
            ], 502);
        }

        // Ambil jam pulang terbaru per email + tanggal.
        $jamPulangPerMember = [];
        foreach ($attendances as $row) {
            $userEmail = $row['user']['email'] ?? null;
            if (! $userEmail || empty($row['attendance_date'])) {
                continue;
            }

            $tanggal = Carbon::parse($row['attendance_date'])->format('Y-m-d');
            $type = strtolower((string) ($row['type'] ?? ''));
            $jamPulang = $row['clock_out'] ?? $row['jam_pulang'] ?? null;

            if ($jamPulang === null && in_array($type, ['clock_out', 'check_out', 'out', 'pulang'], true)) {
                $jamPulang = $row['attendance_time'] ?? null;
            }

            if (! $jamPulang) {
                continue;
            }

            $jamPulang = substr((string) $jamPulang, 0, 8);
            $key = $userEmail.'|'.$tanggal;

            if (! isset($jamPulangPerMember[$key]) || $jamPulang > $jamPulangPerMember[$key]['jam_pulang']) {
                $jamPulangPerMember[$key] = [
                    'email' => $userEmail,
                    'tanggal' => $tanggal,
                    'jam_pulang' => $jamPulang,
                ];
            }
        }

        $updated = 0;
        $emailTanpaMember = [];
        $absensiTidakDitemukan = [];

        foreach ($jamPulangPerMember as $item) {
            $member = Member::whereHas('user', function ($q) use ($item) {
                $q->where('email', $item['email']);
            })->first();

            if (! $member) {
                $emailTanpaMember[] = $item['email'];
                continue;
            }

            $absensi = Absensi::where('member_id', $member->id)
                ->whereDate('tanggal', $item['tanggal'])
                ->first();

            if (! $absensi) {
                $absensiTidakDitemukan[] = $item['email'].' ('.$item['tanggal'].')';
                continue;
            }

            if ($absensi->jam_pulang && $absensi->jam_pulang >= $item['jam_pulang']) {
                continue;
            }

            $absensi->update(['jam_pulang' => $item['jam_pulang']]);
            $updated++;
        }

        return response()->json([
            'success' => true,
            'message' => "{$updated} jam pulang berhasil diperbarui",
            'updated' => $updated,
            'sources' => count($apiUrls),
            'dilewati' => [
                'email_tidak_terhubung_member' => array_values(array_unique($emailTanpaMember)),
                'absensi_tidak_ditemukan' => $absensiTidakDitemukan,
            ],
            'errors' => $errors,
        ]);
    }
}
