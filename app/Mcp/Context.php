<?php

namespace App\Mcp;

use App\Models\Account;
use App\Models\Family;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

/**
 * Resolves who the MCP server is acting as.
 *
 * The web app always has an authenticated user; the MCP server runs on stdio
 * with no session, so we log a user in explicitly. Everything downstream
 * (Setting::getUsdRate(), family scoping) then behaves exactly like a browser
 * request from that user.
 */
class Context
{
    public User $user;

    public ?Family $family;

    /** @var array<int,int> */
    public array $familyUserIds;

    public float $usdRate;

    /** Act as a user resolved by email (stdio server and console). */
    public static function boot(?string $email = null): self
    {
        $email = $email ?: config('mcp.user_email');

        $user = $email
            ? User::where('email', $email)->first()
            : null;

        if (! $user) {
            // `is_approved` only exists where that migration ran, so it is used
            // as a hint when present instead of being assumed.
            $query = User::orderBy('id');

            if (Schema::hasColumn('users', 'is_approved')) {
                $query = User::where('is_approved', true)->orderBy('id');
            }

            $user = $query->first() ?? User::orderBy('id')->first();
        }

        if (! $user) {
            throw new \RuntimeException('No hay usuarios en la base de datos; no se puede iniciar el MCP.');
        }

        return self::bootAs($user);
    }

    /** Act as a specific user (remote endpoint, where the token identifies them). */
    public static function bootAs(User $user): self
    {
        $self = new self();

        Auth::login($user);

        $self->user = $user;
        $self->family = $user->families()->first();
        $self->familyUserIds = $self->family
            ? $self->family->users()->pluck('users.id')->all()
            : [$user->id];
        $self->usdRate = $user->usdRate();

        return $self;
    }

    /**
     * The user a record should belong to: an explicit id, a person's name, or
     * the acting user.
     */
    public function resolveUserId(array $args): int
    {
        if (! empty($args['user_id'])) {
            $id = (int) $args['user_id'];
            if (! in_array($id, $this->familyUserIds, true)) {
                throw new ToolError("El usuario {$id} no pertenece a tu familia.");
            }

            return $id;
        }

        if (! empty($args['person'])) {
            return $this->resolvePerson($args['person']);
        }

        return $this->user->id;
    }

    /** Match a family member by name, case-insensitively and by prefix. */
    public function resolvePerson(string $name): int
    {
        $members = $this->members();

        foreach ($members as $m) {
            if (mb_strtolower($m['name']) === mb_strtolower($name)) {
                return $m['id'];
            }
        }

        $matches = $members->filter(
            fn ($m) => str_starts_with(mb_strtolower($m['name']), mb_strtolower($name))
        );

        if ($matches->count() === 1) {
            return $matches->first()['id'];
        }

        $names = $members->pluck('name')->implode(', ');

        throw new ToolError(
            $matches->count() > 1
                ? "\"{$name}\" es ambiguo. Miembros: {$names}."
                : "No encontre a \"{$name}\" en tu familia. Miembros: {$names}."
        );
    }

    public function members()
    {
        $users = $this->family
            ? $this->family->users()->get(['users.id', 'users.name', 'users.email'])
            : collect([$this->user]);

        // Drop the pivot so the payload stays readable for the model.
        return $users->map(fn ($u) => [
            'id' => $u->id,
            'name' => $u->name,
            'email' => $u->email,
        ]);
    }

    /** Guard against touching another family's data. */
    public function assertOwned(?Model $model, string $what = 'registro'): Model
    {
        if (! $model) {
            throw new ToolError("No existe ese {$what}.");
        }

        if (isset($model->user_id) && ! in_array((int) $model->user_id, $this->familyUserIds, true)) {
            throw new ToolError("Ese {$what} no pertenece a tu familia.");
        }

        return $model;
    }

    public function account(int $id): Account
    {
        $account = Account::find($id);

        if (! $account || ! in_array((int) $account->user_id, $this->familyUserIds, true)) {
            throw new ToolError("No existe la cuenta {$id} en tu familia.");
        }

        return $account;
    }

    /** Normalise any amount to ARS for comparisons and totals. */
    public function toArs(float $amount, ?string $currency): float
    {
        return ($currency ?? 'ARS') === 'USD'
            ? round($amount * $this->usdRate, 2)
            : round($amount, 2);
    }

    public function toUsd(float $amount, ?string $currency): float
    {
        return ($currency ?? 'ARS') === 'USD'
            ? round($amount, 2)
            : round($amount / $this->usdRate, 2);
    }
}
