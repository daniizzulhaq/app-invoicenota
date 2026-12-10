{{--
    Tabel barang Delivery Note (dipakai di create & edit).
    Variabel: $barangs, $existingItems (array, opsional)
--}}
<div class="card-box mb-3">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h6 class="mb-0">Daftar Barang</h6>
        <div class="d-flex gap-2">
            <button type="button" class="btn btn-sm btn-outline-secondary btn-cari-harga" data-row="">🔍 Cari Harga</button>
            <button type="button" class="btn btn-sm btn-primary" id="btn-tambah-barang">+ Tambah Barang</button>
        </div>
    </div>
    <p class="text-muted small mb-2">Qty, satuan, dan harga boleh dikosongkan di sini — bisa dilengkapi nanti saat membuat invoice.</p>

    @error('items')
        <div class="alert alert-danger py-2">{{ $message }}</div>
    @enderror

    <table class="table table-bordered align-middle mb-0" id="table-barang">
        <thead>
            <tr>
                <th style="width: 4%" class="text-center">No</th>
                <th style="width: 30%">Barang</th>
                <th style="width: 11%">Qty</th>
                <th style="width: 12%">Satuan</th>
                <th style="width: 20%">Harga</th>
                <th style="width: 16%">Total</th>
                <th style="width: 7%"></th>
            </tr>
        </thead>
        <tbody id="tbody-barang">
            {{-- baris ditambahkan lewat JS --}}
        </tbody>
        <tfoot>
            <tr>
                <td colspan="5" class="text-end">Subtotal (<span id="display-jumlah-barang">0</span> barang)</td>
                <td class="text-end fw-semibold" id="display-subtotal">0</td>
                <td></td>
            </tr>
            <tr id="row-ppn" style="display:none;">
                <td colspan="5" class="text-end">PPN (<span id="display-ppn-persen">11</span>%)</td>
                <td class="text-end" id="display-ppn-nominal">0</td>
                <td></td>
            </tr>
            <tr>
                <td colspan="5" class="text-end fw-bold">Total Harga</td>
                <td class="text-end fw-bold" id="display-grand-total">0</td>
                <td></td>
            </tr>
        </tfoot>
    </table>
</div>

{{-- template baris (disembunyikan) --}}
<template id="row-template">
    <tr class="row-barang">
        <td class="text-center cell-no"></td>
        <td>
            <input type="hidden" name="items[__INDEX__][id]" class="input-id">
            <select name="items[__INDEX__][barang_id]" class="form-select form-select-sm select-barang">
                <option value="">-- Pilih dari Master (opsional) --</option>
                @foreach($barangs as $barang)
                    <option value="{{ $barang->id }}"
                        data-nama="{{ $barang->nama_barang }}"
                        data-satuan="{{ $barang->satuan }}"
                        data-harga="{{ $barang->harga_default }}">
                        {{ $barang->nama_barang }}
                    </option>
                @endforeach
            </select>
            <input type="text" name="items[__INDEX__][nama_barang]" class="form-control form-control-sm mt-1 input-nama-barang" placeholder="Atau ketik nama barang manual" required>
            <div class="badge-ditagih small mt-1" style="display:none;"></div>
        </td>
        <td>
            <input type="number" step="0.01" min="0" name="items[__INDEX__][qty]" class="form-control form-control-sm input-qty" placeholder="opsional">
        </td>
        <td>
            <input type="text" name="items[__INDEX__][satuan]" class="form-control form-control-sm input-satuan" placeholder="pcs, unit, dll">
        </td>
        <td>
            <div class="input-group input-group-sm">
                <span class="input-group-text">Rp</span>
                <input type="text" name="items[__INDEX__][harga]" class="form-control form-control-sm input-harga" inputmode="numeric" placeholder="opsional">
                <button type="button" class="btn btn-outline-secondary btn-cari-harga" title="Cari harga dari invoice sebelumnya">🔍</button>
            </div>
        </td>
        <td>
            <input type="text" class="form-control form-control-sm input-total text-end" readonly tabindex="-1">
        </td>
        <td class="text-center">
            <button type="button" class="btn btn-sm btn-danger btn-hapus-baris">&times;</button>
        </td>
    </tr>
</template>

{{-- Modal cari harga dari semua invoice --}}
<div class="modal fade" id="modal-cari-harga" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Cari Harga Barang <small class="text-muted fs-6">(dari semua invoice)</small></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <input type="text" id="input-cari-harga" class="form-control mb-3" placeholder="Ketik nama barang (min. 2 huruf)" autocomplete="off">
                <div id="hasil-cari-harga" class="text-muted small">Ketik nama barang untuk mencari.</div>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
(function () {
    const existingItems = @json($existingItems ?? []);
    let rowIndex = 0;
    const tbody = document.getElementById('tbody-barang');
    const template = document.getElementById('row-template');
    const pakaiPpnCheckbox = document.getElementById('pakai_ppn');
    const inputPpnPersen = document.getElementById('ppn_persen');

    function formatRupiah(angka) {
        angka = parseFloat(angka);
        if (isNaN(angka)) return '';
        return new Intl.NumberFormat('id-ID').format(angka);
    }

    function unformat(str) {
        return parseFloat((str || '0').toString().replace(/\./g, '').replace(',', '.')) || 0;
    }

    function esc(str) {
        const div = document.createElement('div');
        div.textContent = str ?? '';
        return div.innerHTML;
    }

    // ===== Nomor urut 1, 2, 3, ... =====
    function renumber() {
        tbody.querySelectorAll('tr.row-barang').forEach((row, i) => {
            row.querySelector('.cell-no').textContent = i + 1;
        });
    }

    function hitungBaris(row) {
        const qty = parseFloat(row.querySelector('.input-qty').value) || 0;
        const harga = unformat(row.querySelector('.input-harga').value);
        row.querySelector('.input-total').value = formatRupiah(qty * harga);
    }

    // ===== Jumlah harga semua barang =====
    function hitungGrandTotal() {
        let subtotal = 0;
        const rows = tbody.querySelectorAll('tr.row-barang');
        rows.forEach(row => {
            const qty = parseFloat(row.querySelector('.input-qty').value) || 0;
            subtotal += qty * unformat(row.querySelector('.input-harga').value);
        });

        const pakaiPpn = pakaiPpnCheckbox && pakaiPpnCheckbox.checked;
        const ppnPersen = pakaiPpn ? (parseFloat(inputPpnPersen?.value) || 0) : 0;
        const ppnNominal = subtotal * ppnPersen / 100;

        document.getElementById('display-jumlah-barang').textContent = rows.length;
        document.getElementById('display-subtotal').textContent = formatRupiah(subtotal);
        document.getElementById('row-ppn').style.display = pakaiPpn ? '' : 'none';
        document.getElementById('display-ppn-persen').textContent = ppnPersen;
        document.getElementById('display-ppn-nominal').textContent = formatRupiah(ppnNominal);
        document.getElementById('display-grand-total').textContent = formatRupiah(subtotal + ppnNominal);
    }

    function tambahBaris(data = null) {
        const clone = template.content.cloneNode(true);
        clone.querySelectorAll('[name]').forEach(el => {
            el.name = el.name.replace('__INDEX__', rowIndex);
        });
        const row = clone.querySelector('.row-barang');

        if (data) {
            row.querySelector('.input-id').value = data.id ?? '';
            if (data.barang_id) row.querySelector('.select-barang').value = data.barang_id;
            row.querySelector('.input-nama-barang').value = data.nama_barang ?? '';
            row.querySelector('.input-qty').value = data.qty ?? '';
            row.querySelector('.input-satuan').value = data.satuan ?? '';
            row.querySelector('.input-harga').value = data.harga ? formatRupiah(data.harga) : '';
            hitungBaris(row);

            // barang yang sudah ditagihkan dikunci (tidak bisa diubah / dihapus)
            if (data.invoice_id) {
                row.classList.add('table-success');
                row.dataset.locked = '1';
                row.querySelectorAll('input:not([type=hidden])').forEach(el => el.readOnly = true);
                const select = row.querySelector('.select-barang');
                select.disabled = true;
                const hiddenBarang = document.createElement('input');
                hiddenBarang.type = 'hidden';
                hiddenBarang.name = select.name;
                hiddenBarang.value = select.value;
                select.after(hiddenBarang);
                row.querySelector('.btn-cari-harga').remove();
                row.querySelector('.btn-hapus-baris').remove();
                const badge = row.querySelector('.badge-ditagih');
                badge.innerHTML = `<span class="badge bg-success">Sudah ditagih: ${esc(data.no_invoice || '-')}</span>`;
                badge.style.display = '';
            }
        }

        tbody.appendChild(clone);
        rowIndex++;
        renumber();
        hitungGrandTotal();
    }

    document.getElementById('btn-tambah-barang').addEventListener('click', () => tambahBaris());

    tbody.addEventListener('change', function (e) {
        const row = e.target.closest('tr');
        if (!row || row.dataset.locked) return;

        if (e.target.classList.contains('select-barang')) {
            const opt = e.target.selectedOptions[0];
            if (opt && opt.value) {
                row.querySelector('.input-nama-barang').value = opt.dataset.nama || '';
                row.querySelector('.input-satuan').value = opt.dataset.satuan || '';
                row.querySelector('.input-harga').value = opt.dataset.harga ? formatRupiah(opt.dataset.harga) : '';
            }
            hitungBaris(row);
            hitungGrandTotal();
        }
    });

    tbody.addEventListener('input', function (e) {
        const row = e.target.closest('tr');
        if (!row || row.dataset.locked) return;

        if (e.target.classList.contains('input-harga')) {
            const cursorAtEnd = e.target.selectionStart === e.target.value.length;
            const raw = unformat(e.target.value);
            e.target.value = raw ? formatRupiah(raw) : '';
            if (cursorAtEnd) {
                e.target.setSelectionRange(e.target.value.length, e.target.value.length);
            }
        }
        if (e.target.classList.contains('input-qty') || e.target.classList.contains('input-harga')) {
            hitungBaris(row);
            hitungGrandTotal();
        }
    });

    tbody.addEventListener('click', function (e) {
        if (e.target.classList.contains('btn-hapus-baris')) {
            e.target.closest('tr').remove();
            renumber();
            hitungGrandTotal();
        }
    });

    pakaiPpnCheckbox?.addEventListener('change', hitungGrandTotal);
    inputPpnPersen?.addEventListener('input', hitungGrandTotal);

    // sebelum submit: harga dikirim sebagai angka polos.
    // Didaftarkan setelah DOMContentLoaded supaya jalan paling akhir (setelah validasi lain di halaman).
    document.addEventListener('DOMContentLoaded', function () {
        document.getElementById('form-dn').addEventListener('submit', function (e) {
            if (e.defaultPrevented) return;
            if (tbody.querySelectorAll('.row-barang').length === 0) {
                e.preventDefault();
                alert('Tambahkan minimal 1 barang.');
                return;
            }
            tbody.querySelectorAll('.input-harga').forEach(el => {
                el.value = el.value === '' ? '' : unformat(el.value);
            });
        });
    });

    if (existingItems.length > 0) {
        existingItems.forEach(item => tambahBaris(item));
    } else {
        tambahBaris();
    }

    // ===== Modal cari harga dari semua invoice =====
    const modalEl = document.getElementById('modal-cari-harga');
    const modal = new bootstrap.Modal(modalEl);
    const inputCari = document.getElementById('input-cari-harga');
    const hasilCari = document.getElementById('hasil-cari-harga');
    let targetRow = null;
    let debounce = null;
    let lastResults = [];

    document.addEventListener('click', function (e) {
        const btn = e.target.closest('.btn-cari-harga');
        if (!btn) return;
        targetRow = btn.closest('tr.row-barang'); // null kalau dari tombol di header
        inputCari.value = targetRow ? targetRow.querySelector('.input-nama-barang').value.trim() : '';
        modal.show();
        cari();
    });

    modalEl.addEventListener('shown.bs.modal', () => inputCari.focus());

    inputCari.addEventListener('input', function () {
        clearTimeout(debounce);
        debounce = setTimeout(cari, 300);
    });

    function cari() {
        const q = inputCari.value.trim();
        if (q.length < 2) {
            hasilCari.innerHTML = '<div class="text-muted small">Ketik nama barang untuk mencari (min. 2 huruf).</div>';
            return;
        }
        hasilCari.innerHTML = '<div class="text-muted small">Mencari...</div>';

        fetch(`{{ route('harga-barang.search') }}?q=${encodeURIComponent(q)}`, { headers: { 'Accept': 'application/json' } })
            .then(res => res.json())
            .then(data => {
                if (inputCari.value.trim() !== q) return; // hasil basi
                lastResults = data;
                if (data.length === 0) {
                    hasilCari.innerHTML = `<div class="text-muted small">Tidak ditemukan barang "${esc(q)}" di invoice mana pun.</div>`;
                    return;
                }
                const rows = data.map((it, i) => `
                    <tr>
                        <td>${esc(it.nama_barang)}</td>
                        <td class="text-end fw-semibold">Rp ${formatRupiah(it.harga)}</td>
                        <td>${esc(it.satuan || '-')}</td>
                        <td>${esc(it.no_invoice)}</td>
                        <td>${esc(it.tanggal || '-')}</td>
                        <td>${esc(it.perusahaan)}</td>
                        <td>${esc(it.customer)}</td>
                        <td>${targetRow ? `<button type="button" class="btn btn-sm btn-primary btn-pakai-harga" data-i="${i}">Pakai</button>` : ''}</td>
                    </tr>`).join('');
                hasilCari.innerHTML = `
                    <table class="table table-sm table-hover table-bordered align-middle mb-0">
                        <thead><tr>
                            <th>Nama Barang</th><th class="text-end">Harga</th><th>Satuan</th>
                            <th>No. Invoice</th><th>Tanggal</th><th>Perusahaan</th><th>Customer</th><th></th>
                        </tr></thead>
                        <tbody>${rows}</tbody>
                    </table>
                    ${data.length >= 50 ? '<div class="text-muted small mt-2">Menampilkan 50 hasil terbaru. Perjelas kata kunci untuk hasil lebih spesifik.</div>' : ''}`;
            })
            .catch(() => {
                hasilCari.innerHTML = '<div class="text-danger small">Gagal mencari harga. Coba lagi.</div>';
            });
    }

    hasilCari.addEventListener('click', function (e) {
        const btn = e.target.closest('.btn-pakai-harga');
        if (!btn || !targetRow) return;
        const it = lastResults[btn.dataset.i];

        targetRow.querySelector('.input-harga').value = formatRupiah(it.harga);
        const nama = targetRow.querySelector('.input-nama-barang');
        if (!nama.value.trim()) nama.value = it.nama_barang;
        const satuan = targetRow.querySelector('.input-satuan');
        if (!satuan.value.trim() && it.satuan) satuan.value = it.satuan;

        hitungBaris(targetRow);
        hitungGrandTotal();
        modal.hide();
    });
})();
</script>
@endpush
