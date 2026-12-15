<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('landing_carousel', function (Blueprint $table) {
            $table->id();
            $table->foreignId('insumo_id')->constrained('insumos')->cascadeOnDelete();
            $table->foreignId('foto_id')->nullable()->constrained('insumo_fotos')->nullOnDelete();
            $table->string('titulo')->nullable();
            $table->string('subtitulo')->nullable();
            $table->integer('orden')->default(0);
            $table->boolean('activo')->default(true);
            $table->timestamps();
            $table->unique('insumo_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('landing_carousel');
    }
};