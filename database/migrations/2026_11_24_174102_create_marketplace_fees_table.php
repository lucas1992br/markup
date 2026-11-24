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
        Schema::create('marketplace_fees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('marketplace_account_id')->constrained()->restrictOnDelete();
            $table->decimal('commission_rate', 7, 4);
            $table->decimal('fixed_fee', 14, 2)->default(0);
            $table->decimal('average_shipping', 14, 2)->default(0);
            $table->date('effective_from');
            $table->timestamps();

            $table->unique(['marketplace_account_id', 'effective_from']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('marketplace_fees');
    }
};
