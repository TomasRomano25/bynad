<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Objetivos economicos y su plan de ejecucion.
 *
 * Un objetivo no guarda su avance: lo calcula cruzando los datos que ya se
 * cargan en la app (saldos, gastos, ingresos, patrimonio). Asi el plan se
 * actualiza solo a medida que se usa la plataforma, en vez de quedar como una
 * lista de deseos que hay que mantener a mano.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('goals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('family_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name');
            $table->text('description')->nullable();

            // Que clase de desafio es, para agrupar y para la narrativa.
            $table->enum('type', ['ahorro', 'compra', 'mudanza', 'deuda', 'ingreso', 'habito', 'otro'])
                ->default('ahorro');

            // De donde sale el avance. Cada metrica se calcula con datos reales.
            $table->enum('metric', [
                'saldo_cuentas',      // suma de los saldos de las cuentas vinculadas
                'ahorro_neto',        // ingresos menos gastos desde que arranco
                'gasto_innecesario',  // gasto variable marcado innecesario
                'gasto_categoria',    // gasto en una categoria
                'ingresos',           // ingresos del periodo
                'patrimonio',         // activos mas saldos
                'manual',             // lo que se cargue a mano
            ])->default('saldo_cuentas');

            // Llegar a un monto, o no pasarse de el.
            $table->enum('direction', ['acumular', 'limitar'])->default('acumular');

            // Si se mide por mes o acumulado desde el inicio.
            $table->enum('period', ['mensual', 'total'])->default('total');

            $table->decimal('target_amount', 15, 2)->default(0);
            $table->string('currency', 10)->default('ARS');
            $table->decimal('manual_progress', 15, 2)->nullable();
            $table->string('category')->nullable();

            $table->date('start_date')->nullable();
            $table->date('target_date')->nullable();

            $table->enum('status', ['activo', 'pausado', 'cumplido', 'abandonado'])->default('activo');
            $table->unsignedTinyInteger('priority')->default(2);
            $table->text('notes')->nullable();

            $table->timestamps();

            $table->index(['family_id', 'status']);
        });

        Schema::create('goal_milestones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('goal_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->text('detail')->nullable();
            $table->decimal('target_amount', 15, 2)->nullable();
            $table->date('due_date')->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->enum('status', ['pendiente', 'en_curso', 'cumplido', 'descartado'])->default('pendiente');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['goal_id', 'position']);
        });

        // Que cuentas cuentan para el objetivo (metrica saldo_cuentas).
        Schema::create('goal_account', function (Blueprint $table) {
            $table->id();
            $table->foreignId('goal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['goal_id', 'account_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('goal_account');
        Schema::dropIfExists('goal_milestones');
        Schema::dropIfExists('goals');
    }
};
