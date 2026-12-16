<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('insumo_ajustes_precio', function (Blueprint $t) {
            $t->id();
            $t->foreignId('insumo_id')->constrained('insumos')->cascadeOnDelete();
            $t->enum('tipo', ['porcentaje', 'monto', 'precio_final']);
            $t->decimal('valor', 12, 2);
            $t->boolean('activo')->default(true);
            $t->string('motivo')->nullable();
            $t->foreignId('id_user')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['insumo_id', 'activo']);
        });

        Schema::table('detalle_ventas', function (Blueprint $t) {
            $t->decimal('precio_base_usd', 15, 2)->nullable()->after('precio_unitario');
            $t->foreignId('ajuste_precio_id')->nullable()->after('precio_base_usd')
              ->constrained('insumo_ajustes_precio')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('detalle_ventas', function (Blueprint $t) {
            $t->dropForeign(['ajuste_precio_id']);
            $t->dropColumn(['ajuste_precio_id', 'precio_base_usd']);
        });

        Schema::dropIfExists('insumo_ajustes_precio');
    }
};