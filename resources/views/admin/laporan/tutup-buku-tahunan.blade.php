@extends('layouts.app')

@section('content')
<div class="container-fluid">
    <h3>Tutup Buku Tahunan — {{ $tahun }}</h3>
    @if ($errors->any())
        <div class="alert alert-danger">{{ $errors->first() }}</div>
    @endif
    @if (session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    <div class="card mb-4"><div class="card-body">
        <h5>Laporan Laba Rugi {{ $arsipLaporan->tahun ?? $tahun }} — Semua Cabang</h5>
        <p>Laba/rugi bersih dari penutupan ini masuk ke akun modal sebagai laba ditahan di Neraca.</p>
        <dl class="row">
            @foreach ([
                'omzet' => 'Omzet',
                'hpp' => 'Modal penjualan (HPP)',
                'total_potonganMP' => 'Potongan marketplace',
                'opname' => 'Opname',
                'beban' => 'Operasional',
                'bebanSewa' => 'Beban sewa',
                'gaji' => 'Penggajian',
                'tunjangan' => 'Tunjangan',
                'total_komplain' => 'Kerugian komplain',
                'totalGagalProduksi' => 'Kerugian gagal produksi',
                'labaBersih' => 'Laba/rugi bersih',
            ] as $pos => $label)
                <dt class="col-7">{{ $label }}</dt>
                <dd class="col-5 text-end">Rp {{ number_format($laporan[$pos], 0, ',', '.') }}</dd>
            @endforeach
        </dl>
        @if ($arsipLaporan)
            <p class="mb-0">Laporan ditutup pada {{ $arsipLaporan->created_at }}.</p>
            @if ($arsipLaporan->akun_modal_id)
                <a href="{{ route('akundetail.bukubesar', $arsipLaporan->akun_modal_id) }}">Lihat pada akun modal</a>
            @endif
            @if ((int) $arsipLaporan->tahun !== $tahun)
                <a href="{{ route('tutup-buku-tahunan.index') }}">Kembali ke laporan {{ $tahun }}</a>
            @endif
        @endif
        @if (!$laporanMasukModal && (int) ($arsipLaporan->tahun ?? $tahun) === $tahun)
            @if ($riwayat->contains('tahun', $tahun) || $saldos->isNotEmpty())
                <p class="mb-0">Gunakan jalur buku besar di bawah karena periode ini memiliki saldo atau riwayat jurnal penutupan.</p>
            @elseif ($modal->isEmpty())
                <p class="mb-0">Tambahkan akun modal aktif untuk menyimpan laba/rugi tahun ini.</p>
            @else
                <form method="POST" action="{{ route('tutup-buku-tahunan.laporan.store') }}">
                    @csrf
                    <input type="hidden" name="tahun" value="{{ $tahun }}">
                    <input type="hidden" name="versi_laporan" value="{{ $versiLaporan }}">
                    @if ($modal->count() === 1)
                        <input type="hidden" name="akun_modal_laporan_id" value="{{ $modal->first()->id }}">
                        <p>Akun tujuan: <strong>{{ $modal->first()->nama }}</strong></p>
                    @else
                        <div class="mb-3">
                            <label for="akun_modal_laporan_id" class="form-label">Akun modal tujuan</label>
                            <select name="akun_modal_laporan_id" id="akun_modal_laporan_id" class="form-select" required>
                                <option value="">Pilih akun modal</option>
                                @foreach ($modal as $akun)
                                    <option value="{{ $akun->id }}" @selected(old('akun_modal_laporan_id') == $akun->id)>{{ $akun->nama }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endif
                    <button type="submit" class="btn btn-primary">Tutup Buku {{ $tahun }}</button>
                </form>
            @endif
        @endif
        @if ($riwayatLaporan->isNotEmpty())
            <p class="mt-3 mb-0">Arsip laporan:
                @foreach ($riwayatLaporan as $item)
                    <a class="me-2" href="{{ route('tutup-buku-tahunan.index', ['laporan' => $item->tahun]) }}">{{ $item->tahun }}</a>
                @endforeach
            </p>
        @endif
    </div></div>
    @if ($saldos->isNotEmpty() || $riwayat->isNotEmpty())
    <details class="mb-4" @if ($errors->any() && !$errors->has('versi_laporan') && !$errors->has('akun_modal_laporan_id')) open @endif>
    <summary class="mb-3">Jurnal penutupan buku besar</summary>
    <div class="alert alert-warning">
        Jurnal penutupan hanya memindahkan saldo akun pendapatan dan operasional ke akun modal, pada tanggal pelaksanaan.
        Kas, marketplace, piutang, stok, dan order tidak diubah. Rekonsiliasi dahulu; perubahan transaksi historis tidak otomatis mengoreksi jurnal ini.
    </div>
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
        @if ($laporanMasukModal)
            <p class="mb-0">Laba/rugi {{ $tahun }} sudah disimpan ke modal melalui penutupan laporan.</p>
        @elseif (!$riwayat->contains('tahun', $tahun) && $saldos->isNotEmpty() && $modal->isNotEmpty())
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
                <button type="submit" class="btn btn-danger" onclick="return confirm('Tutup saldo buku besar tahun {{ $tahun }}?')">Tutup Buku Besar {{ $tahun }}</button>
            </form>
        @elseif ($riwayat->contains('tahun', $tahun))
            <p class="mb-0">Tahun {{ $tahun }} sudah ditutup.</p>
        @elseif ($saldos->isEmpty())
            <p class="mb-0">Tombol tutup buku tersedia setelah ada saldo pendapatan atau operasional yang perlu ditutup.</p>
        @else
            <p class="mb-0">Tombol tutup buku tersedia setelah ada akun modal aktif.</p>
        @endif
    </div></div>
    @if (!$laporanMasukModal && !$riwayat->contains('tahun', $tahun))
        <div class="card mb-4"><div class="card-body">
            <h5>Jurnal penyesuaian {{ $tahun }}</h5>
            <p>Gunakan hasil rekonsiliasi untuk mencatat penyesuaian yang masih diperlukan. Pilih minimal satu akun pendapatan atau operasional dan jangan catat ulang mutasi kas atau marketplace yang sudah masuk.</p>
            <form method="POST" action="{{ route('tutup-buku-tahunan.penyesuaian.store') }}">
                @csrf
                <input type="hidden" name="referensi" value="{{ old('referensi', $referensiPenyesuaian) }}">
                <div class="mb-3">
                    <label for="tanggal" class="form-label">Tanggal jurnal</label>
                    <input type="date" name="tanggal" id="tanggal" class="form-control"
                        min="{{ $tahun }}-01-01" max="{{ $tahun }}-12-31" value="{{ old('tanggal', $tahun . '-12-31') }}" required>
                </div>
                @foreach (['akun_debet_id' => 'Akun debet', 'akun_kredit_id' => 'Akun kredit'] as $field => $label)
                    <div class="mb-3">
                        <label for="{{ $field }}" class="form-label">{{ $label }}</label>
                        <select name="{{ $field }}" id="{{ $field }}" class="form-select" required>
                            <option value="">Pilih akun</option>
                            @foreach ($akunPenyesuaian as $akun)
                                <option value="{{ $akun->id }}" @selected(old($field) == $akun->id)>{{ $akun->kategori }} — {{ $akun->nama }}</option>
                            @endforeach
                        </select>
                    </div>
                @endforeach
                <div class="mb-3">
                    <label for="jumlah" class="form-label">Jumlah (Rp)</label>
                    <input type="number" name="jumlah" id="jumlah" class="form-control" min="1" max="2147483647"
                        value="{{ old('jumlah') }}" required>
                </div>
                <div class="mb-3">
                    <label for="keterangan" class="form-label">Keterangan dan referensi dokumen</label>
                    <input type="text" name="keterangan" id="keterangan" class="form-control" maxlength="255"
                        value="{{ old('keterangan') }}" required>
                </div>
                <div class="form-check mb-3">
                    <input type="checkbox" name="rekonsiliasi" value="1" id="rekonsiliasi" class="form-check-input" required>
                    <label for="rekonsiliasi" class="form-check-label">Akun dan jumlah sudah dicocokkan dengan dokumen pendukung.</label>
                </div>
                <button type="submit" class="btn btn-primary">Simpan Jurnal Penyesuaian</button>
            </form>
        </div></div>
    @endif
    <h5>Riwayat penutupan</h5>
    <table class="table table-striped"><thead><tr><th>Tahun</th><th>Dicatat</th><th>Modal tujuan</th><th>Laba/rugi buku besar</th></tr></thead><tbody>
        @forelse ($riwayat as $item)
            <tr><td>{{ $item->tahun }}</td><td>{{ $item->created_at }}</td><td>{{ $item->nama_modal }}</td>
                <td>Rp {{ number_format($item->laba_buku_besar, 0, ',', '.') }}</td></tr>
        @empty
            <tr><td colspan="4">Belum ada penutupan.</td></tr>
        @endforelse
    </tbody></table>
    </details>
    @endif
</div>
@endsection
