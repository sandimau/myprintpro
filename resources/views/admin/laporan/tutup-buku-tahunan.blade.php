@extends('layouts.app')

@section('content')
<div class="container-fluid">
    <h3>Tutup Buku Tahunan — {{ $tahun }}</h3>
    <div class="alert alert-warning">
        Hanya saldo buku besar kategori pendapatan dan operasional yang ditutup.
        Kas/marketplace, piutang, stok, dan transaksi order tidak diubah.
        Ini <strong>bukan</strong> total laba rugi dari laporan penjualan dan biaya; rekonsiliasi dahulu sebelum menutup.
        Jurnal dicatat pada tanggal pelaksanaan, bukan dimundurkan ke tahun lalu.
        Perubahan transaksi historis setelah penutupan tidak otomatis mengoreksi jurnal ini.
    </div>
    @if ($errors->any())
        <div class="alert alert-danger">{{ $errors->first() }}</div>
    @endif
    <div class="card mb-4"><div class="card-body">
        <h5>Saldo akun sementara sampai 31 Desember {{ $tahun }}</h5>
        <table class="table table-striped">
            <thead><tr><th>Akun</th><th>Kategori</th><th class="text-end">Saldo debet - kredit</th></tr></thead>
            <tbody>
            @forelse ($saldos as $item)
                <tr><td>{{ $item->nama }}</td><td>{{ $item->kategori }}</td>
                    <td class="text-end">Rp {{ number_format($item->saldo, 0, ',', '.') }}</td></tr>
            @empty
                <tr><td colspan="3">Tidak ada saldo yang perlu ditutup.</td></tr>
            @endforelse
            </tbody>
            <tfoot><tr><th colspan="2">Laba/rugi buku besar (bukan laporan laba rugi)</th>
                <th class="text-end">Rp {{ number_format(-$saldos->sum('saldo'), 0, ',', '.') }}</th></tr></tfoot>
        </table>
        @if (!$riwayat->contains('tahun', $tahun) && $saldos->isNotEmpty() && $modal->isNotEmpty())
            <form method="POST" action="{{ route('tutup-buku-tahunan.store') }}">
                @csrf
                <input type="hidden" name="tahun" value="{{ $tahun }}">
                <div class="mb-3"><label for="akun_modal_id" class="form-label">Akun modal tujuan</label>
                    <select name="akun_modal_id" id="akun_modal_id" class="form-select" required>
                        <option value="">Pilih akun modal</option>
                        @foreach ($modal as $akun)
                            <option value="{{ $akun->id }}" @selected(old('akun_modal_id') == $akun->id)>{{ $akun->nama }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-check mb-3"><input type="checkbox" name="konfirmasi" value="1" id="konfirmasi" class="form-check-input" required>
                    <label for="konfirmasi" class="form-check-label">Saya sudah merekonsiliasi saldo buku besar dan memahami jurnal tidak dapat dijalankan dua kali.</label></div>
                <button type="submit" class="btn btn-danger" onclick="return confirm('Tutup saldo buku besar tahun {{ $tahun }}?')">Tutup Buku {{ $tahun }}</button>
            </form>
        @endif
    </div></div>
    <h5>Riwayat penutupan</h5>
    <table class="table table-striped"><thead><tr><th>Tahun</th><th>Dicatat</th><th>Modal tujuan</th><th>Laba/rugi buku besar</th></tr></thead><tbody>
        @forelse ($riwayat as $item)
            <tr><td>{{ $item->tahun }}</td><td>{{ $item->created_at }}</td><td>{{ $item->nama_modal }}</td>
                <td>Rp {{ number_format($item->laba_buku_besar, 0, ',', '.') }}</td></tr>
        @empty
            <tr><td colspan="4">Belum ada penutupan.</td></tr>
        @endforelse
    </tbody></table>
</div>
@endsection
