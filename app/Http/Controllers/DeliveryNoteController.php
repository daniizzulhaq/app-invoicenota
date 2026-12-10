<?php

namespace App\Http\Controllers;

use App\Models\Barang;
use App\Models\Customer;
use App\Models\DeliveryNote;
use App\Models\Perusahaan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DeliveryNoteController extends Controller
{
    public function index(Request $request)
    {
        $deliveryNotes = DeliveryNote::with(['perusahaan', 'customer', 'items:id,delivery_note_id,invoice_id,total'])
            ->when($request->search, function ($query, $search) {
                $query->where(function ($q) use ($search) {
                    $q->where('no_delivery_note', 'like', "%{$search}%")
                        ->orWhere('no_po', 'like', "%{$search}%");
                });
            })
            ->when($request->perusahaan_id, function ($query, $perusahaanId) {
                $query->where('perusahaan_id', $perusahaanId);
            })
            ->when($request->status === 'belum', fn ($query) => $query->belumDitagih())
            ->when($request->status === 'sudah', fn ($query) => $query->sudahDitagih())
            ->latest()
            ->paginate(20)
            ->withQueryString();

        $perusahaans = Perusahaan::orderBy('nama_perusahaan')->get();

        return view('transaksi.delivery-note.index', compact('deliveryNotes', 'perusahaans'));
    }

    public function create()
    {
        $perusahaans = Perusahaan::orderBy('nama_perusahaan')->get();
        $customers = Customer::orderBy('nama_customer')->get();
        $barangs = Barang::orderBy('nama_barang')->get();

        return view('transaksi.delivery-note.create', compact('perusahaans', 'customers', 'barangs'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate(
            $this->rules('unique:delivery_notes,no_delivery_note'),
            $this->messages()
        );

        DB::transaction(function () use ($validated, $request) {
            $deliveryNote = DeliveryNote::create(array_merge(
                $this->headerData($validated, $request),
                ['user_id' => $request->user()->id]
            ));

            foreach ($validated['items'] as $item) {
                $deliveryNote->items()->create($this->itemData($item));
            }
        });

        return redirect()->route('delivery-note.index')->with('success', 'Delivery Note berhasil disimpan.');
    }

    public function show(DeliveryNote $deliveryNote)
    {
        $deliveryNote->load(['perusahaan', 'customer', 'items.invoice', 'invoices']);
        return view('transaksi.delivery-note.show', compact('deliveryNote'));
    }

    public function edit(DeliveryNote $deliveryNote)
    {
        $deliveryNote->load('items.invoice');
        $perusahaans = Perusahaan::orderBy('nama_perusahaan')->get();
        $customers = Customer::orderBy('nama_customer')->get();
        $barangs = Barang::orderBy('nama_barang')->get();

        return view('transaksi.delivery-note.edit', compact('deliveryNote', 'perusahaans', 'customers', 'barangs'));
    }

    public function update(Request $request, DeliveryNote $deliveryNote)
    {
        $validated = $request->validate(
            $this->rules('unique:delivery_notes,no_delivery_note,' . $deliveryNote->id),
            $this->messages()
        );

        DB::transaction(function () use ($validated, $deliveryNote, $request) {
            $deliveryNote->update($this->headerData($validated, $request));

            // Item lama di-update berdasarkan id (bukan hapus-semua lalu buat ulang),
            // supaya penanda "sudah ditagih" pada item tidak hilang.
            $existing = $deliveryNote->items()->lockForUpdate()->get()->keyBy('id');
            $keptIds = [];

            foreach ($validated['items'] as $item) {
                $id = $item['id'] ?? null;

                if ($id && $existing->has($id)) {
                    $keptIds[] = (int) $id;
                    $model = $existing[$id];

                    // item yang sudah ditagih dikunci, tidak boleh diubah
                    if ($model->invoice_id) {
                        continue;
                    }

                    $model->update($this->itemData($item));
                } else {
                    $deliveryNote->items()->create($this->itemData($item));
                }
            }

            // hapus item belum-ditagih yang dibuang dari form; item sudah-ditagih selalu dipertahankan
            $existing
                ->filter(fn ($model) => is_null($model->invoice_id) && !in_array($model->id, $keptIds, true))
                ->each->delete();
        });

        return redirect()->route('delivery-note.index')->with('success', 'Delivery Note berhasil diupdate.');
    }

    public function destroy(DeliveryNote $deliveryNote)
    {
        if ($deliveryNote->items()->whereNotNull('invoice_id')->exists()) {
            return redirect()->route('delivery-note.index')
                ->with('error', "Delivery Note {$deliveryNote->no_delivery_note} tidak bisa dihapus karena sebagian/semua barangnya sudah ditagihkan. Hapus invoice terkait terlebih dahulu.");
        }

        $deliveryNote->delete();

        return redirect()->route('delivery-note.index')->with('success', 'Delivery Note berhasil dihapus.');
    }

    public function cetak(DeliveryNote $deliveryNote)
    {
        $deliveryNote->load(['perusahaan', 'customer', 'items']);
        return view('transaksi.delivery-note.cetak', compact('deliveryNote'));
    }

    public function checkNomorDN(Request $request)
    {
        $exists = DeliveryNote::where('no_delivery_note', $request->no_delivery_note)
            ->when($request->exclude_id, fn($q, $id) => $q->where('id', '!=', $id))
            ->exists();

        return response()->json(['exists' => $exists]);
    }

    private function rules(string $uniqueRule): array
    {
        return [
            'perusahaan_id' => 'required|exists:perusahaans,id',
            'customer_id' => 'required|exists:customers,id',
            'no_po' => 'nullable|string|max:100',
            'no_delivery_note' => 'required|string|max:100|' . $uniqueRule,
            'tanggal' => 'nullable|date',
            'catatan' => 'nullable|string',
            'pakai_ppn' => 'nullable|boolean',
            'ppn_persen' => 'nullable|numeric|min:0|max:100',

            'items' => 'required|array|min:1',
            'items.*.id' => 'nullable|integer',
            'items.*.barang_id' => 'nullable|exists:barangs,id',
            'items.*.nama_barang' => 'required|string|max:255',
            'items.*.qty' => 'nullable|numeric|min:0',
            'items.*.satuan' => 'nullable|string|max:50',
            'items.*.harga' => 'nullable|numeric|min:0',
        ];
    }

    private function messages(): array
    {
        return [
            'no_delivery_note.unique' => 'No. Delivery Note ":input" sudah digunakan, silakan gunakan nomor lain.',
        ];
    }

    private function headerData(array $validated, Request $request): array
    {
        $pakaiPpn = $request->boolean('pakai_ppn');

        return [
            'perusahaan_id' => $validated['perusahaan_id'],
            'customer_id' => $validated['customer_id'],
            'no_po' => $validated['no_po'] ?? null,
            'no_delivery_note' => $validated['no_delivery_note'],
            'tanggal' => $validated['tanggal'] ?? null,
            'catatan' => $validated['catatan'] ?? null,
            'pakai_ppn' => $pakaiPpn,
            'ppn_persen' => $pakaiPpn ? ($validated['ppn_persen'] ?? 11) : null,
        ];
    }

    private function itemData(array $item): array
    {
        return [
            'barang_id' => $item['barang_id'] ?? null,
            'nama_barang' => $item['nama_barang'],
            'qty' => $item['qty'] ?? null,
            'satuan' => $item['satuan'] ?? null,
            'harga' => $item['harga'] ?? null,
            'total' => ($item['qty'] ?? 0) * ($item['harga'] ?? 0),
        ];
    }
}
