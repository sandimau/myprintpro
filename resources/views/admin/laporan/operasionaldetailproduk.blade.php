@extends('layouts.app')

@section('title')
    Detail Transaksi Produk
@endsection

@section('content')
    <div class="bg-light rounded">
        <div class="card">
            <div class="card-header">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div>
                        <h5 class="mb-1">{{ $produk->produk }}</h5>
                        <div class="text-muted small">
                            {{ $produk->kategori_utama }} / {{ $produk->kategori }}
                        </div>
                    </div>
                    <a href="{{ url('admin/operasionaldetail') }}?bulan={{ $selected_bulan }}&kategori={{ $selected_kategori }}"
                        class="btn btn-secondary">Kembali</a>
                </div>
            </div>
            <div class="card-body">
                @include('layouts.includes.messages')

                <form action="{{ route('laporan.operasionaldetail.produk', $produk->produk_id) }}" method="get"
                    class="d-flex gap-2 align-items-center mb-3">
                    <label for="bulan" class="form-label mb-0">Bulan</label>
                    <select name="bulan" id="bulan" class="form-control w-auto">
                        @foreach ($bulan as $key => $value)
                            <option value="{{ $key }}" {{ $key == ($selected_bulan ?? date('Y-m')) ? 'selected' : '' }}>
                                {{ $value }}</option>
                        @endforeach
                    </select>
                    <button type="submit" class="btn btn-primary">Filter</button>
                </form>

                <div class="row g-3 mb-3">
                    <div class="col-md-4">
                        <div class="border rounded h-100 p-3">
                            <div class="text-muted small mb-1">Jumlah Transaksi</div>
                            <div class="fw-semibold">{{ number_format($transaksi->count(), 0, ',', '.') }}</div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="border rounded h-100 p-3">
                            <div class="text-muted small mb-1">Total Qty</div>
                            <div class="fw-semibold">{{ number_format($total_qty, 0, ',', '.') }}</div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="border rounded h-100 p-3">
                            <div class="text-muted small mb-1">Total Belanja</div>
                            <div class="fw-semibold text-primary">Rp {{ number_format($total_belanja, 0, ',', '.') }}</div>
                        </div>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="table table-striped">
                        <thead>
                            <tr>
                                <th>Tanggal</th>
                                <th>Nota</th>
                                <th>Supplier</th>
                                <th>Cabang</th>
                                <th class="text-end">Qty</th>
                                <th class="text-end">Harga Satuan</th>
                                <th class="text-end">Subtotal</th>
                                <th>Keterangan</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($transaksi as $item)
                                <tr>
                                    <td class="text-nowrap">
                                        {{ \Carbon\Carbon::parse($item->tanggal_beli ?? $item->created_at)->format('d-m-Y') }}
                                    </td>
                                    <td class="text-nowrap">{{ $item->nota ?: '-' }}</td>
                                    <td>{{ $item->supplier ?: '-' }}</td>
                                    <td>{{ $item->cabang ?: '-' }}</td>
                                    <td class="text-end">{{ number_format($item->jumlah, 0, ',', '.') }}</td>
                                    <td class="text-end text-nowrap">Rp {{ number_format($item->harga, 0, ',', '.') }}</td>
                                    <td class="text-end text-nowrap fw-semibold">Rp {{ number_format($item->subtotal, 0, ',', '.') }}</td>
                                    <td class="text-break">{{ $item->keterangan ?: '-' }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="8" class="text-center text-muted py-4">Tidak ada transaksi pada bulan ini.</td>
                                </tr>
                            @endforelse
                        </tbody>
                        <tfoot class="table-light">
                            <tr>
                                <th colspan="4" class="text-end">Total Keseluruhan</th>
                                <th class="text-end">{{ number_format($total_qty, 0, ',', '.') }}</th>
                                <th></th>
                                <th class="text-end text-nowrap">Rp {{ number_format($total_belanja, 0, ',', '.') }}</th>
                                <th></th>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('after-scripts')
    <script>
        $(document).ready(function() {
            $('#bulan').on('change', function() {
                $(this).closest('form').submit();
            });
        });
    </script>
@endpush
