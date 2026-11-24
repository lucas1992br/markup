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
        Schema::create('listings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->index()->constrained()->restrictOnDelete();
            $table->foreignId('marketplace_account_id')->constrained()->restrictOnDelete();
            $table->string('listing_code');
            $table->string('marketplace_sku')->nullable();
            $table->string('variation')->default('');
            $table->decimal('current_price', 14, 2)->nullable();
            $table->timestamps();

            $table->unique(['marketplace_account_id', 'listing_code', 'variation']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('listings');
    }
};
