<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Family extends Model
{
    protected $fillable = ['name', 'invite_code', 'plan', 'plan_expires_at', 'usd_rate'];

    protected $casts = [
        'usd_rate' => 'decimal:2',
        'plan_expires_at' => 'datetime',
    ];

    /**
     * Toda familia nace con su codigo, sin importar desde donde se cree: si
     * faltara, nadie podria invitar a su pareja.
     */
    protected static function booted(): void
    {
        static::creating(function (self $family) {
            if (! $family->invite_code) {
                $family->invite_code = static::generateInviteCode();
            }
        });
    }

    /**
     * Un codigo que no se puede adivinar, para invitar a alguien a la familia.
     *
     * Sin digitos ni letras que se confundan al dictarlo (0/O, 1/I/L), porque
     * en la practica estos codigos se pasan por WhatsApp o en voz alta.
     */
    public static function generateInviteCode(): string
    {
        $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

        do {
            $code = '';

            for ($i = 0; $i < 10; $i++) {
                $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
        } while (static::where('invite_code', $code)->exists());

        return $code;
    }

    /** Corta el acceso de quien tenga el codigo viejo. */
    public function rotateInviteCode(): string
    {
        $this->invite_code = static::generateInviteCode();
        $this->save();

        return $this->invite_code;
    }

    /** Busca una familia por su codigo, tolerando como se haya tipeado. */
    public static function findByInviteCode(?string $code): ?self
    {
        $code = strtoupper(trim((string) $code));

        if ($code === '') {
            return null;
        }

        return static::where('invite_code', $code)->first();
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('role')->withTimestamps();
    }
}
