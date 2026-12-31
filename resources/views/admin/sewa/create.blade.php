@extends('layouts.app')

@section('title', 'Tambah Sewa')

@section('content')
    <div class="container-fluid">
        @include('layouts.includes.messages')

        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0">Tambah Sewa</h5>
                <a href="{{ route('sewa.index') }}" class="btn btn-secondary">Kembali</a>
            </div>
            <div class="card-body">
                <form method="POST" action="{{ route('sewa.store') }}">
                    @csrf
                    <div class="row g-3">
                        @foreach ([
                            ['kontak_id', 'Supplier', route('order.supplier'), $supplier?->nama],
                            ['produk_id', 'Produk', route('order.produkBeli'), $produk ? trim($produk->produkModel?->nama . ' ' . $produk->nama) : null],
                        ] as [$name, $label, $url, $selected])
                            <div class="col-md-6">
                                <label class="form-label" for="cari-{{ $name }}">{{ $label }}</label>
                                <div class="autocomplete sewa-autocomplete" data-url="{{ $url }}">
                                    <input class="autocomplete-input" id="cari-{{ $name }}" type="text"
                                        value="{{ $selected }}" placeholder="Cari {{ strtolower($label) }}" required>
                                    <ul class="autocomplete-result-list"></ul>
                                    <input type="hidden" name="{{ $name }}" value="{{ $selected ? old($name) : '' }}">
                                </div>
                                @error($name)
                                    <div class="text-danger small mt-1">{{ $message }}</div>
                                @enderror
                            </div>
                        @endforeach

                        <div class="col-md-4">
                            <label class="form-label" for="tanggal_mulai">Tanggal Mulai</label>
                            <input class="form-control" type="date" id="tanggal_mulai" name="tanggal_mulai"
                                value="{{ old('tanggal_mulai', now()->toDateString()) }}" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="waktu_sewa">Lama Sewa (bulan)</label>
                            <input class="form-control" type="number" id="waktu_sewa" name="waktu_sewa"
                                min="1" max="1200" value="{{ old('waktu_sewa', 1) }}" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="harga">Total Sewa (Rp)</label>
                            <input class="form-control" type="number" id="harga" name="harga"
                                min="1" max="2147483647" value="{{ old('harga') }}" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="pembayaran">Pembayaran</label>
                            <select class="form-select" name="pembayaran" id="pembayaran">
                                <option value="tunai" @selected(old('pembayaran', 'tunai') === 'tunai')>Tunai</option>
                                <option value="hutang" @selected(old('pembayaran') === 'hutang')>Hutang</option>
                            </select>
                        </div>
                        <div class="col-md-6" id="kas-sewa">
                            <label class="form-label" for="akun_detail_id">Akun Kas</label>
                            <select class="form-select" name="akun_detail_id" id="akun_detail_id">
                                <option value="">Pilih kas</option>
                                @foreach ($kas as $akun)
                                    <option value="{{ $akun->id }}" @selected(old('akun_detail_id') == $akun->id)>{{ $akun->nama }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="keterangan">Keterangan</label>
                            <textarea class="form-control" name="keterangan" id="keterangan" rows="2"
                                maxlength="255">{{ old('keterangan') }}</textarea>
                            <div class="form-text">Beban diakui setiap akhir bulan, mulai dari bulan pertama sewa.</div>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary mt-3">Simpan Sewa</button>
                </form>
            </div>
        </div>
    </div>
@endsection

@push('after-scripts')
    <link rel="stylesheet" href="{{ asset('js/autocomplete.css') }}">
    <script src="{{ asset('js/autocomplete.min.js') }}"></script>
    <script>
        document.querySelectorAll('.sewa-autocomplete').forEach(wrapper => {
            const input = wrapper.querySelector('input[type="text"]');
            const id = wrapper.querySelector('input[type="hidden"]');
            const label = result => [result.kategori, result.nama, result.varian || result.perusahaan]
                .filter(Boolean).join(' - ');

            input.addEventListener('input', () => {
                id.value = '';
                input.setCustomValidity(input.value ? 'Pilih hasil dari daftar pencarian.' : '');
            });

            new Autocomplete(wrapper, {
                search: text => {
                    if (!text.trim()) return [];
                    const url = new URL(wrapper.dataset.url);
                    url.searchParams.set('q', text.trim());
                    return fetch(url).then(response => response.ok ? response.json() : []).catch(() => []);
                },
                getResultValue: label,
                renderResult: (result, attributes) => {
                    const text = document.createElement('span');
                    text.textContent = label(result);
                    return `<li ${attributes}>${text.innerHTML}</li>`;
                },
                onSubmit: result => {
                    if (!result) return;
                    id.value = result.id;
                    input.setCustomValidity('');
                },
            });
        });

        const pembayaran = document.getElementById('pembayaran');
        const kas = document.getElementById('akun_detail_id');
        function aturKasSewa() {
            const tunai = pembayaran.value === 'tunai';
            document.getElementById('kas-sewa').hidden = !tunai;
            kas.disabled = !tunai;
            kas.required = tunai;
        }
        pembayaran.addEventListener('change', aturKasSewa);
        aturKasSewa();
    </script>
@endpush
