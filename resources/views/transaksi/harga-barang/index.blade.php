@extends('layouts.main')

@section('title', 'Cari Harga Barang')

@section('content')
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h4 class="mb-0">Cari Harga Barang</h4>
    </div>

    <div class="card-box mb-3">
        <form method="GET" action="{{ route('harga-barang.index') }}" class="row g-2">
            <div class="col-md-5">
                <input type="text" name="q" value="{{ request('q') }}" class="form-control" placeholder="Ketik nama barang, mis. baut 12" autofocus>
            </div>
            <div class="col-md-4">
                <select name="perusahaan_id" class="form-select">
                    <option value="">-- Semua Perusahaan --</option>
                    @foreach($perusahaans as $perusahaan)
                        <option value="{{ $perusahaan->id }}" {{ request('perusahaan_id') == $perusahaan->id ? 'selected' : '' }}>
                            {{ $perusahaan->nama_perusahaan }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <button type="submit" class="btn btn-secondary w-100">Cari</button>
            </div>
        </form>
        <div class="form-text">Mencari dari barang di semua invoice. Hasil diurutkan dari invoice terbaru.</div>
    </div>

    <div class="card-box">
        @if(is_null($items))
            <div class="text-center text-muted py-4">Ketik nama barang untuk melihat riwayat harganya.</div>
        @else
            <table class="table table-hover table-bordered align-middle mb-0">
                <thead>
                    <tr>
                        <th style="width: 50px">No</th>
                        <th>Nama Barang</th>
                        <th class="text-end">Harga</th>
                        <th>Satuan</th>
                        <th class="text-end">Qty</th>
                        <th>No. Invoice</th>
                        <th>Tanggal</th>
                        <th>Perusahaan</th>
                        <th>Customer</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($items as $item)
                        <tr>
                            <td>{{ $items->firstItem() + $loop->index }}</td>
                            <td>{{ $item->nama_barang }}</td>
                            <td class="text-end fw-semibold">Rp {{ number_format($item->harga, 0, ',', '.') }}</td>
                            <td>{{ $item->satuan ?? '-' }}</td>
                            <td class="text-end">{{ rtrim(rtrim(number_format($item->qty, 2, ',', '.'), '0'), ',') }}</td>
                            <td>
                                @if($item->invoice)
                                    <a href="{{ route('invoice.show', $item->invoice) }}">{{ $item->invoice->no_invoice }}</a>
                                @else
                                    -
                                @endif
                            </td>
                            <td>{{ optional($item->invoice?->tanggal_invoice)->format('d-m-Y') ?? '-' }}</td>
                            <td>{{ $item->invoice->perusahaan->nama_perusahaan ?? '-' }}</td>
                            <td>{{ $item->invoice->customer->nama_customer ?? '-' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="text-center text-muted">Tidak ditemukan barang dengan nama "{{ request('q') }}".</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>

            @if($items->hasPages())
                <div class="mt-3">{{ $items->links('pagination::bootstrap-5') }}</div>
            @endif
        @endif
    </div>
@endsection
