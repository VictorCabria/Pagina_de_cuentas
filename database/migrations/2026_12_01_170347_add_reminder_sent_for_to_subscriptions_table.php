<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Vencimiento por el que ya se le envió al cliente el recordatorio automático
     * por WhatsApp. Si la cuenta se renueva, se le vuelve a enviar para el nuevo.
     */
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->date('reminder_sent_for')->nullable()->after('expiry_alerted_for');
        });
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropColumn('reminder_sent_for');
        });
    }
};
