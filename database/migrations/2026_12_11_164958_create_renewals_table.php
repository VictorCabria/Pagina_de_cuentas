<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pagos de renovación de una cuenta ya entregada (dinero que entra aparte de la orden).
     * Guarda el cliente y la plataforma para que el pago siga contando si la cuenta se borra.
     */
    public function up(): void
    {
        Schema::create('renewals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subscription_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('service_id')->nullable()->constrained()->nullOnDelete();
            $table->string('customer_name', 80);
            $table->string('customer_phone', 20)->nullable()->index();
            $table->unsignedTinyInteger('months');
            $table->decimal('amount', 12, 2);
            $table->string('currency', 3);
            $table->date('paid_on')->index();
            $table->date('expires_on');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('renewals');
    }
};
