<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DeliveryNote extends Model
{
    use HasFactory;

    protected $fillable = [
        'perusahaan_id', 'customer_id', 'user_id', 'no_po',
        'no_delivery_note', 'tanggal', 'catatan',
        'pakai_ppn', 'ppn_persen',
    ];

    protected $casts = [
        'tanggal' => 'date',
        'pakai_ppn' => 'boolean',
        'ppn_persen' => 'decimal:2',
    ];

    public function perusahaan(): BelongsTo
    {
        return $this->belongsTo(Perusahaan::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(DeliveryNoteItem::class);
    }

    public function invoices(): BelongsToMany
    {
        return $this->belongsToMany(Invoice::class, 'invoice_delivery_note');
    }

    public function getSudahDiinvoiceAttribute(): bool
    {
        return $this->status_tagihan === 'sudah';
    }

    /** DN yang masih punya minimal 1 item belum ditagih. */
    public function scopeBelumDitagih(Builder $query): Builder
    {
        return $query->whereHas('items', fn ($q) => $q->whereNull('invoice_id'));
    }

    /** DN yang semua itemnya sudah ditagih. */
    public function scopeSudahDitagih(Builder $query): Builder
    {
        return $query->whereHas('items')
            ->whereDoesntHave('items', fn ($q) => $q->whereNull('invoice_id'));
    }

    /** 'belum' | 'sebagian' | 'sudah' */
    public function getStatusTagihanAttribute(): string
    {
        $total = $this->items->count();
        $ditagih = $this->items->whereNotNull('invoice_id')->count();

        if ($total === 0 || $ditagih === 0) {
            return 'belum';
        }

        return $ditagih < $total ? 'sebagian' : 'sudah';
    }

    public function getSubtotalAttribute()
    {
        return $this->items->sum('total');
    }

    public function getPpnNominalAttribute()
    {
        if (!$this->pakai_ppn) {
            return 0;
        }

        return $this->subtotal * ($this->ppn_persen / 100);
    }

    public function getGrandTotalAttribute()
    {
        return $this->subtotal + $this->ppn_nominal;
    }
}