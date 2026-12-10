<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Budget;
use App\Models\CreditCard;
use App\Models\Family;
use App\Models\Goal;

/**
 * Que puede hacer una familia segun su plan.
 *
 * Un limite solo frena cosas nuevas: lo que ya esta cargado se sigue viendo y
 * editando siempre. Bajar de plan no puede hacer desaparecer la plata de
 * alguien.
 */
class PlanService
{
    public function planOf(?Family $family): string
    {
        if (! $family) {
            return 'free';
        }

        $expired = $family->plan_expires_at && $family->plan_expires_at->isPast();

        return ($family->plan === 'premium' && ! $expired) ? 'premium' : 'free';
    }

    public function isPremium(?Family $family): bool
    {
        return $this->planOf($family) === 'premium';
    }

    /** @return int|bool|null null es sin limite */
    public function limit(?Family $family, string $what): int|bool|null
    {
        return config('plans.limits.'.$this->planOf($family).'.'.$what);
    }

    /** Cuanto hay cargado hoy de algo. */
    public function usage(?Family $family, string $what): int
    {
        if (! $family) {
            return 0;
        }

        $userIds = $family->users()->pluck('users.id');

        return match ($what) {
            'members' => $userIds->count(),
            'accounts' => Account::whereIn('user_id', $userIds)->count(),
            'credit_cards' => CreditCard::whereIn('user_id', $userIds)->count(),
            'goals' => Goal::where('family_id', $family->id)->count(),
            'budgets' => Budget::whereIn('user_id', $userIds)->count(),
            default => 0,
        };
    }

    public function canAdd(?Family $family, string $what): bool
    {
        $limit = $this->limit($family, $what);

        if ($limit === null) {
            return true;
        }

        if (is_bool($limit)) {
            return $limit;
        }

        return $this->usage($family, $what) < $limit;
    }

    /** El mensaje que ve alguien cuando se topa con el limite. */
    public function limitMessage(?Family $family, string $what): string
    {
        $limit = $this->limit($family, $what);
        [$singular, $plural] = config('plans.labels.'.$what, ['esto', 'esto']);

        $cuanto = $limit === 1 ? $singular : $limit.' '.$plural;

        return 'El plan gratis permite '.$cuanto.'. Pasa a premium para agregar mas; lo que ya tenes cargado no se toca.';
    }

    /** Lo que necesita el front para mostrar el plan y cuanto queda. */
    public function summary(?Family $family): array
    {
        $plan = $this->planOf($family);
        $counted = ['members', 'accounts', 'credit_cards', 'goals', 'budgets'];
        $usage = [];

        foreach ($counted as $what) {
            $usage[$what] = [
                'used' => $this->usage($family, $what),
                'limit' => $this->limit($family, $what),
            ];
        }

        return [
            'plan' => $plan,
            'is_premium' => $plan === 'premium',
            'expires_at' => $family?->plan_expires_at?->toDateString(),
            'usage' => $usage,
            'remote_mcp' => (bool) $this->limit($family, 'remote_mcp'),
            'report_months' => $this->limit($family, 'report_months'),
            'premium_price_ars' => config('plans.premium_price_ars'),
        ];
    }
}
