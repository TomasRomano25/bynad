/**
 * El andamiaje comun de las escenas 3D de la landing.
 *
 * Tres cosas que cualquier escena necesita y que es facil hacer mal:
 *  - un mapa de entorno, porque un metal sin entorno refleja negro;
 *  - dejar de dibujar cuando no se ve, para no comerse la bateria;
 *  - soltar todo al desmontar, para no filtrar memoria de la GPU.
 */
export async function createStage(el, options = {}) {
    const { cameraZ = 9.2, cameraY = 0.6, fov = 38 } = options;

    const THREE = await import('three');
    const { RoomEnvironment } = await import('three/examples/jsm/environments/RoomEnvironment.js');

    const small = window.matchMedia('(max-width: 1023px)').matches;
    const quiet = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    const scene = new THREE.Scene();

    const camera = new THREE.PerspectiveCamera(fov, 1, 0.1, 100);
    camera.position.set(0, cameraY, cameraZ);

    const renderer = new THREE.WebGLRenderer({ antialias: !small, alpha: true });
    renderer.setPixelRatio(Math.min(window.devicePixelRatio, small ? 1.25 : 1.75));
    renderer.setClearAlpha(0);
    renderer.domElement.style.display = 'block';
    renderer.domElement.style.width = '100%';
    renderer.domElement.style.height = '100%';
    el.appendChild(renderer.domElement);

    // Sin esto los materiales metalicos no tienen nada que reflejar.
    const pmrem = new THREE.PMREMGenerator(renderer);
    const envMap = pmrem.fromScene(new RoomEnvironment(), 0.04).texture;
    scene.environment = envMap;
    scene.environmentIntensity = 0.65;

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

    // Todo lo que se cree con geometria o material propio se anota aca para
    // poder soltarlo despues.
    const disposables = [];
    const track = (...items) => {
        disposables.push(...items);

        return items[0];
    };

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
        // Cerrar la ultima esquina: sin esto el trazado se cierra con una
        // recta y aparece un bisel en diagonal.
        shape.quadraticCurveTo(-w / 2, -h / 2, -w / 2 + r, -h / 2);

        const geo = new THREE.ExtrudeGeometry(shape, {
            depth: d, bevelEnabled: true, bevelSize: 0.02,
            bevelThickness: 0.02, bevelSegments: 2, curveSegments: 8,
        });
        geo.center();

        return track(geo);
    };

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

    let visible = true;
    const io = new IntersectionObserver(([entry]) => { visible = entry.isIntersecting; }, { threshold: 0.01 });
    io.observe(el);

    const onVisibility = () => { visible = !document.hidden; };
    document.addEventListener('visibilitychange', onVisibility);

    let raf = 0;
    const startedAt = performance.now();

    /** Arranca el bucle. `onFrame(t, dt)` recibe segundos desde el inicio. */
    const start = (onFrame) => {
        if (quiet) {
            // Con movimiento reducido se dibuja un cuadro ya resuelto.
            onFrame(6, 0, true);
            renderer.render(scene, camera);

            return;
        }

        let last = performance.now();

        const frame = () => {
            raf = requestAnimationFrame(frame);

            if (!visible) {
                last = performance.now();

                return;
            }

            const now = performance.now();
            const dt = Math.min(0.05, (now - last) / 1000);
            last = now;

            onFrame((now - startedAt) / 1000, dt, false);
            renderer.render(scene, camera);
        };

        frame();
    };

    const dispose = () => {
        cancelAnimationFrame(raf);
        ro.disconnect();
        io.disconnect();
        document.removeEventListener('visibilitychange', onVisibility);
        disposables.forEach((d) => d.dispose?.());
        envMap.dispose();
        pmrem.dispose();
        renderer.dispose();
        renderer.domElement.remove();
    };

    return { THREE, scene, camera, renderer, world, track, roundedSlab, start, dispose, small, quiet };
}
