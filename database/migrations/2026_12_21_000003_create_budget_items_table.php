<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Presupuesto: cuentas que se piensa comprar. Es solo un estimado,
     * no cuenta como inversión ni entra en Finanzas.
     */
    public function up(): void
    {
        Schema::create('budget_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $table->string('description', 120)->nullable();
            $table->unsignedSmallInteger('quantity')->default(1);
            $table->decimal('unit_amount', 12, 2);
            $table->string('currency', 3);
            $table->date('planned_on')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('budget_items');
    }
};
