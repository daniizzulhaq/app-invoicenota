@extends('layouts.main')

@section('title', 'Detail Delivery Note')

@section('content')
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h4 class="mb-0">
            Detail Delivery Note
            @switch($deliveryNote->status_tagihan)
                @case('sudah')
                    <span class="badge bg-success ms-2">Sudah Diinvoice</span>
                    @break
                @case('sebagian')
                    <span class="badge bg-warning text-dark ms-2">Sebagian Diinvoice</span>
                    @break
                @default
                    <span class="badge bg-secondary ms-2">Belum Diinvoice</span>
            @endswitch
        </h4>
        <div>
            @if($deliveryNote->status_tagihan !== 'sudah')
                <a href="{{ route('delivery-note.edit', $deliveryNote) }}" class="btn btn-warning btn-sm">Edit / Koreksi</a>
            @endif
            <a href="{{ route('delivery-note.cetak', $deliveryNote) }}" target="_blank" class="btn btn-secondary btn-sm">Cetak PDF</a>
            <a href="{{ route('delivery-note.index') }}" class="btn btn-outline-secondary btn-sm">Kembali</a>
        </div>
    </div>

    <div class="card-box mb-3">
        <div class="row g-3">
            <div class="col-md-6">
                <div class="text-muted small">Perusahaan</div>
                <div class="fw-semibold">{{ $deliveryNote->perusahaan->nama_perusahaan ?? '-' }}</div>
            </div>
            <div class="col-md-6">
                <div class="text-muted small">Customer</div>
                <div class="fw-semibold">{{ $deliveryNote->customer->nama_customer ?? '-' }}</div>
            </div>
            <div class="col-md-4">
                <div class="text-muted small">No. Delivery Note</div>
                <div class="fw-semibold">{{ $deliveryNote->no_delivery_note }}</div>
            </div>
            <div class="col-md-4">
                <div class="text-muted small">No. PO</div>
                <div class="fw-semibold">{{ $deliveryNote->no_po ?? '-' }}</div>
            </div>
            <div class="col-md-4">
                <div class="text-muted small">Tanggal</div>
                <div class="fw-semibold">{{ $deliveryNote->tanggal ? \Carbon\Carbon::parse($deliveryNote->tanggal)->format('d-m-Y') : '-' }}</div>
            </div>
            @if($deliveryNote->catatan)
            <div class="col-12">
                <div class="text-muted small">Catatan</div>
                <div>{{ $deliveryNote->catatan }}</div>
            </div>
            @endif
        </div>
    </div>

    <div class="card-box mb-3">
        <h6 class="mb-3">Daftar Barang</h6>
        <table class="table table-bordered mb-0">
            <thead>
                <tr>
                    <th style="width: 50px" class="text-center">No</th>
                    <th>Nama Barang</th>
                    <th>Qty</th>
                    <th>Satuan</th>
                    <th class="text-end">Harga</th>
                    <th class="text-end">Total</th>
                    <th>Status Tagih</th>
                </tr>
            </thead>
            <tbody>
                @foreach($deliveryNote->items as $item)
                    <tr>
                        <td class="text-center">{{ $loop->iteration }}</td>
                        <td>{{ $item->nama_barang }}</td>
                        <td>{{ $item->qty }}</td>
                        <td>{{ $item->satuan ?? '-' }}</td>
                        <td class="text-end">{{ number_format($item->harga, 0, ',', '.') }}</td>
                        <td class="text-end">{{ number_format($item->total, 0, ',', '.') }}</td>
                        <td>
                            @if($item->invoice)
                                <a href="{{ route('invoice.show', $item->invoice) }}" class="badge bg-success text-decoration-none">{{ $item->invoice->no_invoice }}</a>
                            @else
                                <span class="badge bg-secondary">Belum ditagih</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="5" class="text-end">Subtotal</td>
                    <td class="text-end fw-semibold">{{ number_format($deliveryNote->subtotal, 0, ',', '.') }}</td>
                    <td></td>
                </tr>
                @if($deliveryNote->pakai_ppn)
                    <tr>
                        <td colspan="5" class="text-end">PPN ({{ (float) $deliveryNote->ppn_persen }}%)</td>
                        <td class="text-end">{{ number_format($deliveryNote->ppn_nominal, 0, ',', '.') }}</td>
                        <td></td>
                    </tr>
                @endif
                <tr>
                    <td colspan="5" class="text-end fw-bold">Total Harga</td>
                    <td class="text-end fw-bold">{{ number_format($deliveryNote->grand_total, 0, ',', '.') }}</td>
                    <td></td>
                </tr>
            </tfoot>
        </table>
    </div>

    @if($deliveryNote->invoices->isNotEmpty())
        <div class="alert alert-info">
            Delivery Note ini sudah dipakai pada Invoice:
            <ul class="mb-0 mt-1">
                @foreach($deliveryNote->invoices as $invoice)
                    <li>
                        <strong>{{ $invoice->no_invoice }}</strong>
                        @if($invoice->tanggal_invoice)
                            — {{ $invoice->tanggal_invoice->format('d-m-Y') }}
                        @endif
                    </li>
                @endforeach
            </ul>
        </div>
    @endif
@endsection