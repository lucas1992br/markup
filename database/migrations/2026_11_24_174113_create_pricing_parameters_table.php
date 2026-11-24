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
        Schema::create('pricing_parameters', function (Blueprint $table) {
            $table->id();
            $table->date('competence_month')->unique();
            $table->decimal('fixed_expense_rate', 7, 4);
            $table->decimal('calculated_fixed_expense_rate', 7, 4)->nullable();
            $table->boolean('is_fixed_expense_rate_manual')->default(false);
            $table->decimal('tax_rate', 7, 4);
            $table->decimal('other_variable_expense_rate', 7, 4)->default(0);
            $table->decimal('target_margin_rate', 7, 4);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pricing_parameters');
    }
};
