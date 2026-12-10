<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeliveryNoteItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'delivery_note_id', 'invoice_id', 'barang_id', 'nama_barang',
        'qty', 'satuan', 'harga', 'total',
    ];

    public function deliveryNote(): BelongsTo
    {
        return $this->belongsTo(DeliveryNote::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function getSudahDitagihAttribute(): bool
    {
        return $this->invoice_id !== null;
    }

    public function barang(): BelongsTo
    {
        return $this->belongsTo(Barang::class);
    }
}