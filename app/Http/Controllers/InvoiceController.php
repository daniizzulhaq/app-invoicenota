<?php

namespace App\Http\Controllers;

use App\Models\DeliveryNote;
use App\Models\DeliveryNoteItem;
use App\Models\Invoice;
use App\Models\Perusahaan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class InvoiceController extends Controller
{
    public function index(Request $request)
    {
        $invoices = Invoice::with(['perusahaan', 'customer', 'deliveryNotes'])
            ->when($request->search, function ($query, $search) {
                $query->where('no_invoice', 'like', "%{$search}%")
                    ->orWhere('no_po', 'like', "%{$search}%");
            })
            ->when($request->perusahaan_id, function ($query, $perusahaanId) {
                $query->where('perusahaan_id', $perusahaanId);
            })
            ->latest()
            ->paginate(20)
            ->withQueryString();

        $perusahaans = Perusahaan::orderBy('nama_perusahaan')->get();

        return view('transaksi.invoice.index', compact('invoices', 'perusahaans'));
    }

    public function create()
    {
        $perusahaans = Perusahaan::orderBy('nama_perusahaan')->get();

        return view('transaksi.invoice.create', compact('perusahaans'));
    }

    public function deliveryNotesByPerusahaan(Perusahaan $perusahaan)
    {
        // DN yang masih punya item belum ditagih (termasuk yang sudah ditagih sebagian)
        $deliveryNotes = $perusahaan->deliveryNotes()
            ->belumDitagih()
            ->with('customer')
            ->withCount([
                'items',
                'items as items_belum_count' => fn ($q) => $q->whereNull('invoice_id'),
            ])
            ->orderByDesc('tanggal')
            ->get();

        return response()->json($deliveryNotes);
    }

    public function deliveryNoteDetail(DeliveryNote $deliveryNote)
    {
        $deliveryNote->load([
            'customer',
            'items' => fn ($q) => $q->whereNull('invoice_id'),
            'perusahaan.rekenings',
        ]);

        return response()->json($deliveryNote);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'perusahaan_id' => 'required|exists:perusahaans,id',
            'delivery_note_ids' => 'required|array|min:1',
            'delivery_note_ids.*' => 'exists:delivery_notes,id',
            'rekening_id' => 'required|exists:rekenings,id',
            'no_invoice' => [
                'required', 'string', 'max:100',
                Rule::unique('invoices', 'no_invoice')->where('perusahaan_id', $request->input('perusahaan_id')),
            ],
            'tanggal_invoice' => 'required|date',
            'no_po' => 'nullable|string|max:100',
            'catatan' => 'nullable|string',
            'ppn_persen' => 'nullable|numeric|min:0|max:100',

            'items' => 'required|array|min:1',
            'items.*.delivery_note_item_id' => 'required|integer|distinct',
            'items.*.barang_id' => 'nullable|exists:barangs,id',
            'items.*.nama_barang' => 'required|string|max:255',
            'items.*.qty' => 'required|numeric|min:0.01',
            'items.*.satuan' => 'nullable|string|max:50',
            'items.*.harga' => 'required|numeric|min:0',
        ], [
            'no_invoice.unique' => 'Nomor invoice ini sudah ada, silakan gunakan nomor lain.',
            'items.required' => 'Pilih minimal 1 barang yang akan ditagihkan.',
        ]);

        $dnItemIds = collect($validated['items'])->pluck('delivery_note_item_id')->map(fn ($id) => (int) $id);
        $dnItems = DeliveryNoteItem::whereIn('id', $dnItemIds)
            ->whereIn('delivery_note_id', $validated['delivery_note_ids'])
            ->get();

        if ($dnItems->count() !== $dnItemIds->count()) {
            return back()->withErrors(['delivery_note_ids' => 'Ada barang yang tidak ditemukan pada Delivery Note terpilih.'])->withInput();
        }

        $sudahDitagih = $dnItems->whereNotNull('invoice_id');
        if ($sudahDitagih->isNotEmpty()) {
            $nama = $sudahDitagih->pluck('nama_barang')->implode(', ');
            return back()->withErrors(['delivery_note_ids' => "Barang berikut sudah ditagihkan di invoice lain: {$nama}"])->withInput();
        }

        // hanya DN yang benar-benar ada barangnya ditagih yang dihubungkan ke invoice
        $deliveryNotes = DeliveryNote::with('customer')
            ->whereIn('id', $dnItems->pluck('delivery_note_id')->unique())
            ->get();

        $customerIds = $deliveryNotes->pluck('customer_id')->unique();
        if ($customerIds->count() > 1) {
            return back()->withErrors(['delivery_note_ids' => 'Semua Delivery Note yang digabung harus punya Customer yang sama.'])->withInput();
        }

        $firstDn = $deliveryNotes->first();

        DB::transaction(function () use ($validated, $deliveryNotes, $firstDn, $dnItemIds, $request) {
            // tandai item DN sebagai sudah ditagih; cek ulang di dalam transaksi untuk cegah tagih ganda
            $locked = DeliveryNoteItem::whereIn('id', $dnItemIds)->whereNull('invoice_id')->lockForUpdate()->count();
            if ($locked !== $dnItemIds->count()) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'delivery_note_ids' => 'Sebagian barang baru saja ditagihkan oleh invoice lain. Silakan muat ulang halaman.',
                ]);
            }

            $subtotal = collect($validated['items'])->sum(fn ($item) => $item['qty'] * $item['harga']);
            $ppnPersen = $validated['ppn_persen'] ?? 11;
            $ppnNominal = round($subtotal * $ppnPersen / 100, 2);
            $total = $subtotal + $ppnNominal;

            $invoice = Invoice::create([
                'perusahaan_id' => $validated['perusahaan_id'],
                'customer_id' => $firstDn->customer_id,
                'rekening_id' => $validated['rekening_id'],
                'user_id' => $request->user()->id,
                'no_invoice' => $validated['no_invoice'],
                'tanggal_invoice' => $validated['tanggal_invoice'],
                'no_po' => $validated['no_po'] ?? $firstDn->no_po,
                'catatan' => $validated['catatan'] ?? null,
                'subtotal' => $subtotal,
                'ppn_persen' => $ppnPersen,
                'ppn_nominal' => $ppnNominal,
                'total' => $total,
            ]);

            $invoice->deliveryNotes()->attach($deliveryNotes->pluck('id'));

            DeliveryNoteItem::whereIn('id', $dnItemIds)->update(['invoice_id' => $invoice->id]);

            foreach ($validated['items'] as $item) {
                $invoice->items()->create([
                    'barang_id' => $item['barang_id'] ?? null,
                    'nama_barang' => $item['nama_barang'],
                    'qty' => $item['qty'],
                    'satuan' => $item['satuan'] ?? null,
                    'harga' => $item['harga'],
                    'total' => $item['qty'] * $item['harga'],
                ]);
            }
        });

        return redirect()->route('invoice.index')->with('success', 'Invoice berhasil disimpan.');
    }

    public function show(Invoice $invoice)
    {
        $invoice->load(['perusahaan', 'customer', 'rekening', 'deliveryNotes', 'items']);
        return view('transaksi.invoice.show', compact('invoice'));
    }

    public function edit(Invoice $invoice)
    {
        $invoice->load(['items', 'deliveryNotes', 'perusahaan.rekenings']);
        $perusahaans = Perusahaan::orderBy('nama_perusahaan')->get();

        return view('transaksi.invoice.edit', compact('invoice', 'perusahaans'));
    }

    public function update(Request $request, Invoice $invoice)
    {
        $validated = $request->validate([
            'rekening_id' => 'required|exists:rekenings,id',
            'no_invoice' => [
                'required', 'string', 'max:100',
                Rule::unique('invoices', 'no_invoice')
                    ->where('perusahaan_id', $invoice->perusahaan_id)
                    ->ignore($invoice->id),
            ],
            'tanggal_invoice' => 'required|date',
            'no_po' => 'nullable|string|max:100',
            'catatan' => 'nullable|string',
            'ppn_persen' => 'nullable|numeric|min:0|max:100',

            'items' => 'required|array|min:1',
            'items.*.barang_id' => 'nullable|exists:barangs,id',
            'items.*.nama_barang' => 'required|string|max:255',
            'items.*.qty' => 'required|numeric|min:0.01',
            'items.*.satuan' => 'nullable|string|max:50',
            'items.*.harga' => 'required|numeric|min:0',
        ], [
            'no_invoice.unique' => 'Nomor invoice ini sudah ada, silakan gunakan nomor lain.',
        ]);

        DB::transaction(function () use ($validated, $invoice) {
            $subtotal = collect($validated['items'])->sum(fn ($item) => $item['qty'] * $item['harga']);
            $ppnPersen = $validated['ppn_persen'] ?? 11;
            $ppnNominal = round($subtotal * $ppnPersen / 100, 2);
            $total = $subtotal + $ppnNominal;

            $invoice->update([
                'rekening_id' => $validated['rekening_id'],
                'no_invoice' => $validated['no_invoice'],
                'tanggal_invoice' => $validated['tanggal_invoice'],
                'no_po' => $validated['no_po'] ?? null,
                'catatan' => $validated['catatan'] ?? null,
                'subtotal' => $subtotal,
                'ppn_persen' => $ppnPersen,
                'ppn_nominal' => $ppnNominal,
                'total' => $total,
            ]);

            $invoice->items()->delete();

            foreach ($validated['items'] as $item) {
                $invoice->items()->create([
                    'barang_id' => $item['barang_id'] ?? null,
                    'nama_barang' => $item['nama_barang'],
                    'qty' => $item['qty'],
                    'satuan' => $item['satuan'] ?? null,
                    'harga' => $item['harga'],
                    'total' => $item['qty'] * $item['harga'],
                ]);
            }
        });

        return redirect()->route('invoice.index')->with('success', 'Invoice berhasil diupdate.');
    }

    public function destroy(Invoice $invoice)
    {
        $invoice->delete();

        return redirect()->route('invoice.index')->with('success', 'Invoice berhasil dihapus.');
    }

    public function cetak(Invoice $invoice)
    {
        $invoice->load(['perusahaan', 'customer', 'rekening', 'deliveryNotes', 'items']);
        $invoice->setRelation('items', $invoice->items->values());

        return view('transaksi.invoice.cetak', compact('invoice'));
    }
}
