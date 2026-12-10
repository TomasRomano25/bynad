<script setup>
import { ref, onMounted, onBeforeUnmount } from 'vue';
import { createStage } from '@/composables/useThreeStage';

/**
 * Las funciones, con un objeto 3D por cada una.
 *
 * Un solo canvas para las seis: seis contextos WebGL en una pagina serian una
 * exageracion. Al elegir una funcion se intercambia el objeto visible.
 */
const features = [
    { key: 'dashboard', title: 'Todo en una pantalla', desc: 'Entras y ves cuanto entro, cuanto salio y que quedo. Sin abrir una planilla ni sumar a mano.', accent: 'text-cyan-400' },
    { key: 'cuentas', title: 'Cuentas y tarjetas', desc: 'Bancos, billeteras y efectivo, en pesos o dolares. Las tarjetas con sus cuotas y el pago del resumen.', accent: 'text-violet-400' },
    { key: 'gastos', title: 'Gastos que se explican', desc: 'Fijos, variables y del super. Con presupuestos por categoria y la marca de lo que era evitable.', accent: 'text-rose-400' },
    { key: 'ingresos', title: 'Ingresos de los dos', desc: 'Cada ingreso con su fuente y su trabajo. Sumados por persona y por mes, sin discusiones.', accent: 'text-emerald-400' },
    { key: 'patrimonio', title: 'Objetivos con fecha', desc: 'Juntar para la mudanza o bajar un gasto. El avance se calcula solo con lo que vas cargando.', accent: 'text-amber-400' },
    { key: 'reportes', title: 'Te dice donde fallas', desc: 'Tasa de ahorro, meses en rojo, suscripciones olvidadas y cuantos meses cubre tu colchon.', accent: 'text-sky-400' },
];

const host = ref(null);
const active = ref(0);
const ready = ref(false);

let stage = null;
let setActive = () => {};
let touchedAt = 0;

const select = (i) => {
    active.value = i;
    touchedAt = performance.now();
    setActive(i);
};

onMounted(async () => {
    const el = host.value;

    if (!el) {
        return;
    }

    try {
        stage = await createStage(el, { cameraZ: 8.4, cameraY: 0.2, fov: 40 });
    } catch {
        return;
    }

    const { THREE, world, track, roundedSlab, start, quiet } = stage;

    const mat = (color, metalness = 0.7, roughness = 0.28) =>
        track(new THREE.MeshStandardMaterial({ color, metalness, roughness }));

    const blue = mat(0x2563eb);
    const cyan = mat(0x22d3ee);
    const violet = mat(0x8b5cf6);
    const rose = mat(0xf43f5e);
    const emerald = mat(0x10b981);
    const gold = track(new THREE.MeshStandardMaterial({
        color: 0xf5c451, metalness: 1, roughness: 0.22, envMapIntensity: 1.5,
    }));
    const slate = mat(0x1e293b, 0.4, 0.5);

    const coinGeo = track(new THREE.CylinderGeometry(0.62, 0.62, 0.18, 40));
    const boxGeo = track(new THREE.BoxGeometry(1, 1, 1));
    const sphereGeo = track(new THREE.SphereGeometry(0.3, 20, 16));

    const groups = {};
    const spin = [];

    const makeGroup = (key, build) => {
        const g = new THREE.Group();
        build(g);
        g.visible = false;
        world.add(g);
        groups[key] = g;

        return g;
    };

    // 1. Un panel con barras: el dashboard
    makeGroup('dashboard', (g) => {
        const panel = new THREE.Mesh(roundedSlab(3.6, 2.4, 0.12, 0.2), slate);
        g.add(panel);

        [0.8, 1.3, 1.0, 1.6].forEach((h, i) => {
            const bar = new THREE.Mesh(boxGeo, i % 2 ? cyan : blue);
            bar.scale.set(0.34, h, 0.12);
            bar.position.set(-1.1 + i * 0.72, -0.75 + h / 2, 0.1);
            g.add(bar);
        });

        const head = new THREE.Mesh(roundedSlab(1.6, 0.26, 0.05, 0.1), cyan);
        head.position.set(-0.85, 0.85, 0.1);
        g.add(head);
    });

    // 2. Tres tarjetas en abanico
    makeGroup('cuentas', (g) => {
        [[-0.55, -0.45, -0.22, violet], [0, 0, 0, blue], [0.55, 0.45, 0.22, cyan]].forEach(([x, y, rz, m], i) => {
            const c = new THREE.Mesh(roundedSlab(2.7, 1.7, 0.08, 0.18), m);
            c.position.set(x, y, i * 0.22);
            c.rotation.set(-0.2, 0.3, rz * 0.35);
            g.add(c);
        });
    });

    // 3. Barras que bajan, con una moneda que se va
    makeGroup('gastos', (g) => {
        [1.7, 1.35, 1.0, 0.65].forEach((h, i) => {
            const bar = new THREE.Mesh(boxGeo, i === 3 ? rose : blue);
            bar.scale.set(0.46, h, 0.46);
            bar.position.set(-1.35 + i * 0.9, -1 + h / 2, 0);
            g.add(bar);
        });

        const coin = new THREE.Mesh(coinGeo, gold);
        coin.position.set(1.9, 0.9, 0.5);
        coin.rotation.set(Math.PI / 2 - 0.5, 0.2, 0.4);
        g.add(coin);
        spin.push({ group: 'gastos', mesh: coin, speed: 0.01 });
    });

    // 4. Una pila de monedas
    makeGroup('ingresos', (g) => {
        for (let i = 0; i < 6; i++) {
            const coin = new THREE.Mesh(coinGeo, gold);
            coin.position.set(Math.sin(i * 1.3) * 0.07, -1.0 + i * 0.2, 0);
            coin.rotation.y = i * 0.5;
            g.add(coin);
        }

        const up = new THREE.Mesh(boxGeo, emerald);
        up.scale.set(0.18, 1.5, 0.18);
        up.position.set(1.5, 0.1, 0);
        g.add(up);

        const tip = new THREE.Mesh(new THREE.ConeGeometry(0.3, 0.5, 4), emerald);
        tip.position.set(1.5, 1.05, 0);
        tip.rotation.y = Math.PI / 4;
        g.add(tip);
        track(tip.geometry);
    });

    // 5. Una casa: el objetivo con fecha
    makeGroup('patrimonio', (g) => {
        const body = new THREE.Mesh(boxGeo, slate);
        body.scale.set(2.2, 1.5, 1.8);
        body.position.y = -0.3;
        g.add(body);

        const roof = new THREE.Mesh(new THREE.ConeGeometry(1.75, 1.1, 4), rose);
        roof.position.y = 1.0;
        roof.rotation.y = Math.PI / 4;
        g.add(roof);
        track(roof.geometry);

        const door = new THREE.Mesh(roundedSlab(0.5, 0.8, 0.06, 0.08), gold);
        door.position.set(0, -0.6, 0.93);
        g.add(door);

        const coin = new THREE.Mesh(coinGeo, gold);
        coin.position.set(1.9, 1.3, 0.6);
        coin.rotation.set(Math.PI / 2 - 0.5, 0, 0.3);
        g.add(coin);
        spin.push({ group: 'patrimonio', mesh: coin, speed: 0.012 });
    });

    // 6. Un anillo de diagnostico con su aguja
    makeGroup('reportes', (g) => {
        // Los dos arcos tienen que cerrar el circulo exacto: el segundo
        // arranca justo donde termina el primero.
        const start = -Math.PI * 0.75;
        const filled = Math.PI * 1.35;

        const ring = new THREE.Mesh(new THREE.TorusGeometry(1.5, 0.2, 18, 90, filled), cyan);
        ring.rotation.z = start;
        g.add(ring);
        track(ring.geometry);

        const rest = new THREE.Mesh(
            new THREE.TorusGeometry(1.5, 0.2, 18, 50, Math.PI * 2 - filled),
            slate
        );
        rest.rotation.z = start + filled;
        g.add(rest);
        track(rest.geometry);

        // La aguja gira desde el centro, asi que el eje va en un grupo aparte
        // y la aguja cuelga hacia afuera.
        const pivot = new THREE.Group();
        const needle = new THREE.Mesh(boxGeo, gold);
        needle.scale.set(0.09, 1.2, 0.09);
        needle.position.y = 0.6;
        pivot.add(needle);
        pivot.rotation.z = -0.5;
        g.add(pivot);
        spin.push({ group: 'reportes', mesh: pivot, wobble: true });

        const hub = new THREE.Mesh(sphereGeo, gold);
        g.add(hub);
    });

    const keys = features.map((f) => f.key);
    let current = 0;
    let swapAt = performance.now();

    setActive = (i) => {
        if (i === current) {
            return;
        }

        current = i;
        swapAt = performance.now();
    };

    keys.forEach((k, i) => { groups[k].visible = i === 0; });

    start((t, dt, isStill) => {
        // Cambia sola cada tanto, salvo que la persona haya elegido recien.
        if (!isStill && performance.now() - touchedAt > 9000 && performance.now() - swapAt > 4500) {
            const next = (current + 1) % keys.length;
            active.value = next;
            setActive(next);
        }

        const since = (performance.now() - swapAt) / 1000;
        const appearing = Math.min(1, since / 0.45);
        const eased = 1 - Math.pow(1 - appearing, 3);

        keys.forEach((k, i) => {
            const g = groups[k];
            const isCurrent = i === current;
            g.visible = isCurrent;

            if (isCurrent) {
                const s = 0.72 + 0.28 * eased;
                g.scale.setScalar(s);
                g.position.y = (1 - eased) * -0.5;
                g.rotation.y = isStill ? 0.35 : Math.sin(t * 0.3) * 0.35 + (1 - eased) * 0.5;
                g.rotation.x = isStill ? -0.1 : Math.sin(t * 0.22) * 0.08 - 0.08;
            }
        });

        if (isStill) {
            return;
        }

        spin.forEach((s) => {
            if (!groups[s.group].visible) {
                return;
            }

            if (s.wobble) {
                s.mesh.rotation.z = -0.5 + Math.sin(t * 0.8) * 0.45;
            } else {
                s.mesh.rotation.z += s.speed;
            }
        });
    });

    ready.value = true;
});

onBeforeUnmount(() => stage?.dispose());
</script>

<template>
    <section id="features" class="py-24">
        <div class="max-w-7xl mx-auto px-6">
            <div class="text-center mb-14">
                <span class="inline-block px-4 py-1.5 bg-blue-500/10 border border-blue-500/20 rounded-full text-blue-400 text-sm font-medium">Funcionalidades</span>
                <h2 class="text-3xl sm:text-4xl font-bold mt-5">Todo lo que tu familia necesita</h2>
                <p class="text-gray-400 mt-3 max-w-2xl mx-auto">Eleg&iacute; una y mir&aacute; de qu&eacute; se trata.</p>
            </div>

            <div class="grid lg:grid-cols-2 gap-10 lg:gap-16 items-center">
                <!-- La escena -->
                <div class="relative order-first lg:order-last">
                    <div class="absolute -inset-6 bg-gradient-to-br from-blue-600/15 via-violet-600/10 to-cyan-500/15 rounded-[2.5rem] blur-3xl"></div>
                    <div
                        ref="host"
                        class="relative h-[280px] sm:h-[360px] lg:h-[440px] transition-opacity duration-700"
                        :class="ready ? 'opacity-100' : 'opacity-0'"
                        aria-hidden="true"
                    ></div>
                </div>

                <!-- La lista -->
                <ul class="space-y-2">
                    <li v-for="(f, i) in features" :key="f.key">
                        <button
                            type="button"
                            @click="select(i)"
                            @focus="select(i)"
                            :aria-current="active === i"
                            :class="[
                                'w-full text-left rounded-2xl px-5 py-4 border transition-all duration-300',
                                active === i
                                    ? 'bg-white/[0.07] border-white/15 shadow-lg shadow-blue-900/20'
                                    : 'bg-transparent border-white/5 hover:border-white/10 hover:bg-white/[0.03]',
                            ]"
                        >
                            <span class="flex items-center gap-3">
                                <span :class="['w-1.5 h-1.5 rounded-full transition-all', active === i ? 'bg-cyan-400 scale-150' : 'bg-white/20']"></span>
                                <span :class="['font-semibold transition-colors', active === i ? f.accent : 'text-gray-300']">{{ f.title }}</span>
                            </span>
                            <span
                                class="block overflow-hidden transition-all duration-300 text-sm text-gray-400"
                                :class="active === i ? 'max-h-24 mt-2 opacity-100' : 'max-h-0 opacity-0'"
                            >{{ f.desc }}</span>
                        </button>
                    </li>
                </ul>
            </div>
        </div>
    </section>
</template>
