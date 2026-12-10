<?php

namespace App\Http\Controllers;

use App\Models\InvoiceItem;
use App\Models\Perusahaan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Cari riwayat harga barang dari semua invoice (semua perusahaan),
 * untuk referensi harga saat input Delivery Note / Invoice.
 */
class HargaBarangController extends Controller
{
    public function index(Request $request)
    {
        $items = $request->filled('q')
            ? $this->query($request)->paginate(30)->withQueryString()
            : null;

        $perusahaans = Perusahaan::orderBy('nama_perusahaan')->get();

        return view('transaksi.harga-barang.index', compact('items', 'perusahaans'));
    }

    public function search(Request $request)
    {
        if (mb_strlen(trim((string) $request->q)) < 2) {
            return response()->json([]);
        }

        $items = $this->query($request)->limit(50)->get()->map(fn ($item) => [
            'nama_barang' => $item->nama_barang,
            'qty' => (float) $item->qty,
            'satuan' => $item->satuan,
            'harga' => (float) $item->harga,
            'no_invoice' => $item->invoice->no_invoice ?? '-',
            'tanggal' => optional($item->invoice?->tanggal_invoice)->format('d-m-Y'),
            'perusahaan' => $item->invoice->perusahaan->nama_perusahaan ?? '-',
            'customer' => $item->invoice->customer->nama_customer ?? '-',
        ]);

        return response()->json($items);
    }

    private function query(Request $request): Builder
    {
        $kataKunci = preg_split('/\s+/', trim((string) $request->q), -1, PREG_SPLIT_NO_EMPTY);

        return InvoiceItem::query()
            ->select('invoice_items.*')
            ->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')
            ->with(['invoice.perusahaan', 'invoice.customer'])
            // setiap kata harus muncul di nama barang (urutan bebas)
            ->where(function ($q) use ($kataKunci) {
                foreach ($kataKunci as $kata) {
                    $q->where('invoice_items.nama_barang', 'like', '%' . $kata . '%');
                }
            })
            ->when($request->perusahaan_id, fn ($q, $id) => $q->where('invoices.perusahaan_id', $id))
            ->orderByDesc('invoices.tanggal_invoice')
            ->orderByDesc('invoice_items.id');
    }
}
