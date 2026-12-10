<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Family;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class RegisteredUserController extends Controller
{
    /**
     * Display the registration view.
     */
    public function create(): Response
    {
        return Inertia::render('Auth/Register');
    }

    /**
     * Handle an incoming registration request.
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|lowercase|email|max:255|unique:'.User::class,
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
            'family_code' => 'nullable|string',
        ], [
            'name.required' => 'El nombre es obligatorio.',
            'email.required' => 'El email es obligatorio.',
            'email.email' => 'Ingresa un email valido.',
            'email.unique' => 'Ya existe una cuenta con ese email. ¿Quizas querías iniciar sesion?',
            'password.required' => 'La contraseña es obligatoria.',
            'password.confirmed' => 'Las contraseñas no coinciden.',
        ]);

        $joining = null;

        if ($request->filled('family_code')) {
            $joining = Family::findByInviteCode($request->family_code);

            if (! $joining) {
                throw ValidationException::withMessages([
                    'family_code' => 'Ese codigo de familia no existe. Pedile a quien te invito que te lo reenvie.',
                ]);
            }

            if (! app(\App\Services\PlanService::class)->canAdd($joining, 'members')) {
                throw ValidationException::withMessages([
                    'family_code' => 'Esa familia llego al tope de personas de su plan. Quien la administra puede pasarla a premium.',
                ]);
            }
        }

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
        ]);

        // Unirse a una familia existente solo con su codigo de invitacion.
        // Antes alcanzaba con el id (un entero secuencial), asi que se podia
        // entrar a una familia ajena adivinando el numero.
        if ($joining) {
            $joining->users()->attach($user->id, ['role' => 'member']);
        }

        if (!$user->families()->exists()) {
            $family = Family::create([
                'name' => 'Familia de ' . $request->name,
                'usd_rate' => \App\Models\Setting::getDefaultUsdRate(),
            ]);
            $family->users()->attach($user->id, ['role' => 'admin']);
        }

        event(new Registered($user));

        Auth::login($user);

        return redirect(route('dashboard', absolute: false));
    }
}
