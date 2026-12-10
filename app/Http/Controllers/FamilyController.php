<?php

namespace App\Http\Controllers;

use App\Models\Family;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class FamilyController extends Controller
{
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
        ], [
            'name.required' => 'Ingresa un nombre para la familia.',
        ]);

        try {
            $validated['usd_rate'] = \App\Models\Setting::getDefaultUsdRate();
            $family = Family::create($validated);
            $family->users()->attach($request->user()->id, ['role' => 'admin']);

            return redirect()->back()->with('success', 'La familia "' . $validated['name'] . '" fue creada. Comparti el codigo ' . $family->invite_code . ' para que otros se unan.');
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'No se pudo crear la familia. Intenta nuevamente.');
        }
    }

    public function join(Request $request)
    {
        $request->validate([
            'invite_code' => 'required|string|max:16',
        ], [
            'invite_code.required' => 'Ingresa el codigo de invitacion.',
        ]);

        // El codigo es un secreto: sin el no se entra, y no se puede adivinar.
        $family = Family::findByInviteCode($request->invite_code);

        if (! $family) {
            throw ValidationException::withMessages([
                'invite_code' => 'No existe una familia con ese codigo. Pedile a quien te invito que te lo reenvie.',
            ]);
        }

        // Cuantas personas entran en una familia depende del plan de esa familia.
        $plans = app(\App\Services\PlanService::class);

        if (! $plans->canAdd($family, 'members')) {
            throw ValidationException::withMessages([
                'invite_code' => 'Esa familia llego al tope de personas de su plan. Quien la administra puede pasarla a premium.',
            ]);
        }

        try {
            $family->users()->syncWithoutDetaching([
                $request->user()->id => ['role' => 'member'],
            ]);

            return redirect()->back()->with('success', 'Te uniste a la familia "' . $family->name . '".');
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'No se pudo unir a la familia. Intenta nuevamente.');
        }
    }

    /**
     * Cambia el codigo de invitacion. Quien tenga el anterior deja de poder
     * entrar; los que ya son miembros no se ven afectados.
     */
    public function rotateCode(Request $request)
    {
        $family = $request->user()->families()->first();

        if (! $family) {
            return redirect()->back()->with('error', 'No perteneces a ninguna familia.');
        }

        // Solo un administrador de la familia puede cortar el acceso.
        $role = $family->users()->where('users.id', $request->user()->id)->first()?->pivot->role;

        if ($role !== 'admin') {
            return redirect()->back()->with('error', 'Solo un administrador de la familia puede cambiar el codigo.');
        }

        $code = $family->rotateInviteCode();

        return redirect()->back()->with('success', 'Codigo nuevo: ' . $code . '. El anterior ya no sirve.');
    }
}
