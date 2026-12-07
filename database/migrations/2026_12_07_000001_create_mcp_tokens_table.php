<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One MCP token per person, so the remote endpoint can act as whoever is
 * talking to it instead of always as a single configured user.
 *
 * Only a hash is stored: a leaked database should not hand over working tokens.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mcp_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('label')->nullable();
            $table->string('token_hash', 64)->unique();
            $table->string('token_hint', 16);
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });

        // Carry over the token already configured in .env so connectors that
        // are set up keep working after this change.
        $existing = (string) env('MCP_HTTP_TOKEN', '');
        $email = (string) env('MCP_USER_EMAIL', '');

        if ($existing === '' || $email === '') {
            return;
        }

        $userId = DB::table('users')->where('email', $email)->value('id');

        if (! $userId) {
            return;
        }

        DB::table('mcp_tokens')->insert([
            'user_id' => $userId,
            'label' => 'Token original (.env)',
            'token_hash' => hash('sha256', $existing),
            'token_hint' => substr($existing, 0, 6).'...'.substr($existing, -4),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('mcp_tokens');
    }
};
