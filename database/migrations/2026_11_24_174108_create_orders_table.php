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
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('marketplace_account_id')->constrained()->restrictOnDelete();
            $table->string('order_code');
            $table->date('sold_at')->index();
            $table->foreignId('order_status_id')->constrained()->restrictOnDelete();
            $table->decimal('gross_amount', 14, 2);
            $table->decimal('fees', 14, 2)->default(0);
            $table->decimal('seller_shipping', 14, 2)->default(0);
            $table->decimal('other_discounts', 14, 2)->default(0);
            $table->decimal('expected_net_amount', 14, 2);
            $table->decimal('return_cost', 14, 2)->default(0);
            $table->decimal('received_net_amount', 14, 2)->nullable();
            $table->date('expected_payout_date')->nullable();
            $table->date('payout_date')->nullable();
            $table->foreignId('reconciliation_status_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('import_id')->constrained()->restrictOnDelete();
            $table->timestamps();

            $table->unique(['marketplace_account_id', 'order_code']);
            $table->index(['marketplace_account_id', 'sold_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
