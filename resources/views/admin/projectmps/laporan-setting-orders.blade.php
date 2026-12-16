@extends('layouts.app')

@section('title', 'Detail Order Selesai Setting Marketplace')

@section('content')
    <div class="container-fluid">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
            <h1 class="h4 mb-0">Detail Order Selesai &middot; {{ $pemproses?->nama ?? 'Semua Pemproses Setting' }}</h1>
            <a href="{{ route('laporan.settingMarketplace') }}" class="btn btn-outline-secondary btn-sm">
                Kembali ke Ringkasan
            </a>
        </div>

        <div class="card mb-3">
            <div class="card-body">
                <p class="small fw-semibold">Total: {{ number_format($orders->total(), 0, ',', '.') }} order</p>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead>
                            <tr>
                                <th scope="col">Nota</th>
                                <th scope="col">Tanggal order</th>
                                <th scope="col">Konsumen</th>
                                <th scope="col">Pemproses Setting</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($orders as $order)
                                <tr>
                                    <th scope="row">
                                        <a href="{{ route('projectmp.detail', $order->id) }}">
                                            {{ $order->nota ?: 'Order #' . $order->id }}
                                        </a>
                                    </th>
                                    <td class="text-nowrap">{{ $order->created_at?->format('d/m/Y') ?? '-' }}</td>
                                    <td>{{ $order->konsumen ?: '-' }}</td>
                                    <td>{{ $order->pemproses_setting ?: '-' }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="text-center text-muted py-4">Tidak ada detail order untuk ditampilkan.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($orders->hasPages())
                    <div class="mt-3">
                        {{ $orders->links() }}
                    </div>
                @endif
            </div>
        </div>
    </div>
@endsection
