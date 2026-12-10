<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Penanda item DN sudah ditagihkan di invoice mana.
        // Memungkinkan 1 DN dipecah: sebagian item ditagih, sisanya belum.
        Schema::table('delivery_note_items', function (Blueprint $table) {
            $table->foreignId('invoice_id')->nullable()->after('delivery_note_id')
                ->constrained()->nullOnDelete();
        });

        // Data lama: DN yang sudah terhubung ke invoice dianggap seluruh itemnya sudah ditagih.
        $pivots = DB::table('invoice_delivery_note')
            ->select('delivery_note_id', DB::raw('MIN(invoice_id) as invoice_id'))
            ->groupBy('delivery_note_id')
            ->get();

        foreach ($pivots as $pivot) {
            DB::table('delivery_note_items')
                ->where('delivery_note_id', $pivot->delivery_note_id)
                ->update(['invoice_id' => $pivot->invoice_id]);
        }
    }

    public function down(): void
    {
        Schema::table('delivery_note_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('invoice_id');
        });
    }
};
