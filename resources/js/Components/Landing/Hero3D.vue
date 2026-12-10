<script setup>
import { ref, onMounted, onBeforeUnmount } from 'vue';

/**
 * Escena 3D del hero: una tarjeta, monedas y un grafico de barras que crece.
 *
 * La geometria se genera en codigo, asi que no hay modelos que descargar: lo
 * unico que pesa es three.js, y entra por import dinamico para no retrasar la
 * primera pintada de la pagina.
 */
const host = ref(null);
const ready = ref(false);

let stop = () => {};

onMounted(async () => {
    const el = host.value;

    if (!el) {
        return;
    }

    // Si la persona pidió menos movimiento, la escena se arma igual pero
    // queda quieta: el gusto por el movimiento no es excusa para marearla.
    const quiet = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    let THREE;

    try {
        THREE = await import('three');
    } catch {
        return; // Sin three.js el hero se queda con su fondo y no se rompe nada.
    }

    const small = window.matchMedia('(max-width: 1023px)').matches;

    const scene = new THREE.Scene();
    const camera = new THREE.PerspectiveCamera(38, 1, 0.1, 100);
    camera.position.set(0, 0.6, 9.2);

    const renderer = new THREE.WebGLRenderer({ antialias: !small, alpha: true });
    renderer.setPixelRatio(Math.min(window.devicePixelRatio, small ? 1.25 : 1.75));
    renderer.setClearAlpha(0);
    el.appendChild(renderer.domElement);
    renderer.domElement.style.display = 'block';
    renderer.domElement.style.width = '100%';
    renderer.domElement.style.height = '100%';

    // Un material metalico refleja su entorno; sin entorno refleja negro y
    // las monedas se ven como discos sucios. RoomEnvironment viene con
    // three.js, asi que no hay ningun archivo que descargar.
    const { RoomEnvironment } = await import('three/examples/jsm/environments/RoomEnvironment.js');
    const pmrem = new THREE.PMREMGenerator(renderer);
    const envMap = pmrem.fromScene(new RoomEnvironment(), 0.04).texture;
    scene.environment = envMap;
    scene.environmentIntensity = 0.65;

    // ── Luces: una base fria y dos acentos en los colores de la marca
    scene.add(new THREE.AmbientLight(0x6f8cff, 0.35));

    const key = new THREE.DirectionalLight(0xffffff, 1.5);
    key.position.set(4, 6, 6);
    scene.add(key);

    const cyan = new THREE.PointLight(0x22d3ee, 85, 24);
    cyan.position.set(-5, 2, 4);
    scene.add(cyan);

    const violet = new THREE.PointLight(0x8b5cf6, 60, 24);
    violet.position.set(5, -3, 2);
    scene.add(violet);

    const warm = new THREE.PointLight(0xffd79a, 28, 18);
    warm.position.set(2.5, 3.5, 3);
    scene.add(warm);

    const world = new THREE.Group();
    scene.add(world);

    const disposables = [];
    const track = (...items) => { disposables.push(...items); };

    /** Un rectangulo con las esquinas redondeadas, con cuerpo. */
    const roundedSlab = (w, h, d, r) => {
        const shape = new THREE.Shape();
        shape.moveTo(-w / 2 + r, -h / 2);
        shape.lineTo(w / 2 - r, -h / 2);
        shape.quadraticCurveTo(w / 2, -h / 2, w / 2, -h / 2 + r);
        shape.lineTo(w / 2, h / 2 - r);
        shape.quadraticCurveTo(w / 2, h / 2, w / 2 - r, h / 2);
        shape.lineTo(-w / 2 + r, h / 2);
        shape.quadraticCurveTo(-w / 2, h / 2, -w / 2, h / 2 - r);
        shape.lineTo(-w / 2, -h / 2 + r);
        shape.quadraticCurveTo(-w / 2, -h / 2, -w / 2 + r, -h / 2);

        const geo = new THREE.ExtrudeGeometry(shape, {
            depth: d, bevelEnabled: true, bevelSize: 0.02, bevelThickness: 0.02, bevelSegments: 2, curveSegments: 8,
        });
        geo.center();
        track(geo);

        return geo;
    };

    // ── La tarjeta: el objeto principal
    const cardMat = new THREE.MeshStandardMaterial({
        color: 0x1d4ed8, metalness: 0.65, roughness: 0.25,
    });
    const card = new THREE.Mesh(roundedSlab(3.0, 1.9, 0.1, 0.22), cardMat);
    card.rotation.set(-0.38, 0.5, 0.1);
    card.position.set(-0.2, 1.35, 0.2);
    world.add(card);
    track(cardMat);

    // El chip y la banda, para que se lea como tarjeta y no como un ladrillo
    const chipMat = new THREE.MeshStandardMaterial({ color: 0xfcd34d, metalness: 0.9, roughness: 0.3 });
    const chip = new THREE.Mesh(roundedSlab(0.5, 0.38, 0.04, 0.07), chipMat);
    chip.position.set(-0.85, 0.2, 0.08);
    card.add(chip);
    track(chipMat);

    const stripeMat = new THREE.MeshStandardMaterial({ color: 0x0e2a66, metalness: 0.3, roughness: 0.6 });
    const stripe = new THREE.Mesh(roundedSlab(2.6, 0.26, 0.03, 0.04), stripeMat);
    stripe.position.set(0, -0.5, 0.07);
    card.add(stripe);
    track(stripeMat);

    // ── Las barras: el grafico que crece al entrar
    const bars = [];
    const barHeights = small ? [0.9, 1.5, 1.15, 2.0, 1.6] : [0.9, 1.5, 1.15, 2.0, 1.6, 2.4];
    const barGeo = new THREE.BoxGeometry(0.46, 1, 0.46);
    track(barGeo);

    barHeights.forEach((h, i) => {
        const mat = new THREE.MeshStandardMaterial({
            color: new THREE.Color().setHSL(0.60 - i * 0.022, 0.78, 0.55),
            metalness: 0.4, roughness: 0.35,
        });
        const bar = new THREE.Mesh(barGeo, mat);
        bar.position.set(-1.75 + i * 0.68, -2.1, 0.85);
        bar.scale.y = 0.001;
        bar.userData.target = h;
        world.add(bar);
        bars.push(bar);
        track(mat);
    });

    // ── Monedas flotando
    const coins = [];
    const coinGeo = new THREE.CylinderGeometry(0.34, 0.34, 0.09, 36);
    const coinMat = new THREE.MeshStandardMaterial({
        color: 0xf5c451, metalness: 1.0, roughness: 0.22, envMapIntensity: 1.5,
    });
    track(coinGeo, coinMat);

    const coinSpots = small
        ? [[2.2, 2.0, 1.3], [-2.5, 0.8, 1.0]]
        : [[2.5, 2.1, 1.3], [-2.7, 1.0, 1.0], [2.9, 0.2, 0.4], [-2.6, -0.6, 0.9]];

    coinSpots.forEach(([x, y, z], i) => {
        const coin = new THREE.Mesh(coinGeo, coinMat);
        coin.position.set(x, y, z);
        // Casi de frente a la camara: de canto una moneda no se lee.
        coin.rotation.set(Math.PI / 2 - 0.55 + i * 0.07, 0.25, i * 0.7);
        coin.userData.phase = i * 1.4;
        world.add(coin);
        coins.push(coin);
    });

    // ── Un anillo que da profundidad por detras
    const ringGeo = new THREE.TorusGeometry(3.6, 0.035, 10, 110);
    const ringMat = new THREE.MeshStandardMaterial({
        color: 0x8b5cf6, metalness: 0.7, roughness: 0.3, transparent: true, opacity: 0.55,
    });
    const ring = new THREE.Mesh(ringGeo, ringMat);
    ring.rotation.set(1.15, 0.3, 0);
    ring.position.set(0, 0.5, -2.2);
    world.add(ring);
    track(ringGeo, ringMat);

    // ── Tamaño: la escena sigue al contenedor
    const resize = () => {
        const w = el.clientWidth || 1;
        const h = el.clientHeight || 1;
        camera.aspect = w / h;
        camera.updateProjectionMatrix();
        renderer.setSize(w, h, false);
    };
    resize();

    const ro = new ResizeObserver(resize);
    ro.observe(el);

    // ── El mouse inclina la escena, sin llegar a marear
    const pointer = { x: 0, y: 0 };
    const onPointer = (e) => {
        const r = el.getBoundingClientRect();
        pointer.x = ((e.clientX - r.left) / r.width - 0.5) * 2;
        pointer.y = ((e.clientY - r.top) / r.height - 0.5) * 2;
    };
    if (!quiet) {
        window.addEventListener('pointermove', onPointer, { passive: true });
    }

    // ── Solo se dibuja cuando se ve: fuera de pantalla no gasta bateria
    let visible = true;
    const io = new IntersectionObserver(([entry]) => { visible = entry.isIntersecting; }, { threshold: 0.01 });
    io.observe(el);

    const onVisibility = () => { visible = !document.hidden; };
    document.addEventListener('visibilitychange', onVisibility);

    let raf = 0;
    // El reloj propio de three.js quedo deprecado; con performance.now()
    // alcanza y no quedamos atados a esa API.
    const startedAt = performance.now();
    let tilt = { x: 0, y: 0 };

    const frame = () => {
        raf = requestAnimationFrame(frame);

        if (!visible) {
            return;
        }

        const t = (performance.now() - startedAt) / 1000;

        // Las barras crecen una tras otra al aparecer.
        bars.forEach((bar, i) => {
            const delay = 0.25 + i * 0.12;
            const p = Math.min(1, Math.max(0, (t - delay) / 0.9));
            const eased = 1 - Math.pow(1 - p, 3);
            const h = bar.userData.target * Math.max(0.001, eased);
            bar.scale.y = h;
            bar.position.y = -2.1 + h / 2;
        });

        if (!quiet) {
            world.rotation.y = Math.sin(t * 0.18) * 0.16;
            card.position.y = 0.75 + Math.sin(t * 0.7) * 0.09;
            ring.rotation.z = t * 0.07;

            coins.forEach((coin, i) => {
                coin.rotation.z += 0.012;
                coin.position.y += Math.sin(t * 0.9 + coin.userData.phase) * 0.0022;
                coin.rotation.x = Math.PI / 2 - 0.55 + i * 0.07 + Math.sin(t * 0.5 + i) * 0.08;
            });

            // Suavizado para que el seguimiento del mouse no sea brusco.
            tilt.x += (pointer.y * 0.12 - tilt.x) * 0.04;
            tilt.y += (pointer.x * 0.2 - tilt.y) * 0.04;
            world.rotation.x = tilt.x;
            world.rotation.y += tilt.y;
        }

        renderer.render(scene, camera);
    };

    if (quiet) {
        // Un solo cuadro, con las barras ya crecidas.
        bars.forEach((bar) => {
            bar.scale.y = bar.userData.target;
            bar.position.y = -2.1 + bar.userData.target / 2;
        });
        renderer.render(scene, camera);
    } else {
        frame();
    }

    ready.value = true;

    stop = () => {
        cancelAnimationFrame(raf);
        ro.disconnect();
        io.disconnect();
        window.removeEventListener('pointermove', onPointer);
        document.removeEventListener('visibilitychange', onVisibility);
        disposables.forEach((d) => d.dispose?.());
        envMap.dispose();
        pmrem.dispose();
        renderer.dispose();
        renderer.domElement.remove();
    };
});

onBeforeUnmount(() => stop());
</script>

<template>
    <div class="relative">
        <!-- Resplandor detras de la escena, parte del fondo del hero -->
        <div class="absolute -inset-6 bg-gradient-to-tr from-blue-600/20 via-cyan-500/10 to-violet-600/20 rounded-[2.5rem] blur-3xl"></div>

        <div
            ref="host"
            class="relative h-[320px] sm:h-[400px] lg:h-[520px] transition-opacity duration-700"
            :class="ready ? 'opacity-100' : 'opacity-0'"
            aria-hidden="true"
        ></div>
    </div>
</template>
