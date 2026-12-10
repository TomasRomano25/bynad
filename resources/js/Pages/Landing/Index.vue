<script setup>
import Hero3D from '@/Components/Landing/Hero3D.vue';
import Features3D from '@/Components/Landing/Features3D.vue';
// Lo que Google usa para entender que es Bynad y mostrarlo mejor en los
// resultados. Se escribe una sola vez y vive con la pagina.
const structuredData = JSON.stringify({
    '@context': 'https://schema.org',
    '@type': 'SoftwareApplication',
    name: 'Bynad',
    applicationCategory: 'FinanceApplication',
    operatingSystem: 'Web',
    url: 'https://bynadfinance.com',
    inLanguage: 'es-AR',
    description: 'App de finanzas familiares para llevar gastos, ingresos, tarjetas y ahorros en pesos y dólares, con objetivos y reportes.',
    offers: [
        { '@type': 'Offer', name: 'Gratis', price: '0', priceCurrency: 'ARS' },
    ],
});
import LandingLayout from '@/Layouts/LandingLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { ref } from 'vue';

defineProps({ posts: Array });



const steps = [
    { n: '01', title: 'Crea tu familia', desc: 'Registrate y se crea automaticamente tu grupo familiar. Comparte el codigo con tu pareja o familia.' },
    { n: '02', title: 'Carguen sus datos', desc: 'Cada miembro carga sus cuentas, tarjetas e ingresos. Todo queda visible para el grupo.' },
    { n: '03', title: 'Tomen decisiones juntos', desc: 'El dashboard muestra la situacion real de la familia para que puedan planificar con informacion.' },
];
</script>

<template>
    <Head title="Bynad - Finanzas familiares en pesos y dólares">
        <meta name="description" content="Llevá las cuentas de tu casa en un solo lugar: gastos, ingresos, tarjetas y ahorros en pesos y dólares. Compartilo con tu pareja, ponete objetivos y mirá en qué se te va la plata. Gratis para empezar." head-key="description" />
        <meta property="og:title" content="Bynad - Finanzas familiares en pesos y dólares" head-key="ogtitle" />
        <meta property="og:description" content="Gastos, ingresos, tarjetas y ahorros de toda la familia en un solo lugar. Gratis para empezar." head-key="ogdesc" />
        <component :is="'script'" type="application/ld+json">{{ structuredData }}</component>
    </Head>
    <LandingLayout>

        <!-- ═══ HERO ═══ -->
        <section class="relative min-h-screen flex items-center overflow-hidden">
            <!-- Background effects -->
            <div class="absolute inset-0">
                <div class="absolute top-1/4 left-1/4 w-96 h-96 bg-blue-600/20 rounded-full blur-3xl animate-pulse"></div>
                <div class="absolute bottom-1/4 right-1/4 w-80 h-80 bg-cyan-500/15 rounded-full blur-3xl animate-pulse" style="animation-delay: 1s"></div>
                <div class="absolute top-1/2 left-1/2 w-64 h-64 bg-violet-600/10 rounded-full blur-3xl animate-pulse" style="animation-delay: 2s"></div>
            </div>

            <!-- Grid pattern -->
            <div class="absolute inset-0 opacity-5" style="background-image: linear-gradient(rgba(255,255,255,.1) 1px, transparent 1px), linear-gradient(90deg, rgba(255,255,255,.1) 1px, transparent 1px); background-size: 60px 60px;"></div>

            <div class="relative max-w-7xl mx-auto px-6 pt-32 pb-20 grid lg:grid-cols-2 gap-12 items-center">
                <!-- Text -->
                <div class="space-y-8">
                    <div class="inline-flex items-center gap-2 px-4 py-2 bg-blue-500/10 border border-blue-500/20 rounded-full text-blue-400 text-sm font-medium">
                        <span class="w-2 h-2 bg-blue-400 rounded-full animate-pulse"></span>
                        Finanzas familiares inteligentes
                    </div>

                    <h1 class="text-5xl lg:text-6xl font-extrabold leading-tight">
                        Tu familia,
                        <span class="block bg-gradient-to-r from-blue-400 via-cyan-400 to-blue-300 bg-clip-text text-transparent">
                            una sola vision
                        </span>
                        financiera
                    </h1>

                    <p class="text-lg text-gray-400 leading-relaxed max-w-lg">
                        Bynad Finance reune las finanzas de toda tu familia en un solo lugar. Gastos, ingresos, cuentas y patrimonio — organizados, claros y compartidos.
                    </p>

                    <div class="flex flex-wrap gap-4">
                        <Link :href="route('register')" class="inline-flex items-center gap-2 px-8 py-4 bg-gradient-to-r from-blue-500 to-cyan-500 rounded-2xl font-semibold text-white shadow-2xl shadow-blue-500/30 hover:shadow-blue-500/50 hover:scale-105 transition-all duration-200">
                            Empezar gratis
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6"/></svg>
                        </Link>
                        <a href="/#features" class="inline-flex items-center gap-2 px-8 py-4 border border-white/10 rounded-2xl font-medium text-gray-300 hover:border-white/30 hover:text-white transition-all duration-200">
                            Ver funciones
                        </a>
                    </div>

                    <div class="flex flex-wrap items-center gap-x-6 gap-y-2 pt-2 text-sm text-gray-400">
                        <span class="inline-flex items-center gap-2">
                            <svg class="w-4 h-4 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                            Gratis para empezar, sin tarjeta
                        </span>
                        <span class="inline-flex items-center gap-2">
                            <svg class="w-4 h-4 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                            Pesos y dolares
                        </span>
                        <Link :href="route('plans')" class="text-blue-400 hover:text-blue-300 underline decoration-blue-400/40">Ver planes</Link>
                    </div>
                </div>

                <!-- Escena 3D: la tarjeta, las monedas y el grafico que crece -->
                <Hero3D />
            </div>
        </section>

        <!-- ═══ QUE LA HACE DISTINTA ═══ -->
        <section id="stats-section" class="py-20 border-y border-white/5 bg-[#080f1e]">
            <div class="max-w-7xl mx-auto px-6">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-10 text-center">
                    <div class="space-y-2">
                        <p class="text-3xl sm:text-4xl font-extrabold bg-gradient-to-r from-blue-400 to-cyan-400 bg-clip-text text-transparent">Pesos y dolares</p>
                        <p class="text-gray-400">Cada monto en la moneda en que lo pagaste, y el equivalente con tu cotizacion</p>
                    </div>
                    <div class="space-y-2">
                        <p class="text-3xl sm:text-4xl font-extrabold bg-gradient-to-r from-violet-400 to-purple-400 bg-clip-text text-transparent">De a dos</p>
                        <p class="text-gray-400">Tu pareja entra con su propia cuenta y ven los mismos numeros</p>
                    </div>
                    <div class="space-y-2">
                        <p class="text-3xl sm:text-4xl font-extrabold bg-gradient-to-r from-emerald-400 to-teal-400 bg-clip-text text-transparent">Cargalo hablando</p>
                        <p class="text-gray-400">Dictale los gastos por chat desde el celular y que se anoten solos</p>
                    </div>
                </div>
            </div>
        </section>

        <!-- ═══ FUNCIONALIDADES (escena 3D) ═══ -->
        <Features3D />

        <!-- ═══ HOW IT WORKS ═══ -->
        <section class="py-24 bg-[#080f1e]">
            <div class="max-w-7xl mx-auto px-6">
                <div class="text-center mb-16 space-y-4">
                    <span class="inline-block px-4 py-1.5 bg-cyan-500/10 border border-cyan-500/20 rounded-full text-cyan-400 text-sm font-medium">Como funciona</span>
                    <h2 class="text-4xl font-bold">Tres pasos para empezar</h2>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-8 relative">
                    <div class="hidden md:block absolute top-8 left-1/4 right-1/4 h-px bg-gradient-to-r from-transparent via-blue-500/30 to-transparent"></div>
                    <div v-for="s in steps" :key="s.n" class="text-center space-y-4">
                        <div class="w-16 h-16 mx-auto rounded-2xl bg-gradient-to-br from-blue-500/20 to-cyan-500/20 border border-blue-500/30 flex items-center justify-center">
                            <span class="text-2xl font-extrabold bg-gradient-to-r from-blue-400 to-cyan-400 bg-clip-text text-transparent">{{ s.n }}</span>
                        </div>
                        <h3 class="text-xl font-semibold">{{ s.title }}</h3>
                        <p class="text-gray-400 text-sm leading-relaxed">{{ s.desc }}</p>
                    </div>
                </div>
            </div>
        </section>

        <!-- ═══ TRUST ═══ -->
        <section class="py-24">
            <div class="max-w-7xl mx-auto px-6">
                <div class="grid lg:grid-cols-2 gap-16 items-center">
                    <div class="space-y-6">
                        <span class="inline-block px-4 py-1.5 bg-emerald-500/10 border border-emerald-500/20 rounded-full text-emerald-400 text-sm font-medium">Privacidad y seguridad</span>
                        <h2 class="text-4xl font-bold">Tu informacion es tuya y solo tuya</h2>
                        <p class="text-gray-400 leading-relaxed">Bynad Finance corre en tu propio servidor. No compartimos, no vendemos, no accedemos a tu informacion financiera. Tus datos quedan donde vos decidis.</p>
                        <ul class="space-y-4">
                            <li v-for="item in ['Datos almacenados en tu servidor','Sin terceros con acceso','Backups bajo tu control','Codigo privado y seguro']" :key="item"
                                class="flex items-center gap-3 text-gray-300">
                                <div class="w-6 h-6 rounded-full bg-emerald-500/20 flex items-center justify-center flex-shrink-0">
                                    <svg class="w-3.5 h-3.5 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                </div>
                                {{ item }}
                            </li>
                        </ul>
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        <div v-for="(c, i) in [['🔒','Datos cifrados','Toda la comunicacion es encriptada'],['🏠','Self-hosted','Corre en tu propio servidor'],['👨‍👩‍👧','Multi-usuario','Un perfil por miembro familiar'],['📊','Reportes claros','Dashboards con datos en tiempo real']]" :key="i"
                            class="bg-[#0d1929] border border-white/5 rounded-2xl p-5 hover:border-white/10 transition-colors">
                            <p class="text-2xl mb-3">{{ c[0] }}</p>
                            <p class="font-semibold text-sm mb-1">{{ c[1] }}</p>
                            <p class="text-gray-500 text-xs">{{ c[2] }}</p>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- ═══ BLOG PREVIEW ═══ -->
        <section v-if="posts?.length" class="py-24 bg-[#080f1e]">
            <div class="max-w-7xl mx-auto px-6">
                <div class="flex items-center justify-between mb-12">
                    <div class="space-y-2">
                        <span class="inline-block px-4 py-1.5 bg-violet-500/10 border border-violet-500/20 rounded-full text-violet-400 text-sm font-medium">Blog</span>
                        <h2 class="text-3xl font-bold">Ultimas notas</h2>
                    </div>
                    <Link href="/blog" class="text-sm text-blue-400 hover:text-blue-300 flex items-center gap-1 transition-colors">
                        Ver todo
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                    </Link>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                    <Link v-for="post in posts" :key="post.id" :href="`/blog/${post.slug}`"
                        class="group bg-[#0d1929] border border-white/5 rounded-2xl overflow-hidden hover:border-white/15 transition-all duration-300 hover:-translate-y-1">
                        <div class="h-48 bg-gradient-to-br from-blue-500/20 to-cyan-500/10 flex items-center justify-center">
                            <img v-if="post.cover_image" :src="post.cover_image" :alt="post.title" class="w-full h-full object-cover" />
                            <svg v-else class="w-12 h-12 text-blue-500/30" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                        </div>
                        <div class="p-5">
                            <span class="text-xs text-blue-400 font-medium">{{ post.category }}</span>
                            <h3 class="font-semibold mt-1 mb-2 group-hover:text-blue-400 transition-colors">{{ post.title }}</h3>
                            <p v-if="post.excerpt" class="text-gray-500 text-sm line-clamp-2">{{ post.excerpt }}</p>
                        </div>
                    </Link>
                </div>
            </div>
        </section>

        <!-- ═══ CTA ═══ -->
        <section class="py-24">
            <div class="max-w-4xl mx-auto px-6 text-center">
                <div class="relative bg-gradient-to-br from-blue-600/20 to-cyan-600/10 border border-blue-500/20 rounded-3xl p-16 overflow-hidden">
                    <div class="absolute top-0 left-1/2 -translate-x-1/2 w-96 h-px bg-gradient-to-r from-transparent via-blue-500 to-transparent"></div>
                    <div class="absolute -top-32 -right-32 w-64 h-64 bg-blue-500/10 rounded-full blur-3xl"></div>
                    <div class="absolute -bottom-32 -left-32 w-64 h-64 bg-cyan-500/10 rounded-full blur-3xl"></div>
                    <div class="relative space-y-6">
                        <h2 class="text-4xl font-extrabold">Empeza hoy, gratis</h2>
                        <p class="text-gray-400 max-w-lg mx-auto">Registrate en minutos y tene toda la informacion financiera de tu familia organizada y al alcance de todos.</p>
                        <Link :href="route('register')" class="inline-flex items-center gap-2 px-10 py-4 bg-gradient-to-r from-blue-500 to-cyan-500 rounded-2xl font-semibold text-white shadow-2xl shadow-blue-500/30 hover:shadow-blue-500/50 hover:scale-105 transition-all duration-200">
                            Crear cuenta gratuita
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6"/></svg>
                        </Link>
                    </div>
                </div>
            </div>
        </section>

    </LandingLayout>
</template>
