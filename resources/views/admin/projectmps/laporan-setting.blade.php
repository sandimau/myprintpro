@extends('layouts.app')

@section('title', 'Laporan Pengerjaan Setting Marketplace')

@section('content')
    <div class="container-fluid">
        <h1 class="h4 mb-3">Laporan Pengerjaan Setting Marketplace</h1>

        @include('layouts.includes.messages')

        <div class="card mb-3">
            <div class="card-body">
                <h2 class="h6">Ringkasan &middot; {{ $cabangAktif->nama ?? 'Semua cabang' }}</h2>
                <p class="text-muted small">
                    Hanya order yang seluruh produk aktifnya berstatus Beres atau finish yang masuk laporan.
                    Persentase dihitung dari jumlah order selesai per
                    pemproses dibagi total order selesai yang punya pemproses Setting. Satu order bisa masuk ke beberapa
                    pemproses jika produknya ditangani orang berbeda.
                </p>
                <p class="small fw-semibold">Total order selesai dengan pemproses Setting:
                    @if ($baris->isNotEmpty())
                        <a href="{{ route('laporan.settingMarketplace.orders') }}">
                            {{ number_format($baris->first()->total, 0, ',', '.') }}
                        </a>
                    @else
                        0
                    @endif
                </p>

                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead>
                            <tr>
                                <th scope="col">Pemproses</th>
                                <th scope="col" class="text-end">Order selesai</th>
                                <th scope="col" class="text-end">Persentase dari total</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($baris as $pemproses)
                                <tr>
                                    <th scope="row">{{ $pemproses->nama }}</th>
                                    <td class="text-end">
                                        <a href="{{ route('laporan.settingMarketplace.orders', ['pemproses' => $pemproses->id]) }}"
                                            aria-label="Lihat order selesai {{ $pemproses->nama }}">
                                            {{ number_format($pemproses->selesai, 0, ',', '.') }}
                                        </a>
                                    </td>
                                    <td class="text-end">{{ number_format(100 * $pemproses->selesai / $pemproses->total, 1, ',', '.') }}%</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="3" class="text-center text-muted py-4">
                                        Belum ada order selesai dengan pemproses Setting.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection
