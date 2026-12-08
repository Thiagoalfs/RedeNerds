<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('equipe_cargos')) {
            Schema::create('equipe_cargos', function (Blueprint $table) {
                $table->id();
                $table->string('nome', 100)->unique();
                $table->string('cor', 20)->default('#27acff');
                $table->integer('ordem')->default(0);
                $table->dateTime('criado_em')->nullable();
            });
        }

        if (! Schema::hasTable('equipe')) {
            Schema::create('equipe', function (Blueprint $table) {
                $table->id();
                $table->string('nick', 100);
                $table->string('cargo', 100);
                $table->dateTime('criado_em')->nullable();
            });
        }

        if (! Schema::hasTable('usuarios')) {
            Schema::create('usuarios', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('equipe_id')->nullable()->unique();
                $table->string('usuario', 100);
                $table->string('email', 255)->nullable()->unique();
                $table->string('email_recuperacao', 255)->nullable();
                $table->string('senha', 255);
                $table->boolean('admin')->default(false);
                $table->string('reset_token_hash', 64)->nullable()->index();
                $table->dateTime('reset_expira_em')->nullable();
            });
        }

        if (! Schema::hasTable('servidores')) {
            Schema::create('servidores', function (Blueprint $table) {
                $table->id();
                $table->string('servername', 100);
                $table->string('nome', 100)->nullable();
                $table->string('title', 150)->nullable();
                $table->string('icon', 255)->nullable();
                $table->string('bg_image', 255)->nullable();
                $table->text('descricao')->nullable();
                $table->text('features')->nullable();
                $table->string('modpackurl', 500)->nullable();
                $table->string('ip', 150)->nullable();
                $table->string('themecolor', 20)->nullable()->default('#B971DA');
                $table->boolean('enabled')->default(true);
                $table->string('discord_role_id', 30)->nullable();
                $table->dateTime('created_at')->nullable();
            });
        }

        if (! Schema::hasTable('vips')) {
            Schema::create('vips', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('servidor_id')->nullable();
                $table->string('servidor', 100)->nullable();
                $table->string('nome', 100);
                $table->string('packageId', 100)->nullable();
                $table->decimal('preco', 10, 2)->default(0);
                $table->integer('duracao_dias')->default(30);
                $table->boolean('destaque')->default(false);
                $table->boolean('ativo')->default(true);
                $table->string('cor1', 20)->nullable()->default('#ffffff');
                $table->string('cor2', 20)->nullable()->default('#ffffff');
                $table->string('cor_tipo', 20)->default('colorwheel');
                $table->text('cor_string')->nullable();
                $table->string('imagem_kit', 500)->nullable();
                $table->text('vantagens')->nullable();
            });
        }

        if (! Schema::hasTable('categorias_pacotes')) {
            Schema::create('categorias_pacotes', function (Blueprint $table) {
                $table->id();
                $table->string('nome', 60);
                $table->string('slug', 80)->unique();
                $table->string('icone', 60)->default('fa-solid fa-box-open');
                $table->integer('ordem')->default(0);
                $table->boolean('ativo')->default(true);
                $table->dateTime('criado_em')->nullable();
            });
        }

        if (! Schema::hasTable('chaves')) {
            Schema::create('chaves', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('servidor_id')->nullable();
                $table->string('servidor', 100)->default('');
                $table->unsignedBigInteger('categoria_id')->nullable();
                $table->string('nome', 100);
                $table->string('imagem', 255)->nullable();
                $table->string('packageId', 100);
                $table->decimal('preco', 10, 2)->default(0);
                $table->boolean('destaque')->default(false);
                $table->boolean('permite_multiplo')->default(true);
                $table->boolean('ativo')->default(true);
                $table->string('cor1', 20)->default('#FFD700');
                $table->string('cor2', 20)->default('#FFA500');
                $table->string('cor_tipo', 20)->default('colorwheel');
                $table->text('cor_string')->nullable();
                $table->text('vantagens')->nullable();
                $table->dateTime('criado_em')->nullable();
            });
        }

        if (! Schema::hasTable('cupons')) {
            Schema::create('cupons', function (Blueprint $table) {
                $table->id();
                $table->string('codigo', 50)->unique();
                $table->decimal('porcentagem_desconto', 5, 2);
                $table->unsignedBigInteger('servidor_id')->nullable();
                $table->dateTime('expira_em');
                $table->boolean('ativo')->default(true);
                $table->integer('usos_total')->default(0);
                $table->dateTime('criado_em')->nullable();
            });
        }

        if (! Schema::hasTable('pedidos')) {
            Schema::create('pedidos', function (Blueprint $table) {
                $table->id();
                $table->string('txid', 100)->nullable();
                $table->string('mp_payment_id', 100)->nullable();
                $table->string('nick', 50);
                $table->string('destinatario', 32)->nullable();
                $table->string('payer_email', 150)->nullable();
                $table->string('payer_cpf', 20)->nullable();
                $table->char('pais_ip', 2)->nullable();
                $table->string('tipo_conta', 20)->default('original');
                $table->unsignedBigInteger('servidor_id')->nullable();
                $table->string('servidor', 100)->nullable();
                $table->string('tipo_produto', 20)->default('vip');
                $table->integer('quantidade')->default(1);
                $table->unsignedBigInteger('chave_id')->nullable();
                $table->unsignedBigInteger('vip_id')->nullable();
                $table->string('vip_nome', 150)->nullable();
                $table->string('cupom_codigo', 50)->nullable();
                $table->boolean('cupom_computado')->default(false);
                $table->decimal('valor', 10, 2)->default(0);
                $table->decimal('valor_original', 10, 2)->nullable();
                $table->decimal('desconto_aplicado', 10, 2)->default(0);
                $table->decimal('valor_total', 10, 2)->nullable();
                $table->string('status', 20)->default('pendente');
                $table->string('status_detail', 100)->nullable();
                $table->string('metodo_pagamento', 30)->default('pix');
                $table->integer('parcelas')->default(1);
                $table->string('card_first_six_digits', 10)->nullable();
                $table->string('card_last_four_digits', 10)->nullable();
                $table->string('card_payment_method_id', 50)->nullable();
                $table->text('pix_copia_cola')->nullable();
                $table->text('pix_qr_base64')->nullable();
                $table->boolean('entregue')->default(false);
                $table->dateTime('criado_em')->nullable();
                $table->dateTime('pago_em')->nullable();
            });
        }

        if (! Schema::hasTable('modpacks')) {
            Schema::create('modpacks', function (Blueprint $table) {
                $table->id();
                $table->string('nome', 120);
                $table->string('slug', 120)->unique();
                $table->text('descricao')->nullable();
                $table->string('foto', 255)->nullable();
                $table->string('banner', 255)->nullable();
                $table->boolean('ativo')->default(true);
                $table->unsignedBigInteger('downloads_total')->default(0);
                $table->string('criado_por', 100)->nullable();
                $table->dateTime('created_at')->nullable();
                $table->dateTime('updated_at')->nullable();
            });
        }

        if (! Schema::hasTable('modpack_versoes')) {
            Schema::create('modpack_versoes', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('modpack_id');
                $table->string('versao', 50);
                $table->text('changelog')->nullable();
                $table->string('tipo_origem', 20)->default('upload');
                $table->string('arquivo_path', 255)->nullable();
                $table->string('arquivo_url', 500)->nullable();
                $table->string('nome_arquivo', 255);
                $table->unsignedBigInteger('tamanho_bytes')->nullable();
                $table->char('sha256', 64)->nullable();
                $table->boolean('is_latest')->default(false);
                $table->boolean('ativo')->default(true);
                $table->unsignedBigInteger('downloads')->default(0);
                $table->string('criado_por', 100)->nullable();
                $table->dateTime('created_at')->nullable();
                $table->dateTime('updated_at')->nullable();
                $table->unique(['modpack_id', 'versao']);
            });
        }

        if (! Schema::hasTable('wiki_categorias')) {
            Schema::create('wiki_categorias', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('servidor_id');
                $table->string('nome', 100);
                $table->string('slug', 120);
                $table->string('icone', 80)->default('fa-solid fa-folder');
                $table->integer('ordem')->default(0);
                $table->dateTime('criado_em')->nullable();
            });
        }

        if (! Schema::hasTable('wiki_artigos')) {
            Schema::create('wiki_artigos', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('categoria_id');
                $table->string('titulo', 200);
                $table->string('slug', 220);
                $table->text('conteudo');
                $table->string('autor', 100);
                $table->boolean('publicado')->default(true);
                $table->integer('ordem')->default(0);
                $table->integer('visualizacoes')->default(0);
                $table->dateTime('criado_em')->nullable();
                $table->dateTime('atualizado_em')->nullable();
            });
        }

        if (! Schema::hasTable('novidades')) {
            Schema::create('novidades', function (Blueprint $table) {
                $table->id();
                $table->string('titulo', 255);
                $table->text('conteudo');
                $table->string('autor', 100);
                $table->string('capa', 500)->nullable();
                $table->string('category', 100)->nullable();
                $table->string('categoria_envio', 100)->nullable();
                $table->string('discord_msg_id', 32)->nullable();
                $table->dateTime('criado_em')->nullable();
            });
        }

        if (! Schema::hasTable('parceiros')) {
            Schema::create('parceiros', function (Blueprint $table) {
                $table->id();
                $table->string('nome', 100);
                $table->string('foto', 255)->nullable();
                $table->string('youtube', 255)->nullable();
                $table->string('tiktok', 255)->nullable();
                $table->string('instagram', 255)->nullable();
                $table->string('twitch', 255)->nullable();
                $table->string('kick', 255)->nullable();
                $table->boolean('ativo')->default(true);
                $table->dateTime('criado_em')->nullable();
            });
        }

        if (! Schema::hasTable('site_uploads')) {
            Schema::create('site_uploads', function (Blueprint $table) {
                $table->id();
                $table->string('nome', 160);
                $table->string('pasta', 100);
                $table->string('caminho_publico', 300)->unique();
                $table->unsignedInteger('tamanho_bytes')->default(0);
                $table->unsignedBigInteger('usuario_id')->nullable();
                $table->string('autor_nome', 100);
                $table->dateTime('criado_em')->nullable();
            });
        }

        if (! Schema::hasTable('servidores_webhooks')) {
            Schema::create('servidores_webhooks', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('servidor_id');
                $table->string('categoria', 50);
                $table->string('webhook_url', 500);
                $table->dateTime('atualizado_em')->nullable();
                $table->unique(['servidor_id', 'categoria']);
            });
        }

        if (! Schema::hasTable('admin_logs')) {
            Schema::create('admin_logs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('usuario_id')->nullable();
                $table->string('usuario_nome', 100);
                $table->string('cargo', 100)->nullable();
                $table->string('acao', 40);
                $table->string('modulo', 50);
                $table->unsignedBigInteger('alvo_id')->nullable();
                $table->string('descricao', 500);
                $table->text('detalhes')->nullable();
                $table->string('ip', 45);
                $table->dateTime('criado_em');
            });
        }

        if (! Schema::hasTable('tentativas_login')) {
            Schema::create('tentativas_login', function (Blueprint $table) {
                $table->string('identificador', 255)->primary();
                $table->integer('tentativas')->default(0);
                $table->dateTime('bloqueado_ate')->nullable();
                $table->dateTime('ultima_tentativa')->nullable();
            });
        }

        if (! Schema::hasTable('site_cache_versions')) {
            Schema::create('site_cache_versions', function (Blueprint $table) {
                $table->string('chave', 50)->primary();
                $table->string('versao', 64);
                $table->dateTime('atualizado_em')->nullable();
            });
        }

        if (! Schema::hasTable('site_config')) {
            Schema::create('site_config', function (Blueprint $table) {
                $table->string('chave', 80)->primary();
                $table->text('valor')->nullable();
            });
        }
    }

    public function down(): void
    {
        // Non-destructive: legacy tables are shared with the public site/store.
    }
};
