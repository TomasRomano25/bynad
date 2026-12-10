<script setup>
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { formatMoney } from '@/helpers';

const props = defineProps({
    limits: Object, price: Number, current: Object, contactEmail: String, seo: Object,
});

// null en un limite significa "sin tope".
const cap = (plan, key) => {
    const v = props.limits[plan][key];
    return v === null ? 'Sin límite' : v;
};

const rows = [
    ['members', 'Personas en la familia', 'Cada integrante entra con su propia cuenta y ve los mismos datos'],
    ['accounts', 'Cuentas', 'Bancos, billeteras, efectivo, en pesos o dólares'],
    ['credit_cards', 'Tarjetas de crédito', 'Con cuotas y pago de resumen'],
    ['goals', 'Objetivos', 'Con su plan de pasos y el avance calculado solo'],
    ['budgets', 'Presupuestos', 'Topes por categoría'],
    ['report_months', 'Meses de historial en reportes', 'Cuánto hacia atrás mira el diagnóstico'],
];

const hasPrice = computed(() => !!props.price);
const mailto = computed(() =>
    `mailto:${props.contactEmail}?subject=${encodeURIComponent('Quiero el plan premium de Bynad')}`);
</script>

<template>
    <Head :title="seo.title">
        <meta name="description" :content="seo.description" head-key="description" />
    </Head>

    <div class="min-h-screen bg-gray-50">
        <header class="bg-white border-b border-gray-100">
            <div class="max-w-6xl mx-auto px-4 sm:px-6 py-4 flex items-center justify-between">
                <Link href="/" class="flex items-center gap-2">
                    <img src="/logo.svg" alt="Bynad" class="w-8 h-8 rounded-lg" />
                    <span class="font-bold text-lg bg-gradient-to-r from-blue-600 to-cyan-500 bg-clip-text text-transparent">Bynad</span>
                </Link>
                <div class="flex items-center gap-3 text-sm">
                    <Link href="/blog" class="text-gray-500 hover:text-gray-800">Notas</Link>
                    <Link :href="route('login')" class="text-gray-600 hover:text-gray-900 font-medium">Entrar</Link>
                    <Link :href="route('register')" class="px-4 py-2 bg-indigo-600 text-white rounded-xl font-medium hover:bg-indigo-700">Crear cuenta</Link>
                </div>
            </div>
        </header>

        <main class="max-w-6xl mx-auto px-4 sm:px-6 py-12 sm:py-16">
            <div class="text-center max-w-2xl mx-auto">
                <h1 class="text-3xl sm:text-4xl font-extrabold text-gray-900">Empezá gratis</h1>
                <p class="text-gray-600 mt-3">
                    El plan gratis alcanza para ordenar tus cuentas y ver en qué se te va la plata.
                    El premium es para cuando lo querés compartir con tu pareja y sin topes.
                </p>
                <p v-if="current" class="mt-4 inline-flex items-center gap-2 text-sm bg-white border border-gray-200 rounded-full px-4 py-1.5">
                    Tu plan actual:
                    <strong :class="current.is_premium ? 'text-indigo-700' : 'text-gray-700'">
                        {{ current.is_premium ? 'Premium' : 'Gratis' }}
                    </strong>
                </p>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mt-12">
                <!-- Gratis -->
                <div class="bg-white rounded-2xl border border-gray-200 p-7">
                    <h2 class="text-xl font-bold text-gray-900">Gratis</h2>
                    <p class="text-sm text-gray-500 mt-1">Para ordenar tus propias cuentas</p>
                    <p class="text-4xl font-extrabold text-gray-900 mt-5">$ 0</p>
                    <p class="text-sm text-gray-400">para siempre</p>
                    <Link :href="route('register')" class="mt-6 block text-center px-5 py-3 bg-gray-900 text-white rounded-xl font-semibold hover:bg-gray-800">
                        Crear mi cuenta
                    </Link>
                    <ul class="mt-6 space-y-2.5 text-sm text-gray-600">
                        <li v-for="[key, label] in rows" :key="key" class="flex gap-2">
                            <span class="text-gray-400">·</span>
                            <span>{{ label }}: <strong class="text-gray-800">{{ cap('free', key) }}</strong></span>
                        </li>
                    </ul>
                </div>

                <!-- Premium -->
                <div class="bg-white rounded-2xl border-2 border-indigo-500 p-7 relative">
                    <span class="absolute -top-3 left-7 bg-indigo-600 text-white text-xs font-bold px-3 py-1 rounded-full">
                        Para compartir en pareja
                    </span>
                    <h2 class="text-xl font-bold text-gray-900">Premium</h2>
                    <p class="text-sm text-gray-500 mt-1">La casa entera, sin topes</p>

                    <p v-if="hasPrice" class="text-4xl font-extrabold text-gray-900 mt-5">
                        {{ formatMoney(price) }}<span class="text-base font-medium text-gray-400"> / mes</span>
                    </p>
                    <p v-else class="text-2xl font-extrabold text-gray-900 mt-5">En preparación</p>
                    <p v-if="!hasPrice" class="text-sm text-gray-400">Escribinos y te avisamos cuando abra</p>

                    <a :href="mailto" class="mt-6 block text-center px-5 py-3 bg-indigo-600 text-white rounded-xl font-semibold hover:bg-indigo-700">
                        {{ hasPrice ? 'Quiero premium' : 'Avisame cuando abra' }}
                    </a>

                    <ul class="mt-6 space-y-2.5 text-sm text-gray-600">
                        <li v-for="[key, label] in rows" :key="key" class="flex gap-2">
                            <span class="text-indigo-400">·</span>
                            <span>{{ label }}: <strong class="text-gray-800">{{ cap('premium', key) }}</strong></span>
                        </li>
                        <li class="flex gap-2">
                            <span class="text-indigo-400">·</span>
                            <span>Cargar gastos hablando por chat, desde el celular</span>
                        </li>
                    </ul>
                </div>
            </div>

            <div class="mt-10 bg-white rounded-2xl border border-gray-200 p-6 text-sm text-gray-600 max-w-3xl mx-auto">
                <p class="font-semibold text-gray-800">Si te pasás al plan gratis, no perdés nada</p>
                <p class="mt-1">
                    Los límites solo frenan cargar cosas nuevas. Todo lo que ya tenías sigue estando ahí,
                    se ve y se edita igual.
                </p>
            </div>

            <div class="mt-12 text-center">
                <Link href="/" class="text-sm text-gray-500 hover:text-gray-800">Volver al inicio</Link>
            </div>
        </main>
    </div>
</template>
