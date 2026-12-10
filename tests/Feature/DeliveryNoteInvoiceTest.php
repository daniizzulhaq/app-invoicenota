<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\DeliveryNote;
use App\Models\Perusahaan;
use App\Models\Rekening;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeliveryNoteInvoiceTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Perusahaan $perusahaan;
    private Customer $customer;
    private Rekening $rekening;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->perusahaan = Perusahaan::create(['nama_perusahaan' => 'AJ']);
        $this->customer = Customer::create(['nama_customer' => 'PT Pelanggan']);
        $this->rekening = Rekening::create([
            'perusahaan_id' => $this->perusahaan->id,
            'nama_bank' => 'BCA', 'no_rekening' => '123', 'atas_nama' => 'AJ',
        ]);
    }

    private function buatDn(): DeliveryNote
    {
        $this->actingAs($this->user)->post(route('delivery-note.store'), [
            'perusahaan_id' => $this->perusahaan->id,
            'customer_id' => $this->customer->id,
            'no_delivery_note' => 'DN-001',
            'items' => [
                ['nama_barang' => 'Baut 12mm', 'qty' => 10, 'satuan' => 'pcs', 'harga' => 1500],
                ['nama_barang' => 'Mur 12mm', 'qty' => 5, 'satuan' => 'pcs', 'harga' => 800],
            ],
        ])->assertRedirect(route('delivery-note.index'));

        return DeliveryNote::with('items')->firstOrFail();
    }

    private function invoicePayload(DeliveryNote $dn, iterable $items, string $no): array
    {
        return [
            'perusahaan_id' => $this->perusahaan->id,
            'delivery_note_ids' => [$dn->id],
            'rekening_id' => $this->rekening->id,
            'no_invoice' => $no,
            'tanggal_invoice' => '2026-12-10',
            'ppn_persen' => 11,
            'items' => collect($items)->map(fn ($item) => [
                'delivery_note_item_id' => $item->id,
                'nama_barang' => $item->nama_barang,
                'qty' => $item->qty,
                'satuan' => $item->satuan,
                'harga' => $item->harga,
            ])->all(),
        ];
    }

    public function test_dn_bisa_ditagih_sebagian_lalu_sisanya_di_invoice_berikutnya(): void
    {
        $dn = $this->buatDn();
        [$baut, $mur] = $dn->items;

        $this->assertSame('belum', $dn->status_tagihan);

        // Invoice 1: hanya baut
        $this->post(route('invoice.store'), $this->invoicePayload($dn, [$baut], 'INV-1'))
            ->assertSessionHasNoErrors();

        $dn->refresh()->load('items');
        $this->assertSame('sebagian', $dn->status_tagihan);
        $this->assertEquals(1, DeliveryNote::belumDitagih()->count());

        // DN masih muncul untuk invoice baru, hanya dengan barang sisa
        $this->getJson(route('invoice.deliveryNotesByPerusahaan', $this->perusahaan))
            ->assertJsonCount(1)
            ->assertJsonPath('0.items_belum_count', 1);
        $this->getJson(route('invoice.deliveryNoteDetail', $dn))
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.nama_barang', 'Mur 12mm');

        // baut tidak boleh ditagih dua kali
        $this->post(route('invoice.store'), $this->invoicePayload($dn, [$baut], 'INV-X'))
            ->assertSessionHasErrors('delivery_note_ids');

        // Invoice 2: sisa (mur)
        $this->post(route('invoice.store'), $this->invoicePayload($dn, [$mur], 'INV-2'))
            ->assertSessionHasNoErrors();

        $dn->refresh()->load('items');
        $this->assertSame('sudah', $dn->status_tagihan);
        $this->assertEquals(0, DeliveryNote::belumDitagih()->count());
        $this->assertCount(2, $dn->invoices);

        // filter "DN belum invoice" kosong
        $this->get(route('delivery-note.index', ['status' => 'belum']))
            ->assertOk()
            ->assertDontSee('DN-001');
    }

    public function test_edit_dn_tidak_mengubah_barang_yang_sudah_ditagih(): void
    {
        $dn = $this->buatDn();
        [$baut, $mur] = $dn->items;

        $this->post(route('invoice.store'), $this->invoicePayload($dn, [$baut], 'INV-1'))
            ->assertSessionHasNoErrors();

        $this->put(route('delivery-note.update', $dn), [
            'perusahaan_id' => $this->perusahaan->id,
            'customer_id' => $this->customer->id,
            'no_delivery_note' => 'DN-001',
            'items' => [
                // percobaan ubah barang yang sudah ditagih -> diabaikan
                ['id' => $baut->id, 'nama_barang' => 'Baut DIUBAH', 'qty' => 99, 'harga' => 1],
                // koreksi barang yang belum ditagih -> tersimpan
                ['id' => $mur->id, 'nama_barang' => 'Mur 12mm', 'qty' => 6, 'satuan' => 'pcs', 'harga' => 900],
                ['nama_barang' => 'Ring 12mm', 'qty' => 2, 'harga' => 300],
            ],
        ])->assertSessionHasNoErrors();

        $baut->refresh();
        $mur->refresh();
        $this->assertSame('Baut 12mm', $baut->nama_barang);
        $this->assertNotNull($baut->invoice_id);
        $this->assertEquals(5400, $mur->total);
        $this->assertCount(3, $dn->items()->get());

        // DN dengan barang sudah ditagih tidak bisa dihapus
        $this->delete(route('delivery-note.destroy', $dn))->assertSessionHas('error');
        $this->assertModelExists($dn);
    }

    public function test_hapus_invoice_mengembalikan_barang_jadi_belum_ditagih(): void
    {
        $dn = $this->buatDn();
        $this->post(route('invoice.store'), $this->invoicePayload($dn, $dn->items, 'INV-1'))
            ->assertSessionHasNoErrors();

        $invoice = $dn->invoices()->firstOrFail();
        $this->delete(route('invoice.destroy', $invoice));

        $this->assertSame('belum', $dn->refresh()->load('items')->status_tagihan);
    }

    public function test_cari_harga_barang_dari_semua_invoice(): void
    {
        $dn = $this->buatDn();
        $this->post(route('invoice.store'), $this->invoicePayload($dn, $dn->items, 'INV-1'))
            ->assertSessionHasNoErrors();

        $this->getJson(route('harga-barang.search', ['q' => 'baut 12']))
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.harga', 1500)
            ->assertJsonPath('0.no_invoice', 'INV-1')
            ->assertJsonPath('0.perusahaan', 'AJ');

        $this->get(route('harga-barang.index', ['q' => 'mur']))
            ->assertOk()
            ->assertSee('Mur 12mm')
            ->assertSee('INV-1');
    }

    public function test_halaman_form_dn_tampil(): void
    {
        $dn = $this->buatDn();

        $this->get(route('delivery-note.create'))->assertOk()->assertSee('Total Harga');
        $this->get(route('delivery-note.edit', $dn))->assertOk()->assertSee('modal-cari-harga', false);
        $this->get(route('delivery-note.show', $dn))->assertOk()->assertSee('Belum ditagih');
        $this->get(route('invoice.create'))->assertOk()->assertSee('check-all-items', false);
    }
}
