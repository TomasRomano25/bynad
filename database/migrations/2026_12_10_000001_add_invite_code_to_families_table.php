<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El codigo para unirse a una familia era su id, un entero secuencial.
 *
 * Con el registro abierto, cualquiera podia escribir "3" y quedar adentro de
 * una familia ajena, viendo todos sus movimientos. El codigo pasa a ser un
 * secreto que no se puede adivinar, y se puede rotar si se filtra.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('families', function (Blueprint $table) {
            $table->string('invite_code', 16)->nullable()->unique()->after('name');
        });

        foreach (DB::table('families')->pluck('id') as $id) {
            DB::table('families')->where('id', $id)->update([
                'invite_code' => \App\Models\Family::generateInviteCode(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('families', function (Blueprint $table) {
            $table->dropUnique(['invite_code']);
            $table->dropColumn('invite_code');
        });
    }
};
