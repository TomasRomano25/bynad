<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Goal;
use App\Models\GoalMilestone;
use App\Services\GoalProgressService;
use App\Services\PlanService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class GoalController extends Controller
{
    public function index(Request $request, GoalProgressService $progress)
    {
        $user = $request->user();
        $family = $user->families()->first();
        $familyUserIds = $family ? $family->users()->pluck('users.id')->toArray() : [$user->id];

        $status = $request->get('status', 'activo');

        $query = Goal::with(['accounts', 'milestones', 'creator']);
        $query->where('family_id', $family?->id);

        if ($status !== 'todos') {
            $query->where('status', $status);
        }

        $goals = $query->orderBy('priority')->orderBy('target_date')->get()
            ->map(function (Goal $goal) use ($progress, $familyUserIds) {
                $data = $goal->toArray();
                $data['progress'] = $progress->progressFor($goal, $familyUserIds);
                $data['accounts'] = $goal->accounts->map(fn ($a) => [
                    'id' => $a->id, 'name' => $a->name, 'currency' => $a->currency, 'balance' => (float) $a->balance,
                ]);
                $data['milestones'] = $goal->milestones->map(fn (GoalMilestone $m) => [
                    'id' => $m->id,
                    'title' => $m->title,
                    'detail' => $m->detail,
                    'target_amount' => $m->target_amount !== null ? (float) $m->target_amount : null,
                    'due_date' => $m->due_date?->toDateString(),
                    'status' => $m->status,
                    'position' => $m->position,
                ]);
                $data['creator_name'] = $goal->creator?->name;

                return $data;
            });

        return Inertia::render('Goals/Index', [
            'goals' => $goals,
            'accounts' => Account::whereIn('user_id', $familyUserIds)->get(['id', 'name', 'currency', 'balance']),
            'counts' => [
                'activo' => Goal::where('family_id', $family?->id)->where('status', 'activo')->count(),
                'cumplido' => Goal::where('family_id', $family?->id)->where('status', 'cumplido')->count(),
                'pausado' => Goal::where('family_id', $family?->id)->where('status', 'pausado')->count(),
            ],
            'filters' => ['status' => $status],
            'usdRate' => $user->usdRate(),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $this->validateGoal($request);

        try {
            $family = $request->user()->families()->first();

            if (! $family) {
                return redirect()->back()->with('error', 'No perteneces a ninguna familia todavia.');
            }

            $plans = app(PlanService::class);

            if (! $plans->canAdd($family, 'goals')) {
                return redirect()->back()->with('error', $plans->limitMessage($family, 'goals'));
            }

            DB::transaction(function () use ($validated, $request, $family) {
                $goal = Goal::create([
                    ...collect($validated)->except('account_ids')->all(),
                    'family_id' => $family->id,
                    'created_by' => $request->user()->id,
                ]);

                $goal->accounts()->sync($this->familyAccountIds($request, $validated['account_ids'] ?? []));
            });

            return redirect()->back()->with('success', 'El objetivo "'.$validated['name'].'" fue creado.');
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'No se pudo crear el objetivo. Verifica los datos.');
        }
    }

    public function update(Request $request, Goal $goal)
    {
        $this->authorizeGoal($request, $goal);
        $validated = $this->validateGoal($request);

        try {
            DB::transaction(function () use ($validated, $request, $goal) {
                $goal->update(collect($validated)->except('account_ids')->all());
                $goal->accounts()->sync($this->familyAccountIds($request, $validated['account_ids'] ?? []));
            });

            return redirect()->back()->with('success', 'El objetivo "'.$goal->name.'" fue actualizado.');
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'No se pudo actualizar el objetivo.');
        }
    }

    public function destroy(Request $request, Goal $goal)
    {
        $this->authorizeGoal($request, $goal);

        try {
            $name = $goal->name;
            $goal->delete();

            return redirect()->back()->with('success', 'El objetivo "'.$name.'" fue eliminado.');
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'No se pudo eliminar el objetivo.');
        }
    }

    public function storeMilestone(Request $request, Goal $goal)
    {
        $this->authorizeGoal($request, $goal);

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'detail' => 'nullable|string',
            'target_amount' => 'nullable|numeric|min:0',
            'due_date' => 'nullable|date',
        ], [
            'title.required' => 'Escribi en que consiste el paso.',
        ]);

        GoalMilestone::create([
            ...$validated,
            'goal_id' => $goal->id,
            // El primer paso arranca en 0 para que el orden sea el mismo que
            // cuando el plan se define entero de una vez.
            'position' => GoalMilestone::where('goal_id', $goal->id)->count() === 0
                ? 0
                : (int) GoalMilestone::where('goal_id', $goal->id)->max('position') + 1,
        ]);

        return redirect()->back()->with('success', 'Paso agregado al plan.');
    }

    public function updateMilestone(Request $request, GoalMilestone $milestone)
    {
        $this->authorizeGoal($request, $milestone->goal);

        $validated = $request->validate([
            'title' => 'sometimes|required|string|max:255',
            'detail' => 'nullable|string',
            'target_amount' => 'nullable|numeric|min:0',
            'due_date' => 'nullable|date',
            'status' => 'sometimes|required|in:pendiente,en_curso,cumplido,descartado',
        ]);

        if (($validated['status'] ?? null) === 'cumplido') {
            $validated['completed_at'] = now();
        } elseif (array_key_exists('status', $validated)) {
            $validated['completed_at'] = null;
        }

        $milestone->update($validated);

        return redirect()->back()->with('success', 'Paso actualizado.');
    }

    public function destroyMilestone(Request $request, GoalMilestone $milestone)
    {
        $this->authorizeGoal($request, $milestone->goal);
        $milestone->delete();

        return redirect()->back()->with('success', 'Paso eliminado del plan.');
    }

    private function validateGoal(Request $request): array
    {
        return $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'type' => 'required|in:'.implode(',', Goal::TYPES),
            'metric' => 'required|in:'.implode(',', Goal::METRICS),
            'direction' => 'required|in:acumular,limitar',
            'period' => 'required|in:mensual,total',
            'target_amount' => 'required|numeric|min:0',
            'currency' => 'required|in:ARS,USD',
            'category' => 'nullable|string|max:255',
            'manual_progress' => 'nullable|numeric',
            'start_date' => 'nullable|date',
            'target_date' => 'nullable|date',
            'status' => 'required|in:'.implode(',', Goal::STATUSES),
            'priority' => 'required|integer|min:1|max:3',
            'notes' => 'nullable|string',
            'account_ids' => 'nullable|array',
            'account_ids.*' => 'integer|exists:accounts,id',
        ], [
            'name.required' => 'Ponele un nombre al objetivo.',
            'target_amount.required' => 'Indica el monto meta.',
            'metric.required' => 'Elegi de donde sale el avance.',
        ]);
    }

    /** Solo cuentas de la familia pueden vincularse a un objetivo. */
    private function familyAccountIds(Request $request, array $ids): array
    {
        $family = $request->user()->families()->first();
        $familyUserIds = $family ? $family->users()->pluck('users.id')->toArray() : [$request->user()->id];

        return Account::whereIn('user_id', $familyUserIds)->whereIn('id', $ids)->pluck('id')->all();
    }

    private function authorizeGoal(Request $request, ?Goal $goal): void
    {
        $family = $request->user()->families()->first();

        abort_unless($goal && $family && $goal->family_id === $family->id, 403);
    }
}
