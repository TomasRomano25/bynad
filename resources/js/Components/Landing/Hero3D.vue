<script setup>
import { ref, onMounted, onBeforeUnmount } from 'vue';
import { createStage } from '@/composables/useThreeStage';

/**
 * Hero: la tarjeta, monedas y un grafico de barras que crece al entrar.
 * Geometria generada en codigo, sin modelos que descargar.
 */
const host = ref(null);
const ready = ref(false);

let stage = null;

onMounted(async () => {
    const el = host.value;

    if (!el) {
        return;
    }

    try {
        stage = await createStage(el, { cameraZ: 9.2 });
    } catch {
        return; // Sin WebGL el hero se queda con su fondo y no se rompe nada.
    }

    const { THREE, world, track, roundedSlab, small, start } = stage;

    // ── La tarjeta
    const card = new THREE.Mesh(
        roundedSlab(3.0, 1.9, 0.1, 0.22),
        track(new THREE.MeshStandardMaterial({ color: 0x1d4ed8, metalness: 0.65, roughness: 0.25 }))
    );
    card.rotation.set(-0.38, 0.5, 0.1);
    card.position.set(-0.2, 1.35, 0.2);
    world.add(card);

    const chip = new THREE.Mesh(
        roundedSlab(0.5, 0.38, 0.04, 0.07),
        track(new THREE.MeshStandardMaterial({ color: 0xfcd34d, metalness: 0.9, roughness: 0.3 }))
    );
    chip.position.set(-0.85, 0.2, 0.08);
    card.add(chip);

    const stripe = new THREE.Mesh(
        roundedSlab(2.6, 0.26, 0.03, 0.04),
        track(new THREE.MeshStandardMaterial({ color: 0x0e2a66, metalness: 0.3, roughness: 0.6 }))
    );
    stripe.position.set(0, -0.5, 0.07);
    card.add(stripe);

    // ── Las barras, que crecen una tras otra
    const bars = [];
    const heights = small ? [0.9, 1.5, 1.15, 2.0, 1.6] : [0.9, 1.5, 1.15, 2.0, 1.6, 2.4];
    const barGeo = track(new THREE.BoxGeometry(0.46, 1, 0.46));

    heights.forEach((h, i) => {
        const bar = new THREE.Mesh(barGeo, track(new THREE.MeshStandardMaterial({
            color: new THREE.Color().setHSL(0.60 - i * 0.022, 0.78, 0.55),
            metalness: 0.4, roughness: 0.35,
        })));
        bar.position.set(-1.75 + i * 0.68, -2.1, 0.85);
        bar.scale.y = 0.001;
        bar.userData.target = h;
        world.add(bar);
        bars.push(bar);
    });

    // ── Monedas
    const coins = [];
    const coinGeo = track(new THREE.CylinderGeometry(0.34, 0.34, 0.09, 36));
    const coinMat = track(new THREE.MeshStandardMaterial({
        color: 0xf5c451, metalness: 1.0, roughness: 0.22, envMapIntensity: 1.5,
    }));

    const spots = small
        ? [[2.2, 2.0, 1.3], [-2.5, 0.8, 1.0]]
        : [[2.5, 2.1, 1.3], [-2.7, 1.0, 1.0], [2.9, 0.2, 0.4], [-2.6, -0.6, 0.9]];

    spots.forEach(([x, y, z], i) => {
        const coin = new THREE.Mesh(coinGeo, coinMat);
        coin.position.set(x, y, z);
        coin.rotation.set(Math.PI / 2 - 0.55 + i * 0.07, 0.25, i * 0.7);
        coin.userData.phase = i * 1.4;
        world.add(coin);
        coins.push(coin);
    });

    // ── Anillo de fondo
    const ring = new THREE.Mesh(
        track(new THREE.TorusGeometry(3.6, 0.035, 10, 110)),
        track(new THREE.MeshStandardMaterial({
            color: 0x8b5cf6, metalness: 0.7, roughness: 0.3, transparent: true, opacity: 0.55,
        }))
    );
    ring.rotation.set(1.15, 0.3, 0);
    ring.position.set(0, 0.5, -2.2);
    world.add(ring);

    // ── El mouse inclina la escena, sin llegar a marear
    const pointer = { x: 0, y: 0 };
    const onPointer = (e) => {
        const r = el.getBoundingClientRect();
        pointer.x = ((e.clientX - r.left) / r.width - 0.5) * 2;
        pointer.y = ((e.clientY - r.top) / r.height - 0.5) * 2;
    };
    window.addEventListener('pointermove', onPointer, { passive: true });

    const tilt = { x: 0, y: 0 };

    start((t, dt, isStill) => {
        bars.forEach((bar, i) => {
            const p = Math.min(1, Math.max(0, (t - (0.25 + i * 0.12)) / 0.9));
            const h = bar.userData.target * Math.max(0.001, 1 - Math.pow(1 - p, 3));
            bar.scale.y = h;
            bar.position.y = -2.1 + h / 2;
        });

        if (isStill) {
            return;
        }

        world.rotation.y = Math.sin(t * 0.18) * 0.16;
        card.position.y = 1.35 + Math.sin(t * 0.7) * 0.09;
        ring.rotation.z = t * 0.07;

        coins.forEach((coin, i) => {
            coin.rotation.z += 0.012;
            coin.position.y += Math.sin(t * 0.9 + coin.userData.phase) * 0.0022;
            coin.rotation.x = Math.PI / 2 - 0.55 + i * 0.07 + Math.sin(t * 0.5 + i) * 0.08;
        });

        tilt.x += (pointer.y * 0.12 - tilt.x) * 0.04;
        tilt.y += (pointer.x * 0.2 - tilt.y) * 0.04;
        world.rotation.x = tilt.x;
        world.rotation.y += tilt.y;
    });

    ready.value = true;

    const previousDispose = stage.dispose;
    stage.dispose = () => {
        window.removeEventListener('pointermove', onPointer);
        previousDispose();
    };
});

onBeforeUnmount(() => stage?.dispose());
</script>

<template>
    <div class="relative">
        <div class="absolute -inset-6 bg-gradient-to-tr from-blue-600/20 via-cyan-500/10 to-violet-600/20 rounded-[2.5rem] blur-3xl"></div>
        <div
            ref="host"
            class="relative h-[320px] sm:h-[400px] lg:h-[520px] transition-opacity duration-700"
            :class="ready ? 'opacity-100' : 'opacity-0'"
            aria-hidden="true"
        ></div>
    </div>
</template>
