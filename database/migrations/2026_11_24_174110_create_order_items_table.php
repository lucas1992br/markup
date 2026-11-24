<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->index()->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->index()->constrained()->restrictOnDelete();
            $table->foreignId('listing_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('external_listing_code');
            $table->string('external_sku')->nullable();
            $table->string('external_variation')->default('');
            $table->integer('quantity');
            $table->decimal('unit_price', 14, 2);
            $table->decimal('gross_amount', 14, 2);
            $table->decimal('allocated_fees', 14, 2)->default(0);
            $table->decimal('allocated_shipping', 14, 2)->default(0);
            $table->decimal('allocated_discounts', 14, 2)->default(0);
            $table->decimal('net_amount', 14, 2);
            $table->decimal('allocated_return_cost', 14, 2)->default(0);
            $table->decimal('unit_cost', 14, 2)->nullable();
            $table->decimal('packaging_cost', 14, 2)->nullable();
            $table->decimal('tax_amount', 14, 2)->nullable();
            $table->decimal('contribution_margin', 14, 2)->nullable();
            $table->timestamps();

            $table->index(['external_listing_code', 'external_variation']);
        });

        DB::statement(
            'CREATE INDEX order_items_unlinked_listing_index ON order_items (external_listing_code, external_variation) WHERE product_id IS NULL'
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('order_items');
    }
};
