<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shop_expenses', function (Blueprint $table) {
            $table->id();
            $table->date('expense_date');
            $table->string('expense_reason', 150);
            $table->text('description')->nullable();
            $table->decimal('amount', 12, 2);
            $table->enum('payment_method', ['Cash', 'Bank Transfer', 'Cheque'])->default('Cash');
            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['expense_date', 'expense_reason']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shop_expenses');
    }
};
