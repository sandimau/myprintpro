@extends('layouts.app')

@section('title', 'Riwayat Sewa')

@section('content')
    <div class="container-fluid">
        @include('layouts.includes.messages')
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0">Riwayat Sewa #{{ $sewa->id }}</h5>
                <a href="{{ route('sewa.index') }}" class="btn btn-secondary">Kembali</a>
            </div>
            <div class="card-body">
                <dl class="row">
                    <dt class="col-sm-3">Produk</dt>
                    <dd class="col-sm-9">{{ trim($sewa->produk?->produkModel?->nama . ' ' . $sewa->produk?->nama) ?: '-' }}</dd>
                    <dt class="col-sm-3">Supplier</dt>
                    <dd class="col-sm-9">{{ $sewa->kontak?->nama ?? '-' }}</dd>
                    <dt class="col-sm-3">Mulai / Durasi</dt>
                    <dd class="col-sm-9">{{ $sewa->tanggal_mulai->format('d/m/Y') }} / {{ $sewa->waktu_sewa }} bulan</dd>
                    <dt class="col-sm-3">Pembayaran</dt>
                    <dd class="col-sm-9">{{ $sewa->akunDetail?->nama ?? 'Hutang' }}</dd>
                    <dt class="col-sm-3">Keterangan</dt>
                    <dd class="col-sm-9">{{ $sewa->keterangan ?: '-' }}</dd>
                </dl>

                <div class="table-responsive">
                    <table class="table table-striped">
                        <thead>
                            <tr>
                                <th>Tanggal</th>
                                <th>Mutasi</th>
                                <th>Jurnal</th>
                                <th class="text-end">Debit (Rp)</th>
                                <th class="text-end">Kredit (Rp)</th>
                                <th class="text-end">Saldo (Rp)</th>
                            </tr>
                        </thead>
                        <tbody>
                            @php($saldoBerjalan = 0)
                            @foreach ($details as $detail)
                                @php($saldoBerjalan += $detail->debet - $detail->kredit)
                                <tr>
                                    <td>{{ $detail->tanggal->format('d/m/Y') }}</td>
                                    <td>{{ $detail->kode === 'sld' ? 'Saldo awal' : 'Amortisasi' }}</td>
                                    <td>{{ $detail->jurnal?->nomor ?? '-' }}</td>
                                    <td class="text-end">{{ number_format($detail->debet, 0, ',', '.') }}</td>
                                    <td class="text-end">{{ number_format($detail->kredit, 0, ',', '.') }}</td>
                                    <td class="text-end">{{ number_format($saldoBerjalan, 0, ',', '.') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection
