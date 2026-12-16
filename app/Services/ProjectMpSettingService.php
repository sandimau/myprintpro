<?php

namespace App\Services;

use App\Models\Pemproses;
use App\Models\ProjectMp;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ProjectMpSettingService
{
    public function report(): Collection
    {
        $selesai = $this->completedDetails()
            ->whereIn('detail.project_id', ProjectMp::select('project_mps.id')->toBase());
        $total = (clone $selesai)->selectRaw('COUNT(DISTINCT detail.project_id) as jumlah');

        return $selesai->crossJoinSub($total, 'total')
            ->groupBy('p.id', 'p.nama', 'total.jumlah')
            ->select('p.id', 'p.nama', 'total.jumlah as total')
            ->selectRaw('COUNT(DISTINCT detail.project_id) as selesai')
            ->orderByDesc('selesai')
            ->orderBy('p.nama')
            ->get();
    }

    public function orders(?Pemproses $pemproses = null): LengthAwarePaginator
    {
        $selesai = $this->completedDetails();
        $projectIds = (clone $selesai)->select('detail.project_id');
        if ($pemproses) {
            $projectIds->where('p.id', $pemproses->id);
        }

        $orders = ProjectMp::query()
            ->whereIn('project_mps.id', $projectIds)
            ->orderByDesc('project_mps.created_at')
            ->orderByDesc('project_mps.id')
            ->paginate(25, ['id', 'nota', 'konsumen', 'created_at']);

        $pemprosesPerOrder = $selesai->whereIn('detail.project_id', $orders->pluck('id'))
            ->select('detail.project_id', 'p.nama')
            ->distinct()
            ->orderBy('p.nama')
            ->get()
            ->groupBy('project_id');

        return $orders->through(fn (ProjectMp $order) => $order->setAttribute(
            'pemproses_setting',
            $pemprosesPerOrder->get($order->id, collect())->pluck('nama')->implode(', ')
        ));
    }

    private function completedDetails(): Builder
    {
        $statusSelesai = ['Beres', 'finish'];

        return DB::table('project_mp_details as detail')
            ->join('produksis as posisi', 'posisi.id', '=', 'detail.produksi_id')
            ->join('pemproses as p', 'p.id', '=', 'detail.pemproses_id')
            ->whereIn('posisi.nama', $statusSelesai)
            ->where('p.kategori', Pemproses::KATEGORI_SETTING)
            ->whereNotExists(function ($query) use ($statusSelesai) {
                $query->from('project_mp_details as item')
                    ->leftJoin('produksis as status', 'status.id', '=', 'item.produksi_id')
                    ->whereColumn('item.project_id', 'detail.project_id')
                    ->where(function ($belumSelesai) use ($statusSelesai) {
                        $belumSelesai->whereNull('status.nama')
                            ->orWhereNotIn('status.nama', [...$statusSelesai, 'batal']);
                    });
            });
    }
}
