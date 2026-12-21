<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Cuentas propias de las que salen los perfiles que se venden: cuántos tiene cada una
     * y cuántos están ocupados por fuera de las cuentas de clientes.
     */
    public function up(): void
    {
        Schema::create('own_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $table->string('account_email');
            $table->text('account_password')->nullable();   // cifrada
            $table->unsignedTinyInteger('profiles_total');
            $table->unsignedTinyInteger('profiles_reserved')->default(0);
            $table->date('expires_on')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['service_id', 'account_email']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('own_accounts');
    }
};
