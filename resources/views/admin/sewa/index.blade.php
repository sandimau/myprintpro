@extends('layouts.app')

@section('title', 'Sewa')

@section('content')
    <div class="container-fluid">
        @include('layouts.includes.messages')
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <div>
                    <h5 class="mb-1">Sewa</h5>
                    <span class="text-muted">Saldo sewa dibayar di muka: Rp {{ number_format($saldo, 0, ',', '.') }}</span>
                </div>
                <a href="{{ route('sewa.create') }}" class="btn btn-primary">Tambah Sewa</a>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-striped align-middle">
                        <thead>
                            <tr>
                                <th>Produk</th>
                                <th>Supplier</th>
                                <th>Tanggal Mulai</th>
                                <th>Lama Sewa</th>
                                <th class="text-end">Total (Rp)</th>
                                <th class="text-end">Saldo (Rp)</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($kontrak as $sewa)
                                <tr>
                                    <td>
                                        <a href="{{ route('sewa.show', $sewa) }}">
                                            {{ trim($sewa->produk?->produkModel?->nama . ' ' . $sewa->produk?->nama) ?: 'Sewa #' . $sewa->id }}
                                        </a>
                                    </td>
                                    <td>{{ $sewa->kontak?->nama ?? '-' }}</td>
                                    <td>{{ $sewa->tanggal_mulai->format('d/m/Y') }}</td>
                                    <td>{{ $sewa->waktu_sewa }} bulan</td>
                                    <td class="text-end">{{ number_format($sewa->harga, 0, ',', '.') }}</td>
                                    <td class="text-end">{{ number_format($sewa->saldo, 0, ',', '.') }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="text-center text-muted">Belum ada sewa.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                {{ $kontrak->links() }}
            </div>
        </div>
    </div>
@endsection
