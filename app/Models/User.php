<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable implements MustVerifyEmail
{
    use HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
        'avatar',
        'age',
        'is_admin',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_admin' => 'boolean',
        ];
    }

    /**
     * Pedir confirmacion de email se puede apagar por configuracion.
     *
     * Mientras no haya SMTP andando, exigirla dejaria a todo el mundo afuera:
     * con la opcion en false la cuenta queda usable igual, y cuando el correo
     * funcione se activa sin tocar codigo.
     */
    public function hasVerifiedEmail(): bool
    {
        if (! config('auth.require_email_verification')) {
            return true;
        }

        return ! is_null($this->email_verified_at);
    }

    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new \App\Notifications\VerificarEmail);
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new \App\Notifications\RestablecerPassword($token));
    }

    public function families(): BelongsToMany
    {
        return $this->belongsToMany(Family::class)->withPivot('role')->withTimestamps();
    }

    private ?Family $primaryFamilyMemo = null;

    private bool $primaryFamilyResolved = false;

    /**
     * The family this user primarily belongs to (first joined).
     */
    public function primaryFamily(): ?Family
    {
        if (! $this->primaryFamilyResolved) {
            $this->primaryFamilyMemo = $this->families()->first();
            $this->primaryFamilyResolved = true;
        }

        return $this->primaryFamilyMemo;
    }

    /**
     * The USD rate configured for this user's family (shared across the family).
     */
    public function usdRate(): float
    {
        return (float) ($this->primaryFamily()?->usd_rate ?? 1200);
    }

    public function accounts(): HasMany
    {
        return $this->hasMany(Account::class);
    }

    public function creditCards(): HasMany
    {
        return $this->hasMany(CreditCard::class);
    }

    public function fixedExpenses(): HasMany
    {
        return $this->hasMany(FixedExpense::class);
    }

    public function variableExpenses(): HasMany
    {
        return $this->hasMany(VariableExpense::class);
    }

    public function incomes(): HasMany
    {
        return $this->hasMany(Income::class);
    }

    public function assets(): HasMany
    {
        return $this->hasMany(Asset::class);
    }

    public function budgets(): HasMany
    {
        return $this->hasMany(Budget::class);
    }

    public function supermarketPurchases(): HasMany
    {
        return $this->hasMany(SupermarketPurchase::class);
    }
}
