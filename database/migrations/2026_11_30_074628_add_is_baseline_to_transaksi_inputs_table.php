<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('transaksi_inputs', function (Blueprint $table) {
            $table->boolean('is_baseline')->default(false)->after('is_locked');
            $table->index(['year', 'month', 'is_baseline'], 'idx_transaksi_baseline');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('transaksi_inputs', function (Blueprint $table) {
            $table->dropIndex('idx_transaksi_baseline');
            $table->dropColumn('is_baseline');
        });
    }
};
