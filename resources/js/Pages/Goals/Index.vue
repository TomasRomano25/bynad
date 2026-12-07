<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import Modal from '@/Components/UI/Modal.vue';
import { Head, useForm, router } from '@inertiajs/vue3';
import { ref, computed } from 'vue';
import { formatMoney, formatDate, goalTypes, goalMetrics, goalStatuses, milestoneStatuses, variableExpenseCategories } from '@/helpers';

const props = defineProps({ goals: Array, accounts: Array, counts: Object, filters: Object, usdRate: Number });

const showModal = ref(false);
const editing = ref(null);
const expanded = ref(new Set());
const newStep = ref({});

const form = useForm({
    name: '', description: '', type: 'ahorro', metric: 'saldo_cuentas',
    direction: 'acumular', period: 'total', target_amount: 0, currency: 'ARS',
    category: '', manual_progress: null, start_date: new Date().toISOString().slice(0, 10),
    target_date: '', status: 'activo', priority: 2, notes: '', account_ids: [],
});

const openCreate = () => {
    editing.value = null;
    form.reset();
    form.start_date = new Date().toISOString().slice(0, 10);
    showModal.value = true;
};

const openEdit = (goal) => {
    editing.value = goal;
    Object.assign(form, {
        name: goal.name, description: goal.description ?? '', type: goal.type,
        metric: goal.metric, direction: goal.direction, period: goal.period,
        target_amount: goal.target_amount, currency: goal.currency,
        category: goal.category ?? '', manual_progress: goal.manual_progress,
        start_date: goal.start_date?.slice(0, 10) ?? '',
        target_date: goal.target_date?.slice(0, 10) ?? '',
        status: goal.status, priority: goal.priority, notes: goal.notes ?? '',
        account_ids: goal.accounts.map(a => a.id),
    });
    showModal.value = true;
};

const submit = () => {
    const done = { onSuccess: () => { showModal.value = false; form.reset(); } };
    if (editing.value) form.put(route('goals.update', editing.value.id), done);
    else form.post(route('goals.store'), done);
};

const destroy = (goal) => {
    if (confirm(`Eliminar el objetivo "${goal.name}" y todo su plan?`)) {
        useForm({}).delete(route('goals.destroy', goal.id));
    }
};

const toggleExpanded = (id) => {
    const next = new Set(expanded.value);
    next.has(id) ? next.delete(id) : next.add(id);
    expanded.value = next;
};

const cycleStep = (step) => {
    const order = ['pendiente', 'en_curso', 'cumplido'];
    const next = order[(order.indexOf(step.status) + 1) % order.length];
    router.put(route('goals.milestones.update', step.id), { status: next }, { preserveScroll: true });
};

const addStep = (goal) => {
    const title = (newStep.value[goal.id] ?? '').trim();
    if (!title) return;
    router.post(route('goals.milestones.store', goal.id), { title }, {
        preserveScroll: true,
        onSuccess: () => { newStep.value[goal.id] = ''; },
    });
};

const removeStep = (step) => {
    router.delete(route('goals.milestones.destroy', step.id), { preserveScroll: true });
};

const setStatus = (status) => router.get(route('goals.index'), { status }, { preserveState: true });

// Una barra no puede pasar del 100%, pero el numero real si: se muestran los dos.
const barWidth = (goal) => Math.min(100, Math.max(0, goal.progress.percent));

const barColor = (goal) => {
    const p = goal.progress.percent;
    if (goal.direction === 'limitar') return p > 100 ? 'bg-rose-500' : p > 80 ? 'bg-amber-500' : 'bg-emerald-500';
    if (goal.progress.pace.on_track === false) return 'bg-amber-500';
    return p >= 100 ? 'bg-emerald-500' : 'bg-indigo-500';
};

const needsAccounts = computed(() => form.metric === 'saldo_cuentas');
const needsCategory = computed(() => form.metric === 'gasto_categoria');
const isManual = computed(() => form.metric === 'manual');
</script>

<template>
    <Head title="Objetivos" />
    <AuthenticatedLayout>
        <div class="space-y-6 pb-28">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-bold text-gray-800">Objetivos</h1>
                    <p class="text-sm text-gray-500 mt-1">Desafios economicos con un plan que se actualiza solo con lo que vas cargando</p>
                </div>
                <button @click="openCreate" class="inline-flex items-center gap-2 px-4 py-2.5 bg-gradient-to-r from-indigo-500 to-purple-600 text-white text-sm font-medium rounded-xl shadow-lg shadow-indigo-200/50 hover:shadow-xl transition-all">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" /></svg>
                    Nuevo objetivo
                </button>
            </div>

            <!-- Filtro por estado -->
            <div class="flex flex-wrap gap-2">
                <button v-for="s in ['activo', 'cumplido', 'pausado', 'todos']" :key="s" @click="setStatus(s)"
                    :class="[filters.status === s ? 'bg-indigo-600 text-white' : 'bg-white text-gray-600 border border-gray-200 hover:bg-gray-50', 'px-4 py-2 text-sm font-medium rounded-xl transition-colors capitalize']">
                    {{ s === 'todos' ? 'Todos' : goalStatuses[s] }}
                    <span v-if="counts[s] !== undefined" class="ml-1 opacity-70">{{ counts[s] }}</span>
                </button>
            </div>

            <!-- Vacio -->
            <div v-if="!goals.length" class="bg-white rounded-2xl p-10 shadow-sm border border-gray-100 text-center">
                <p class="text-gray-800 font-semibold">Todavia no hay objetivos</p>
                <p class="text-sm text-gray-500 mt-2 max-w-xl mx-auto">
                    Un objetivo mide su avance con los datos que ya cargas: el saldo de una cuenta, lo que ahorras por mes,
                    lo que gastas en una categoria. Podes crearlo aca o dictarselo a Claude, que lo arma con su plan de pasos.
                </p>
                <button @click="openCreate" class="mt-5 px-4 py-2.5 bg-indigo-600 text-white text-sm font-medium rounded-xl">Crear el primero</button>
            </div>

            <!-- Objetivos -->
            <div v-for="goal in goals" :key="goal.id" class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
                <div class="p-5 sm:p-6">
                    <div class="flex items-start justify-between gap-4">
                        <div class="min-w-0">
                            <div class="flex items-center gap-2 flex-wrap">
                                <h2 class="text-lg font-bold text-gray-800 truncate">{{ goal.name }}</h2>
                                <span class="text-xs px-2 py-0.5 rounded-full bg-indigo-100 text-indigo-700 font-medium">{{ goalTypes[goal.type] }}</span>
                                <span v-if="goal.status !== 'activo'" class="text-xs px-2 py-0.5 rounded-full bg-gray-100 text-gray-600 font-medium">{{ goalStatuses[goal.status] }}</span>
                                <span v-if="goal.direction === 'limitar'" class="text-xs px-2 py-0.5 rounded-full bg-amber-100 text-amber-700 font-medium">No pasarse</span>
                            </div>
                            <p v-if="goal.description" class="text-sm text-gray-500 mt-1">{{ goal.description }}</p>
                            <p class="text-xs text-gray-400 mt-1">Mide: {{ goalMetrics[goal.metric] }}<span v-if="goal.category"> ({{ goal.category }})</span></p>
                        </div>
                        <div class="flex gap-1 flex-shrink-0">
                            <button @click="openEdit(goal)" class="p-2 text-gray-400 hover:text-indigo-600 transition-colors" title="Editar">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" /></svg>
                            </button>
                            <button @click="destroy(goal)" class="p-2 text-gray-400 hover:text-rose-600 transition-colors" title="Eliminar">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
                            </button>
                        </div>
                    </div>

                    <!-- Avance -->
                    <div class="mt-5">
                        <div class="flex items-end justify-between gap-3 flex-wrap">
                            <p class="text-2xl font-bold text-gray-800">
                                {{ formatMoney(goal.progress.current, goal.progress.currency) }}
                                <span class="text-sm font-medium text-gray-400">de {{ formatMoney(goal.progress.target, goal.progress.currency) }}</span>
                            </p>
                            <p class="text-sm font-semibold" :class="goal.progress.pace.on_track === false ? 'text-amber-600' : 'text-gray-600'">
                                {{ goal.progress.percent }}%
                            </p>
                        </div>
                        <div class="mt-2 h-2.5 bg-gray-100 rounded-full overflow-hidden">
                            <div :class="barColor(goal)" class="h-full rounded-full transition-all duration-500" :style="{ width: barWidth(goal) + '%' }"></div>
                        </div>
                        <p class="text-sm mt-2" :class="goal.progress.pace.on_track === false ? 'text-amber-700' : 'text-gray-500'">
                            {{ goal.progress.pace.verdict }}
                        </p>
                    </div>

                    <!-- Datos duros -->
                    <div class="mt-4 grid grid-cols-2 sm:grid-cols-4 gap-3">
                        <div class="bg-gray-50 rounded-xl px-3 py-2">
                            <p class="text-xs text-gray-500">Periodo</p>
                            <p class="text-sm font-semibold text-gray-700">{{ goal.progress.window.label }}</p>
                        </div>
                        <div v-if="goal.target_date" class="bg-gray-50 rounded-xl px-3 py-2">
                            <p class="text-xs text-gray-500">Fecha limite</p>
                            <p class="text-sm font-semibold text-gray-700">{{ formatDate(goal.target_date) }}</p>
                        </div>
                        <div v-if="goal.progress.pace.needed_per_month" class="bg-gray-50 rounded-xl px-3 py-2">
                            <p class="text-xs text-gray-500">Hace falta por mes</p>
                            <p class="text-sm font-semibold text-gray-700">{{ formatMoney(goal.progress.pace.needed_per_month, goal.progress.currency) }}</p>
                        </div>
                        <div v-if="goal.progress.remaining > 0" class="bg-gray-50 rounded-xl px-3 py-2">
                            <p class="text-xs text-gray-500">{{ goal.direction === 'limitar' ? 'Margen' : 'Falta' }}</p>
                            <p class="text-sm font-semibold text-gray-700">{{ formatMoney(goal.progress.remaining, goal.progress.currency) }}</p>
                        </div>
                    </div>

                    <div v-if="goal.accounts.length" class="mt-3 flex flex-wrap gap-2">
                        <span v-for="a in goal.accounts" :key="a.id" class="text-xs px-2 py-1 rounded-lg bg-blue-50 text-blue-700">
                            {{ a.name }}: {{ formatMoney(a.balance, a.currency) }}
                        </span>
                    </div>

                    <!-- Plan de ejecucion -->
                    <button @click="toggleExpanded(goal.id)" class="mt-4 inline-flex items-center gap-1.5 text-sm font-medium text-indigo-600 hover:text-indigo-700">
                        <svg class="w-4 h-4 transition-transform" :class="expanded.has(goal.id) ? 'rotate-90' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" /></svg>
                        Plan de ejecucion
                        <span class="text-gray-400 font-normal">
                            ({{ goal.milestones.filter(m => m.status === 'cumplido').length }}/{{ goal.milestones.length }})
                        </span>
                    </button>

                    <div v-if="expanded.has(goal.id)" class="mt-3 space-y-2">
                        <p v-if="!goal.milestones.length" class="text-sm text-gray-400">
                            Sin pasos todavia. Agregalos aca abajo, o pedile a Claude que arme el plan completo.
                        </p>
                        <div v-for="step in goal.milestones" :key="step.id" class="flex items-start gap-3 bg-gray-50 rounded-xl px-3 py-2.5">
                            <button @click="cycleStep(step)" class="mt-0.5 flex-shrink-0" :title="milestoneStatuses[step.status]">
                                <span v-if="step.status === 'cumplido'" class="w-5 h-5 rounded-md bg-emerald-500 flex items-center justify-center">
                                    <svg class="w-3.5 h-3.5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7" /></svg>
                                </span>
                                <span v-else-if="step.status === 'en_curso'" class="w-5 h-5 rounded-md border-2 border-amber-400 bg-amber-100"></span>
                                <span v-else class="w-5 h-5 rounded-md border-2 border-gray-300"></span>
                            </button>
                            <div class="min-w-0 flex-1">
                                <p class="text-sm font-medium" :class="step.status === 'cumplido' ? 'text-gray-400 line-through' : 'text-gray-700'">{{ step.title }}</p>
                                <p v-if="step.detail" class="text-xs text-gray-500 mt-0.5">{{ step.detail }}</p>
                                <div class="flex gap-3 mt-1">
                                    <span v-if="step.target_amount" class="text-xs text-gray-500">{{ formatMoney(step.target_amount, goal.currency) }}</span>
                                    <span v-if="step.due_date" class="text-xs text-gray-500">{{ formatDate(step.due_date) }}</span>
                                </div>
                            </div>
                            <button @click="removeStep(step)" class="text-gray-300 hover:text-rose-500 transition-colors flex-shrink-0" title="Quitar paso">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
                            </button>
                        </div>
                        <form @submit.prevent="addStep(goal)" class="flex gap-2 pt-1">
                            <input v-model="newStep[goal.id]" type="text" placeholder="Agregar un paso al plan"
                                class="flex-1 text-sm rounded-xl border-gray-200 focus:border-indigo-400 focus:ring-indigo-400" />
                            <button type="submit" class="px-3 py-2 text-sm font-medium text-indigo-600 hover:bg-indigo-50 rounded-xl">Agregar</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <!-- Modal -->
        <Modal :show="showModal" @close="showModal = false">
            <form @submit.prevent="submit" class="p-6 space-y-4 max-h-[85vh] overflow-y-auto">
                <h2 class="text-lg font-bold text-gray-800">{{ editing ? 'Editar objetivo' : 'Nuevo objetivo' }}</h2>

                <div>
                    <label class="block text-sm font-medium text-gray-700">Nombre</label>
                    <input v-model="form.name" type="text" class="mt-1 w-full rounded-xl border-gray-200" placeholder="Mudanza" />
                    <p v-if="form.errors.name" class="text-xs text-rose-600 mt-1">{{ form.errors.name }}</p>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700">Descripcion</label>
                    <textarea v-model="form.description" rows="2" class="mt-1 w-full rounded-xl border-gray-200" placeholder="Que es y por que importa"></textarea>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-sm font-medium text-gray-700">Tipo</label>
                        <select v-model="form.type" class="mt-1 w-full rounded-xl border-gray-200">
                            <option v-for="(label, key) in goalTypes" :key="key" :value="key">{{ label }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700">Prioridad</label>
                        <select v-model="form.priority" class="mt-1 w-full rounded-xl border-gray-200">
                            <option :value="1">Alta</option>
                            <option :value="2">Media</option>
                            <option :value="3">Baja</option>
                        </select>
                    </div>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700">Como se mide el avance</label>
                    <select v-model="form.metric" class="mt-1 w-full rounded-xl border-gray-200">
                        <option v-for="(label, key) in goalMetrics" :key="key" :value="key">{{ label }}</option>
                    </select>
                    <p class="text-xs text-gray-400 mt-1">El avance se calcula solo con los datos cargados en la app.</p>
                </div>

                <div v-if="needsAccounts">
                    <label class="block text-sm font-medium text-gray-700">Cuentas que cuentan para el objetivo</label>
                    <div class="mt-2 grid grid-cols-1 sm:grid-cols-2 gap-2 max-h-40 overflow-y-auto">
                        <label v-for="a in accounts" :key="a.id" class="flex items-center gap-2 text-sm bg-gray-50 rounded-xl px-3 py-2 cursor-pointer">
                            <input type="checkbox" :value="a.id" v-model="form.account_ids" class="rounded border-gray-300 text-indigo-600" />
                            <span class="truncate">{{ a.name }}</span>
                            <span class="text-xs text-gray-400 ml-auto">{{ formatMoney(a.balance, a.currency) }}</span>
                        </label>
                    </div>
                </div>

                <div v-if="needsCategory">
                    <label class="block text-sm font-medium text-gray-700">Categoria a seguir</label>
                    <select v-model="form.category" class="mt-1 w-full rounded-xl border-gray-200">
                        <option value="">Elegi una categoria</option>
                        <option v-for="c in variableExpenseCategories" :key="c" :value="c">{{ c }}</option>
                    </select>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-sm font-medium text-gray-700">Direccion</label>
                        <select v-model="form.direction" class="mt-1 w-full rounded-xl border-gray-200">
                            <option value="acumular">Llegar a un monto</option>
                            <option value="limitar">No pasarse de un monto</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700">Periodo</label>
                        <select v-model="form.period" class="mt-1 w-full rounded-xl border-gray-200">
                            <option value="total">Acumulado desde el inicio</option>
                            <option value="mensual">Mes en curso</option>
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-3 gap-3">
                    <div class="col-span-2">
                        <label class="block text-sm font-medium text-gray-700">{{ form.direction === 'limitar' ? 'Tope' : 'Meta' }}</label>
                        <input v-model="form.target_amount" type="number" step="0.01" class="mt-1 w-full rounded-xl border-gray-200" />
                        <p v-if="form.errors.target_amount" class="text-xs text-rose-600 mt-1">{{ form.errors.target_amount }}</p>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700">Moneda</label>
                        <select v-model="form.currency" class="mt-1 w-full rounded-xl border-gray-200">
                            <option value="ARS">ARS</option>
                            <option value="USD">USD</option>
                        </select>
                    </div>
                </div>

                <div v-if="isManual">
                    <label class="block text-sm font-medium text-gray-700">Avance cargado a mano</label>
                    <input v-model="form.manual_progress" type="number" step="0.01" class="mt-1 w-full rounded-xl border-gray-200" />
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-sm font-medium text-gray-700">Desde</label>
                        <input v-model="form.start_date" type="date" class="mt-1 w-full rounded-xl border-gray-200" />
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700">Fecha limite</label>
                        <input v-model="form.target_date" type="date" class="mt-1 w-full rounded-xl border-gray-200" />
                        <p class="text-xs text-gray-400 mt-1">Sin fecha no se puede calcular el ritmo.</p>
                    </div>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700">Estado</label>
                    <select v-model="form.status" class="mt-1 w-full rounded-xl border-gray-200">
                        <option v-for="(label, key) in goalStatuses" :key="key" :value="key">{{ label }}</option>
                    </select>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700">Notas</label>
                    <textarea v-model="form.notes" rows="2" class="mt-1 w-full rounded-xl border-gray-200"></textarea>
                </div>

                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="showModal = false" class="px-4 py-2.5 text-sm font-medium text-gray-600 hover:bg-gray-100 rounded-xl">Cancelar</button>
                    <button type="submit" :disabled="form.processing" class="px-4 py-2.5 bg-indigo-600 text-white text-sm font-medium rounded-xl disabled:opacity-50">
                        {{ editing ? 'Guardar' : 'Crear objetivo' }}
                    </button>
                </div>
            </form>
        </Modal>
    </AuthenticatedLayout>
</template>
