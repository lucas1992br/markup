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
        Schema::create('fixed_expenses', function (Blueprint $table) {
            $table->id();
            $table->date('competence_month')->index();
            $table->foreignId('expense_category_id')->constrained()->restrictOnDelete();
            $table->string('description');
            $table->decimal('amount', 14, 2);
            $table->boolean('is_recurring')->default(false);
            $table->foreignId('copied_from_id')->nullable()->constrained('fixed_expenses')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['competence_month', 'copied_from_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('fixed_expenses');
    }
};
