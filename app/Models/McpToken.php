<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class McpToken extends Model
{
    protected $fillable = ['user_id', 'label', 'token_hash', 'token_hint', 'last_used_at'];

    protected $hidden = ['token_hash'];

    protected $casts = ['last_used_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function hashFor(string $token): string
    {
        return hash('sha256', $token);
    }

    /** Mint a token for a user; the plain value is returned only here. */
    public static function issueFor(User $user, ?string $label = null): array
    {
        $token = bin2hex(random_bytes(32));

        $record = static::create([
            'user_id' => $user->id,
            'label' => $label,
            'token_hash' => static::hashFor($token),
            'token_hint' => substr($token, 0, 6).'...'.substr($token, -4),
        ]);

        return [$record, $token];
    }

    /** The token's owner, or null when the token is unknown. */
    public static function resolve(string $token): ?self
    {
        if ($token === '') {
            return null;
        }

        return static::with('user')
            ->where('token_hash', static::hashFor($token))
            ->first();
    }

    public function touchUsage(): void
    {
        // One write per minute at most: this runs on every single call.
        if (! $this->last_used_at || $this->last_used_at->lt(now()->subMinute())) {
            $this->forceFill(['last_used_at' => now()])->saveQuietly();
        }
    }
}
