@extends('layouts.main')

@section('title', 'Tambah Delivery Note')

@section('content')
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h4 class="mb-0">Tambah Delivery Note</h4>
        <a href="{{ route('delivery-note.index') }}" class="btn btn-secondary btn-sm">Kembali</a>
    </div>

    <form action="{{ route('delivery-note.store') }}" method="POST" id="form-dn">
        @csrf

        <div class="card-box mb-3">
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Perusahaan <span class="text-danger">*</span></label>
                    <select name="perusahaan_id" class="form-select @error('perusahaan_id') is-invalid @enderror">
                        <option value="">-- Pilih Perusahaan --</option>
                        @foreach($perusahaans as $perusahaan)
                            <option value="{{ $perusahaan->id }}" {{ old('perusahaan_id') == $perusahaan->id ? 'selected' : '' }}>
                                {{ $perusahaan->nama_perusahaan }}
                            </option>
                        @endforeach
                    </select>
                    @error('perusahaan_id')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <div class="col-md-6">
                    <label class="form-label">Customer <span class="text-danger">*</span></label>
                    <select name="customer_id" class="form-select @error('customer_id') is-invalid @enderror">
                        <option value="">-- Pilih Customer --</option>
                        @foreach($customers as $customer)
                            <option value="{{ $customer->id }}" {{ old('customer_id') == $customer->id ? 'selected' : '' }}>
                                {{ $customer->nama_customer }}
                            </option>
                        @endforeach
                    </select>
                    @error('customer_id')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <div class="col-md-4">
                    <label class="form-label">No. PO</label>
                    <input type="text" name="no_po" value="{{ old('no_po') }}" class="form-control @error('no_po') is-invalid @enderror">
                    @error('no_po')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <div class="col-md-4">
                    <label class="form-label">No. Delivery Note <span class="text-danger">*</span></label>
                    <input type="text" name="no_delivery_note" id="no_delivery_note" value="{{ old('no_delivery_note') }}" class="form-control @error('no_delivery_note') is-invalid @enderror" autocomplete="off">
                    @error('no_delivery_note')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                    <div id="dn-warning" class="text-danger small mt-1" style="display:none;">
                        ⚠️ Nomor ini sudah digunakan.
                    </div>
                    <div id="dn-checking" class="text-muted small mt-1" style="display:none;">
                        Mengecek nomor...
                    </div>
                </div>

                <div class="col-md-4">
                    <label class="form-label">Tanggal</label>
                    <input type="date" name="tanggal" value="{{ old('tanggal') }}" class="form-control @error('tanggal') is-invalid @enderror">
                    @error('tanggal')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <div class="col-md-4">
                    <label class="form-label d-block">PPN</label>
                    <div class="form-check form-switch mt-1">
                        <input type="checkbox" name="pakai_ppn" value="1" class="form-check-input" id="pakai_ppn"
                            {{ old('pakai_ppn') ? 'checked' : '' }}>
                        <label class="form-check-label" for="pakai_ppn">Gunakan PPN</label>
                    </div>
                </div>

                <div class="col-md-4" id="wrap-ppn-persen" style="{{ old('pakai_ppn') ? '' : 'display:none;' }}">
                    <label class="form-label">PPN (%)</label>
                    <input type="number" step="0.01" min="0" max="100" name="ppn_persen" id="ppn_persen"
                        value="{{ old('ppn_persen', 11) }}" class="form-control @error('ppn_persen') is-invalid @enderror">
                    @error('ppn_persen')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <div class="col-12">
                    <label class="form-label">Catatan</label>
                    <textarea name="catatan" rows="2" class="form-control @error('catatan') is-invalid @enderror">{{ old('catatan') }}</textarea>
                    @error('catatan')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
            </div>
        </div>

        @include('transaksi.delivery-note._items')

        <div class="text-end">
            <button type="submit" class="btn btn-primary px-4" id="btn-submit-dn">Simpan</button>
        </div>
    </form>

@endsection

@push('scripts')
<script>
    // ====== Cek duplikasi No. Delivery Note ======
    const noDnInput = document.getElementById('no_delivery_note');
    const dnWarning = document.getElementById('dn-warning');
    const dnChecking = document.getElementById('dn-checking');
    let dnIsDuplicate = false;

    noDnInput.addEventListener('blur', function () {
        const nilai = this.value.trim();
        if (!nilai) {
            dnWarning.style.display = 'none';
            dnIsDuplicate = false;
            return;
        }

        dnChecking.style.display = 'block';
        dnWarning.style.display = 'none';

        fetch(`{{ route('delivery-note.check-nomor') }}`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}'
            },
            body: JSON.stringify({ no_delivery_note: nilai })
        })
        .then(res => res.json())
        .then(data => {
            dnChecking.style.display = 'none';
            dnIsDuplicate = !!data.exists;
            dnWarning.style.display = dnIsDuplicate ? 'block' : 'none';
            noDnInput.classList.toggle('is-invalid', dnIsDuplicate);
        })
        .catch(() => {
            dnChecking.style.display = 'none';
            // biarkan lanjut, validasi server tetap jadi jaring pengaman
        });
    });

    document.getElementById('form-dn').addEventListener('submit', function (e) {
        if (dnIsDuplicate) {
            e.preventDefault();
            alert('No. Delivery Note sudah digunakan, silakan ganti nomor.');
            noDnInput.focus();
        }
    });

    // toggle PPN
    const pakaiPpnCheckbox = document.getElementById('pakai_ppn');
    const wrapPpnPersen = document.getElementById('wrap-ppn-persen');
    pakaiPpnCheckbox.addEventListener('change', function () {
        wrapPpnPersen.style.display = this.checked ? '' : 'none';
    });
</script>
@endpush
