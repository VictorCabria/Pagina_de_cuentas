<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Renovación de cuentas compradas: precio por mes y, en la compra que renueva a otra,
     * cuál renovó y desde qué fecha se extiende (el vencimiento anterior).
     */
    public function up(): void
    {
        Schema::table('purchases', function (Blueprint $table) {
            $table->decimal('renewal_price', 12, 2)->nullable()->after('expires_on');
            // Único: cada compra se renueva una sola vez (la siguiente renovación sale de la nueva).
            $table->foreignId('renewed_from_id')->nullable()->unique()->after('renewal_price')
                ->constrained('purchases')->nullOnDelete();
            $table->date('renews_from')->nullable()->after('renewed_from_id');
        });
    }

    public function down(): void
    {
        Schema::table('purchases', function (Blueprint $table) {
            $table->dropConstrainedForeignId('renewed_from_id');
            $table->dropColumn(['renewal_price', 'renews_from']);
        });
    }
};
