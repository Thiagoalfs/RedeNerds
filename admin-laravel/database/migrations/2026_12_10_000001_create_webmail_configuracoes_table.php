<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('webmail_configuracoes')) {
            Schema::create('webmail_configuracoes', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('usuario_id')->unique();
                $table->string('nome_exibicao', 120)->nullable();
                $table->mediumText('assinatura')->nullable();
                $table->string('assinatura_tipo', 16)->default('texto');
                $table->boolean('assinatura_em_respostas')->default(true);
                $table->unsignedTinyInteger('mensagens_por_pagina')->default(25);
                $table->boolean('carregar_imagens_externas')->default(false);
                $table->string('densidade', 16)->default('normal');
                $table->timestamp('updated_at')->nullable()->useCurrent()->useCurrentOnUpdate();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('webmail_configuracoes');
    }
};
