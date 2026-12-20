<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Comunicados em massa (WhatsApp) para quem já abriu chamado.
 *
 * Seguindo o princípio do projeto (banco compartilhado, sem API entre os
 * dois serviços), o painel só GRAVA o que deve ser enviado e o bot envia.
 * Usa tabelas próprias, e não a fila `whatsapp_outbox`, por dois motivos:
 * o envio em massa precisa de ritmo lento e controlado (o bot cuida disso)
 * e assim os códigos de verificação do login nunca ficam presos atrás de
 * um comunicado.
 *
 * - comunicados: o texto, quem enviou e o andamento
 * - comunicado_destinatarios: uma linha por pessoa, já com a mensagem final
 * - comunicado_optouts: quem respondeu PARAR (o bot grava, o painel respeita)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('comunicados', function (Blueprint $table) {
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_0900_ai_ci';

            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('tipo', 10)->default('envio');       // envio | teste
            $table->text('mensagem');
            $table->boolean('personalizar')->default(false);
            $table->unsignedInteger('total')->default(0);
            $table->string('status', 12)->default('enviando');  // enviando | concluido | cancelado
            $table->timestamp('concluido_em')->nullable();
            $table->timestamp('cancelado_em')->nullable();
            $table->timestamps();

            $table->index(['tipo', 'status']);
        });

        Schema::create('comunicado_destinatarios', function (Blueprint $table) {
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_0900_ai_ci';

            $table->id();
            $table->foreignId('comunicado_id')->constrained('comunicados')->cascadeOnDelete();
            $table->string('numero', 20);
            $table->string('nome', 100)->nullable();
            // Texto FINAL desta pessoa (saudação + mensagem + rodapé): o bot
            // só envia, não monta nada.
            $table->text('mensagem');
            $table->string('status', 12)->default('pendente');  // pendente | enviado | falhou | cancelado
            $table->unsignedTinyInteger('tentativas')->default(0);
            $table->string('erro', 255)->nullable();
            $table->timestamp('enviado_em')->nullable();
            $table->timestamps();

            $table->unique(['comunicado_id', 'numero']);
            $table->index(['comunicado_id', 'status']);
            $table->index(['status', 'id']);
        });

        Schema::create('comunicado_optouts', function (Blueprint $table) {
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_0900_ai_ci';

            $table->id();
            $table->string('numero', 20)->unique();
            $table->string('jid', 80)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('comunicado_optouts');
        Schema::dropIfExists('comunicado_destinatarios');
        Schema::dropIfExists('comunicados');
    }
};
