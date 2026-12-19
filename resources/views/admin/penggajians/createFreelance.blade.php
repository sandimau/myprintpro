@extends('layouts.app')

@section('title')
    Create Penggajians
@endsection

@section('content')
    <div class="card">
        <div class="card-header">
            tambah penggajian
        </div>

        <div class="card-body">
            <form method="POST" action="{{ route('penggajian.storeFreelance') }}" enctype="multipart/form-data">
                @csrf
                <input type="hidden" name="member_id" value="{{ $member->id }}">
                <div class="form-group mb-3">
                    <label class="control-label ">Nama</label>
                    <input readonly class="form-control" name="nama" id="nama" type="text"
                        value="{{ $member->nama_lengkap }}">
                </div>
                <div class="form-group mb-3">
                    <label class="control-label ">total lembur</label>
                    <div class="">
                        <span style="font-weight: 500">{{ $jmlLembur }} jam</span>
                        <input type="hidden" name="jam_lembur" value="{{ $jmlLembur }}">
                    </div>
                </div>
                @if($lembursBelumDibayar->isNotEmpty())
                    <div class="alert alert-info mb-3">
                        <strong>Lembur disetujui yang belum dibayar</strong>
                        <ul class="mb-0 mt-2 small">
                            @foreach($lembursBelumDibayar as $lembur)
                                <li>{{ $lembur->created_at ? $lembur->created_at->format('d/m/Y') : '-' }}
                                    — {{ $lembur->keterangan }} ({{ $lembur->jam }} jam)</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
                @if($jmlLembur > 0 && (int) $member->lembur <= 0)
                    <div class="alert alert-warning mb-3">
                        Tarif lembur freelance belum diisi. <a href="{{ route('freelance.edit', $member->id) }}">Isi tarif lembur</a> sebelum menyimpan penggajian.
                    </div>
                @endif
                @error('lembur')
                    <div class="alert alert-danger mb-3">{{ $message }}</div>
                @enderror
                <div class="form-group mb-3">
                    <label class="control-label ">tunjangan lembur</label>
                    <div class="">
                        <input readonly class="form-control" name="lembur" id="lembur" type="text"
                            value="{{ $totalLembur }}">
                    </div>
                </div>
                <div class="form-group mb-3">
                    <label class="control-label ">upah</label>
                    <div class="">
                        <input readonly class="form-control" name="upah" id="upah" type="text"
                            value="{{ $member->upah }}">
                    </div>
                </div>
                @if($jumlahHari > 0)
                    <div class="alert alert-info mb-3">
                        <strong>{{ $jumlahHari }} tagihan belum dibayar</strong>
                        (total upah: {{ number_format($totalTagihan) }})
                        <ul class="mb-0 mt-2 small">
                            @foreach ($tagihansBelumDibayar as $tagihan)
                                <li>{{ $tagihan->tanggal ? \Carbon\Carbon::parse($tagihan->tanggal)->format('d/m/Y') : '-' }}
                                    — {{ number_format($tagihan->nominal_upah) }}</li>
                            @endforeach
                        </ul>
                    </div>
                    <input type="hidden" id="total_tagihan" value="{{ $totalTagihan }}" data-ada-tagihan="1">
                @else
                    <input type="hidden" id="total_tagihan" value="0" data-ada-tagihan="0">
                @endif
                <div class="form-group mb-3">
                    <label class="control-label ">Jumlah hari</label>
                    <div class="">
                        <input oninput="getTotal()" class="form-control" name="jumlah_hari" id="jumlah_hari"
                            type="number" min="0" step="1" value="{{ $jumlahHari }}"
                            {{ $jumlahHari > 0 ? 'readonly' : '' }}>
                        @if($jumlahHari > 0)
                            <small class="text-muted">Diisi otomatis dari jumlah tagihan yang belum dibayar.</small>
                        @endif
                    </div>
                </div>
                <div class="form-group mb-3">
                    <label class="control-label" for="upah_sabtu">Upah Sabtu</label>
                    <input readonly class="form-control" id="upah_sabtu" type="number"
                        value="{{ $member->upah_sabtu ?? $member->upah }}">
                </div>
                @if($jumlahHari === 0)
                    <div class="form-group mb-3">
                        <label class="control-label" for="jumlah_hari_sabtu">Jumlah hari Sabtu</label>
                        <input oninput="getTotal()" class="form-control @error('jumlah_hari_sabtu') is-invalid @enderror"
                            name="jumlah_hari_sabtu" id="jumlah_hari_sabtu" type="number" min="0" step="1"
                            value="{{ old('jumlah_hari_sabtu', 0) }}">
                        @error('jumlah_hari_sabtu')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                        <small class="text-muted">Bagian dari jumlah hari di atas yang merupakan hari Sabtu.</small>
                        <div class="text-danger small mt-1 d-none" id="jumlah_hari_sabtu_error">
                            Jumlah hari Sabtu tidak boleh melebihi jumlah hari.
                        </div>
                    </div>
                @endif
                <div class="form-group mb-3">
                    <label class="control-label ">Nilai Lain2</label>
                    <input onchange="getTotal()" type="number" class="form-control" name="jumlah_lain" id="jumlah_lain"
                        value="0">
                </div>
                <div class="form-group mb-3">
                    <label class="control-label ">keterangan</label>
                    <input type="text" class="form-control" name="lain_lain" id="lain_lain">
                </div>
                <div class="form-group mb-3">
                    <label class="control-label" for="kasbon">potong kasbon</label>
                    <input oninput="getTotal()" type="number" class="form-control @error('kasbon') is-invalid @enderror"
                        name="kasbon" id="kasbon" value="{{ old('kasbon', $totalKasbon) }}" min="0"
                        max="{{ $saldoKasbon }}">
                    @error('kasbon')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                    <small class="text-muted">Saldo kasbon saat ini: {{ number_format($saldoKasbon) }}</small>
                </div>
                <div class="form-group mb-3">
                    <label class="control-label ">total</label>
                    <input readonly id="total" type="number" class="form-control" name="total">
                </div>
                <div class="form-group mb-3 mb-3">
                    <label for="akun_detail_id">dari rek</label>
                    <select class="form-select select2 {{ $errors->has('akun_detail_id') ? 'is-invalid' : '' }}"
                        name="akun_detail_id" id="akun_detail_id">
                        @foreach ($kas as $id => $entry)
                            <option value="{{ $id }}" {{ old('akun_detail_id') == $id ? 'selected' : '' }}>
                                {{ $entry }}</option>
                        @endforeach
                    </select>
                    @if ($errors->has('akun_detail_id'))
                        <div class="invalid-feedback">
                            {{ $errors->first('akun_detail_id') }}
                        </div>
                    @endif
                </div>
                <div class="form-group mb-3">
                    <button class="btn btn-danger" type="submit">
                        save
                    </button>
                </div>
            </form>
        </div>
    </div>
@endsection
@push('after-scripts')
    <style>
        .control-label {
            padding-bottom: 10px
        }

        input:read-only {
            background-color: rgb(218, 218, 218);
        }
        #total{
            background-color: rgb(203, 211, 247);
            font-weight: 600
        }
    </style>
    <script>
        function getTotal() {
            let upah = parseInt(document.getElementById("upah").value) || 0;
            let upahSabtu = parseInt(document.getElementById("upah_sabtu").value) || 0;
            let lembur = parseInt(document.getElementById("lembur").value) || 0;
            let jumlah_hari = parseInt(document.getElementById("jumlah_hari").value) || 0;
            let jumlahHariSabtuInput = document.getElementById("jumlah_hari_sabtu");
            let jumlahHariSabtu = parseInt(jumlahHariSabtuInput?.value) || 0;
            let errorSabtu = document.getElementById("jumlah_hari_sabtu_error");
            if (jumlahHariSabtuInput) {
                jumlahHariSabtuInput.max = Math.max(0, jumlah_hari);
                let melebihiJumlahHari = jumlahHariSabtu > jumlah_hari;
                if (errorSabtu) errorSabtu.classList.toggle('d-none', !melebihiJumlahHari);
                if (melebihiJumlahHari) jumlahHariSabtu = jumlah_hari;
            }
            let jumlah_lain = parseInt(document.getElementById("jumlah_lain").value) || 0;
            let kasbon = parseInt(document.getElementById("kasbon").value) || 0;
            let totalTagihan = parseInt(document.getElementById("total_tagihan").value) || 0;
            let totalSemua = document.getElementById('total');
            let adaTagihan = document.getElementById("total_tagihan").dataset.adaTagihan === '1';
            let upahTotal = adaTagihan ? totalTagihan : (upah * (jumlah_hari - jumlahHariSabtu) + upahSabtu * jumlahHariSabtu);
            let total = upahTotal + lembur + jumlah_lain - kasbon;
            totalSemua.value = total;
        }
        getTotal()
    </script>
@endpush
