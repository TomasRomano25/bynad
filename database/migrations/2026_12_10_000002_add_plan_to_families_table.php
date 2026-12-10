<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El plan vive en la familia y no en el usuario, porque los datos son
 * compartidos: si la pareja comparte cuentas, comparte el plan.
 *
 * Las familias que ya existen quedan en premium: nadie que ya estaba usando la
 * app se tiene que encontrar de golpe con que no puede cargar una cuenta mas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('families', function (Blueprint $table) {
            $table->string('plan', 20)->default('free')->after('invite_code');
            $table->timestamp('plan_expires_at')->nullable()->after('plan');
        });

        DB::table('families')->update(['plan' => 'premium']);
    }

    public function down(): void
    {
        Schema::table('families', function (Blueprint $table) {
            $table->dropColumn(['plan', 'plan_expires_at']);
        });
    }
};
