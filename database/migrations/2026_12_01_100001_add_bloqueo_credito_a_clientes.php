<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clientes', function (Blueprint $table) {
            $table->boolean('credito_bloqueado')->default(false)->after('limite_credito');
            $table->unsignedBigInteger('bloqueado_por')->nullable()->after('credito_bloqueado');
            $table->dateTime('bloqueado_en')->nullable()->after('bloqueado_por');
            $table->string('motivo_bloqueo', 255)->nullable()->after('bloqueado_en');

            $table->foreign('bloqueado_por', 'clientes_bloqueado_por_foreign')
                ->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('clientes', function (Blueprint $table) {
            $table->dropForeign('clientes_bloqueado_por_foreign');
            $table->dropColumn(['credito_bloqueado', 'bloqueado_por', 'bloqueado_en', 'motivo_bloqueo']);
        });
    }
};
