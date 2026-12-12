@extends('layouts.app')

@section('title')
    Update Orders
@endsection

@section('content')
    <div class="card">
        <div class="card-header">
            <button id="print" class="btn btn-primary" type="button"><i class='bx bx-printer'></i> Print</button>
        </div>
        <div class="card-body printableArea">
            <div class="row">
                <div class="col-sm-12 col-lg-6">
                    <img style="height: 80px" src="{{ url('uploads/Logo/' . $sistems['Logo']) }}" alt=""
                        srcset="">
                </div>
                <div class="col-sm-12 col-lg-6">
                    <address class="mt-4">
                        <h3 class="test"><b>Kantor{{ $kantorNama ? ' ' . $kantorNama : '' }}</b></h3>
                        <p class="text-blue test">
                            {{ $kantorAlamat }}
                        </p>
                    </address>
                </div>

                <div class="col-md-12">
                    <hr class="hr-invoice">
                    <div class="d-flex justify-content-between">
                        <div>
                            <address>
                                <h5>kepada: <br> {{ $order->kontak->nama }}</h5>
                            </address>
                        </div>
                        <div>
                            <p>
                                <b>invoice #{{ $order->id }} </b>
                                <br> <i class='bx bx-calendar'></i> {{ date('d-m-Y', strtotime($order->created_at)) }}
                            </p>
                        </div>
                    </div>
                </div>
                <div class="col-md-12">
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th class="text-center">#</th>
                                    <th>produk</th>
                                    <th>tema</th>
                                    <th class="test">Jumlah</th>
                                    <th class="test">Harga</th>
                                    <th class="test">Sub Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                @php
                                    $i = 1;
                                @endphp
                                @foreach ($order->orderDetail as $item)
                                    @if ($item->produksi->nama != 'batal')
                                        <tr>
                                            <td class="text-center">{{ $i++ }}</td>
                                            <td>{{ $item->produk->namaLengkap }}</td>
                                            <td>{{ $item->tema }}</td>
                                            <td class="test">{!! number_format($item->jumlah) !!}</td>
                                            <td class="test">{!! number_format($item->harga) !!}</td>
                                            <td class="test">{!! number_format($item->harga * $item->jumlah) !!}</td>
                                        </tr>
                                    @endif
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="col-lg-12">
                    <div class="row">
                        <div class="col-lg-3 col-sm-6">
                            <p class="text-center p-t-10" style="font-size: 13px">Hormat Kami
                                <br>
                                @if ($order->kontak?->ar?->ttd && is_file(public_path('uploads/ttd/' . $order->kontak->ar->ttd)))
                                    <img id="ttd" src="{{ asset('uploads/ttd/' . $order->kontak->ar->ttd) }}" alt="Tanda tangan" style="display: block; max-width: 120px; height: 60px; object-fit: contain; margin: 5px auto;">
                                @else
                                    <br><br>
                                @endif
                                {{ $order->kontak?->ar?->member?->nama_lengkap ?? $member?->nama_lengkap }}
                            </p>
                        </div>
                        <div class="col-lg-5 col-sm-6">
                            <p style="font-size: 13px" class="text-center">pembayaran bisa dilakukan
                                melalui transfer ke rekening berikut: <br>
                                {{ $sistems['Rekening'] }}
                            </p>
                        </div>
                        <div class="col-lg-4 col-sm-12">
                            <div class="d-flex justify-content-between">
                                <div class="test">
                                    @if ($order->ongkir > 0)
                                        <div>Ongkir :</div>
                                        <div style="font-weight: 600">Total + Ongkir :</div>
                                    @else
                                        <div style="font-weight: 600">Total:</div>
                                    @endif
                                    <div>sudah dibayar :</div>
                                    <div style="font-weight: 600">kekurangan :</div>
                                </div>
                                <div class="test">
                                    @if ($order->ongkir > 0)
                                        <div>{{ number_format($order->ongkir, 0, ',', '.') }}</div>
                                    @endif
                                    <div>{{ number_format($order->total, 0, ',', '.') }}</div>
                                    <div>{{ number_format($order->pembayaran->sum('jumlah'), 0, ',', '.') }}</div>
                                    <div style="font-weight: 600">{{ number_format($order->kekurangan, 0, ',', '.') }}
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('after-scripts')
    <script>
        $(document).ready(function() {
            $("#print").click(function() {
                var mode = 'iframe'; //popup
                var close = mode == "popup";
                var options = {
                    mode: mode,
                    popClose: close
                };
                $("div.printableArea").printArea(options);
            });
        });
    </script>
    <style>
        @media only screen and (min-width: 600px) {
            .test {
                text-align: right !important;
            }
        }
    </style>
@endpush
