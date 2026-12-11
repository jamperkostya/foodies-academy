// The about page's hero 3D: a cartoon chef peeks out from behind a white panel holding out a plate
// with one of our dishes, ducks back and comes out with the next; he follows the pointer and a
// click opens the recipe. Loaded only on /about, after the page (AboutHero.astro);
// paused off-screen and in hidden tabs, a still frame for prefers-reduced-motion.
import {
	ACESFilmicToneMapping,
	BufferGeometry,
	CapsuleGeometry,
	Color,
	CylinderGeometry,
	CanvasTexture,
	DirectionalLight,
	DoubleSide,
	Group,
	HemisphereLight,
	LatheGeometry,
	Mesh,
	MeshBasicMaterial,
	MeshPhysicalMaterial,
	MeshStandardMaterial,
	PCFShadowMap,
	PerspectiveCamera,
	PlaneGeometry,
	PMREMGenerator,
	Raycaster,
	RingGeometry,
	Scene,
	ShadowMaterial,
	SphereGeometry,
	SRGBColorSpace,
	TorusGeometry,
	TextureLoader,
	Vector2,
	Vector3,
	WebGLRenderer,
	type Material,
	type Texture,
} from "three";
import { RoomEnvironment } from "three/examples/jsm/environments/RoomEnvironment.js";
import { RoundedBoxGeometry } from "three/examples/jsm/geometries/RoundedBoxGeometry.js";

export type Dish = { title: string; href: string; image: string };

const reduced = matchMedia("(prefers-reduced-motion: reduce)").matches;
const pointer = new Vector2();
addEventListener("pointermove", (event) => pointer.set((event.clientX / innerWidth) * 2 - 1, 1 - (event.clientY / innerHeight) * 2), { passive: true });

const ease = (t: number) => (t < 0.5 ? 4 * t * t * t : 1 - Math.pow(-2 * t + 2, 3) / 2);
const approach = (value: number, target: number, dt: number, speed: number) => value + (target - value) * Math.min(1, dt * speed);

const canvasTexture = (size: number, draw: (context: CanvasRenderingContext2D) => void) => {
	const canvas = document.createElement("canvas");
	canvas.width = canvas.height = size;
	draw(canvas.getContext("2d")!);
	const texture = new CanvasTexture(canvas);
	texture.colorSpace = SRGBColorSpace;
	return texture;
};

const porcelain = new MeshPhysicalMaterial({ color: "#fbfaf7", roughness: 0.22, clearcoat: 1, clearcoatRoughness: 0.08, side: DoubleSide });

/** A plate: a lathe of a porcelain profile scaled to `radius`. */
const plateMesh = (radius: number) => {
	const profile: [number, number][] = [[0, 0.02], [0.6, 0.02], [0.66, 0], [0.72, 0.03], [0.74, 0.05], [0.98, 0.13], [1, 0.14], [0.99, 0.15], [0.74, 0.07], [0, 0.07]];
	const plate = new Mesh(new LatheGeometry(profile.map(([x, y]) => new Vector2(x * radius, y * radius)), 64), porcelain);
	plate.castShadow = plate.receiveShadow = true;
	return plate;
};

/** The dish's photo as a low mound in the plate's well, so light and shadow fall on it. */
const foodMesh = (radius: number, height: number, map: Texture) => {
	const geometry = new RingGeometry(0, radius, 64, 14);
	geometry.rotateX(-Math.PI / 2);
	const position = geometry.attributes.position;
	for (let i = 0; i < position.count; i++) {
		const d = Math.hypot(position.getX(i), position.getZ(i)) / radius;
		position.setY(i, height * (1 - d * d) * (1 - d * 0.3));
	}
	geometry.computeVertexNormals();
	const food = new Mesh(geometry, new MeshStandardMaterial({ map, roughness: 0.55 }));
	food.castShadow = food.receiveShadow = true;
	return food;
};

/** The dishes whose photos loaded, each with its texture. */
async function loadDishes(dishes: Dish[], renderer: WebGLRenderer) {
	const loader = new TextureLoader();
	const loaded = await Promise.all(
		dishes.map((dish) =>
			loader.loadAsync(dish.image).then(
				(map) => {
					map.colorSpace = SRGBColorSpace;
					map.anisotropy = renderer.capabilities.getMaxAnisotropy();
					// The middle of the photo: its edges are often the photo's own plate and table.
					map.repeat.set(0.74, 0.74);
					map.offset.set(0.13, 0.13);
					return { ...dish, map };
				},
				() => null,
			),
		),
	);
	return loaded.filter((dish) => dish !== null);
}

/** A soft-shadowed studio on canvas; `run` keeps it sized, calls `frame` and renders while visible. */
function studio(canvas: HTMLCanvasElement, ground = true) {
	const renderer = new WebGLRenderer({ canvas, alpha: true, antialias: true, powerPreference: "low-power" });
	renderer.setPixelRatio(Math.min(devicePixelRatio, 2));
	renderer.toneMapping = ACESFilmicToneMapping;
	renderer.shadowMap.enabled = true;
	renderer.shadowMap.type = PCFShadowMap;

	const scene = new Scene();
	// Window-like reflections on the porcelain and the steel.
	scene.environment = new PMREMGenerator(renderer).fromScene(new RoomEnvironment(), 0.04).texture;
	scene.environmentIntensity = 0.6;
	scene.add(new HemisphereLight("#fff6ee", "#d9c2bd", 0.6));
	const sun = new DirectionalLight("#fff1e0", 2.2);
	sun.position.set(-3, 7, 4);
	sun.castShadow = true;
	sun.shadow.mapSize.set(2048, 2048);
	sun.shadow.radius = 6;
	sun.shadow.bias = -0.0005;
	Object.assign(sun.shadow.camera, { left: -5, right: 5, top: 5, bottom: -5, near: 1, far: 20 });
	scene.add(sun);
	// Only the shadows of what stands on the table, over the page's own background.
	if (ground) {
		const shadows = new Mesh(new PlaneGeometry(30, 30), new ShadowMaterial({ opacity: 0.18 }));
		shadows.rotation.x = -Math.PI / 2;
		shadows.receiveShadow = true;
		scene.add(shadows);
	}

	const run = (camera: PerspectiveCamera, frame: (time: number, dt: number) => void) => {
		// A still frame shows the dish already served.
		let time = reduced ? 3 : 0;
		let last = 0;
		let id = 0;
		let running = false;
		let inView = true;
		const draw = (dt: number) => {
			frame(time, dt);
			renderer.render(scene, camera);
		};
		const resize = () => {
			const { clientWidth: width, clientHeight: height } = canvas;
			if (!width || !height) return;
			renderer.setSize(width, height, false);
			camera.aspect = width / height;
			camera.updateProjectionMatrix();
			draw(0);
		};
		const tick = (now: number) => {
			id = requestAnimationFrame(tick);
			const dt = Math.min(0.05, (now - (last || now)) / 1000);
			last = now;
			time += dt;
			draw(dt);
		};
		const update = () => {
			const play = inView && !document.hidden && !reduced;
			if (play && !running) {
				last = 0;
				id = requestAnimationFrame(tick);
			} else if (!play && running) cancelAnimationFrame(id);
			running = play;
		};
		new ResizeObserver(resize).observe(canvas);
		new IntersectionObserver(([entry]) => {
			inView = entry.isIntersecting;
			update();
		}).observe(canvas);
		document.addEventListener("visibilitychange", update);
		resize();
		canvas.classList.add("is-ready");
	};
	return { renderer, scene, run };
}

const skin = new MeshPhysicalMaterial({ color: "#f2c09d", roughness: 0.5, sheen: 0.6, sheenColor: new Color("#ff9d85") });
const cloth = new MeshStandardMaterial({ color: "#fbfaf8", roughness: 0.85 });
const scarf = new MeshStandardMaterial({ color: "#EB5B60", roughness: 0.6 });
const brown = new MeshStandardMaterial({ color: "#4b2c1c", roughness: 0.7 });
const part = (geometry: BufferGeometry, material: Material, [x, y, z]: number[], scale?: number[]) => {
	const mesh = new Mesh(geometry, material);
	mesh.position.set(x, y, z);
	if (scale) mesh.scale.set(scale[0], scale[1], scale[2]);
	mesh.castShadow = true;
	return mesh;
};

/** A cartoon eye: the group turns, so the iris slides over the eyeball. */
const eye = (x: number) => {
	const group = new Group();
	group.position.set(x, 0.07, 0.42);
	group.add(
		part(new SphereGeometry(0.15, 32, 24), new MeshPhysicalMaterial({ color: "#ffffff", roughness: 0.15, clearcoat: 1 }), [0, 0, 0], [1, 1.15, 0.75]),
		part(new SphereGeometry(0.075, 24, 16), new MeshPhysicalMaterial({ color: "#5b8fc9", roughness: 0.2, clearcoat: 1 }), [0, 0, 0.085], [1, 1, 0.45]),
		part(new SphereGeometry(0.04, 16, 12), new MeshBasicMaterial({ color: "#111111" }), [0, 0, 0.11], [1, 1, 0.4]),
		part(new SphereGeometry(0.018, 8, 6), new MeshBasicMaterial({ color: "#ffffff" }), [0.025, 0.03, 0.125]),
	);
	return group;
};

/** The chef from the head down to the chest; the rest stays behind the panel and below the frame. */
const chef = () => {
	const body = new Group();
	body.add(part(new CapsuleGeometry(0.56, 1.4, 8, 24), cloth, [0, 0, 0], [1, 1, 0.78]));
	for (const [x, y] of [[-0.16, 0.45], [0.16, 0.45], [-0.17, 0.1], [0.17, 0.1], [-0.17, -0.25], [0.17, -0.25]]) {
		body.add(part(new SphereGeometry(0.045, 12, 8), scarf, [x, y, 0.42]));
	}
	const neck = new Group();
	neck.position.y = 0.95;
	neck.add(
		part(new CylinderGeometry(0.17, 0.2, 0.35, 16), skin, [0, 0, 0]),
		part(new TorusGeometry(0.22, 0.08, 12, 24), scarf, [0, -0.08, 0], [1, 1, 0.9]),
		part(new SphereGeometry(0.1, 16, 12), scarf, [0.05, -0.12, 0.22]),
	);
	neck.children[1].rotation.x = Math.PI / 2;
	body.add(neck);

	const head = new Group();
	head.position.y = 0.6;
	neck.add(head);
	head.add(
		part(new SphereGeometry(0.55, 48, 32), skin, [0, 0, 0], [1, 1.04, 0.95]),
		part(new SphereGeometry(0.12, 16, 12), skin, [-0.54, 0, -0.02], [0.5, 1, 0.8]),
		part(new SphereGeometry(0.12, 16, 12), skin, [0.54, 0, -0.02], [0.5, 1, 0.8]),
		part(new SphereGeometry(0.1, 24, 16), new MeshPhysicalMaterial({ color: "#eaa685", roughness: 0.45, sheen: 0.5 }), [0, -0.07, 0.54], [1, 0.9, 1]),
		// Rosy cheeks.
		part(new SphereGeometry(0.1, 16, 12), new MeshStandardMaterial({ color: "#f59a8c", roughness: 0.6, transparent: true, opacity: 0.55 }), [-0.3, -0.12, 0.43], [1, 0.7, 0.3]),
		part(new SphereGeometry(0.1, 16, 12), new MeshStandardMaterial({ color: "#f59a8c", roughness: 0.6, transparent: true, opacity: 0.55 }), [0.3, -0.12, 0.43], [1, 0.7, 0.3]),
	);
	const eyes = [eye(-0.19), eye(0.19)];
	head.add(...eyes);
	const brows = [-0.2, 0.2].map((x) => {
		const brow = part(new CapsuleGeometry(0.035, 0.16, 4, 8), brown, [x, 0.3, 0.46]);
		brow.rotation.z = Math.PI / 2 + (x < 0 ? -0.2 : 0.2);
		head.add(brow);
		return brow;
	});
	// A curled moustache and a smile under it.
	const moustache = new Group();
	moustache.position.set(0, -0.2, 0.5);
	for (const side of [-1, 1]) {
		const half = part(new TorusGeometry(0.11, 0.04, 10, 20, Math.PI * 1.15), brown, [side * 0.1, 0, 0]);
		half.rotation.set(0.2, side < 0 ? Math.PI : 0, side < 0 ? -0.6 : -0.6);
		moustache.add(half);
	}
	head.add(moustache);
	// An open smile: a dark half-disc with a row of teeth.
	const smile = new Group();
	smile.position.set(0, -0.29, 0.46);
	smile.rotation.x = -0.25;
	smile.add(
		part(new SphereGeometry(0.15, 32, 16, 0, Math.PI * 2, Math.PI / 2, Math.PI / 2), new MeshStandardMaterial({ color: "#7a1f2b", roughness: 0.5 }), [0, 0, 0], [1, 0.75, 0.35]),
		part(new CapsuleGeometry(0.028, 0.2, 4, 8), new MeshStandardMaterial({ color: "#ffffff", roughness: 0.3 }), [0, -0.025, 0.035]),
	);
	smile.children[1].rotation.z = Math.PI / 2;
	head.add(smile);
	// The toque: a band and a puffy top.
	const hat = new Group();
	hat.position.y = 0.42;
	hat.add(part(new CylinderGeometry(0.47, 0.5, 0.3, 32), cloth, [0, 0, 0]));
	for (let i = 0; i < 7; i++) {
		const a = (i / 7) * Math.PI * 2;
		hat.add(part(new SphereGeometry(0.28, 24, 16), cloth, [Math.cos(a) * 0.3, 0.38, Math.sin(a) * 0.3]));
	}
	hat.add(part(new SphereGeometry(0.36, 24, 16), cloth, [0, 0.52, 0]));
	hat.rotation.z = -0.12;
	head.add(hat);

	return { body, head, eyes, brows, moustache };
};

const UP = new Vector3(0, 1, 0);
/** Stretches a unit-height cylinder between two points. */
const limb = (mesh: Mesh, a: Vector3, b: Vector3) => {
	const direction = b.clone().sub(a);
	mesh.position.copy(a).add(b).multiplyScalar(0.5);
	mesh.scale.set(1, direction.length(), 1);
	mesh.quaternion.setFromUnitVectors(UP, direction.normalize());
};

const easeOutBack = (t: number) => 1 + 2.4 * Math.pow(t - 1, 3) + 1.4 * Math.pow(t - 1, 2);

/** A cartoon chef peeks out from behind a white panel, holding out one of our dishes; he ducks back and returns with the next. */
export async function startChefScene(canvas: HTMLCanvasElement, list: Dish[], onServe: (dish: Dish) => void) {
	const { renderer, scene, run } = studio(canvas, false);
	const dishes = await loadDishes(list, renderer);
	if (!dishes.length) return;

	// A free-standing white board, its right edge inside the frame.
	const panel = new Mesh(new RoundedBoxGeometry(2, 8, 0.3, 4, 0.08), new MeshStandardMaterial({ color: "#ffffff", emissive: "#ffffff", emissiveIntensity: 0.3, roughness: 0.9 }));
	panel.position.set(1.2, 0, 0);
	panel.castShadow = panel.receiveShadow = true;
	scene.add(panel);
	const EDGE = 0.2;

	const root = new Group();
	root.position.z = -0.5;
	const { body, head, eyes, brows, moustache } = chef();
	body.position.y = -0.7;
	root.add(body);
	scene.add(root);

	// The arm holding the plate, built between the shoulder and the hand every frame.
	const upper = part(new CylinderGeometry(0.17, 0.17, 1, 16), cloth, [0, 0, 0]);
	const lower = part(new CylinderGeometry(0.15, 0.13, 1, 16), cloth, [0, 0, 0]);
	const elbow = part(new SphereGeometry(0.17, 16, 12), cloth, [0, 0, 0]);
	const hand = part(new SphereGeometry(0.15, 24, 16), skin, [0, 0, 0], [1.2, 0.7, 1.1]);
	const thumb = part(new CapsuleGeometry(0.05, 0.12, 4, 8), skin, [0, 0, 0]);
	scene.add(upper, lower, elbow, hand, thumb);
	const plate = new Group();
	plate.add(plateMesh(0.78));
	const food = foodMesh(0.54, 0.15, dishes[0].map);
	food.position.y = 0.055;
	plate.add(food);
	scene.add(plate);
	// The other hand grips the panel's edge.
	const grip = new Group();
	for (let i = 0; i < 4; i++) {
		const finger = part(new CapsuleGeometry(0.055, 0.14, 4, 8), skin, [0.08, -i * 0.115, 0]);
		finger.rotation.z = Math.PI / 2;
		grip.add(finger);
	}
	scene.add(grip);

	const camera = new PerspectiveCamera(28, 1, 0.1, 50);
	const raycaster = new Raycaster();
	const local = new Vector2(2, 2);
	canvas.addEventListener("pointermove", (event) => {
		const rect = canvas.getBoundingClientRect();
		local.set(((event.clientX - rect.left) / rect.width) * 2 - 1, 1 - ((event.clientY - rect.top) / rect.height) * 2);
	});
	canvas.addEventListener("pointerleave", () => local.set(2, 2));

	const PERIOD = 8;
	let clock = 0;
	let round = -1;
	let hovered = false;
	let joy = 0;
	canvas.addEventListener("click", () => {
		if (hovered) location.href = dishes[round % dishes.length].href;
	});
	const shoulder = new Vector3();
	const wrist = new Vector3();
	const bend = new Vector3();
	run(camera, (time, dt) => {
		camera.position.set(0.1 + pointer.x * 0.3, 0.5 + pointer.y * 0.2, 8.6);
		camera.lookAt(-0.3, 0.35, 0);

		raycaster.setFromCamera(local, camera);
		hovered = raycaster.intersectObjects([root, plate, hand], true).length > 0;
		canvas.style.cursor = hovered ? "pointer" : "";

		// Out, holding the dish; back behind the panel; out with the next one. Waits while hovered.
		const t0 = clock % PERIOD;
		clock = reduced ? time : hovered && t0 > 1 && t0 < PERIOD - 1 ? clock : clock + dt;
		const t = clock % PERIOD;
		const next = Math.floor(clock / PERIOD);
		if (next !== round) {
			round = next;
			const dish = dishes[round % dishes.length];
			(food.material as MeshStandardMaterial).map = dish.map;
			onServe(dish);
		}
		const out = t < 1 ? easeOutBack(t) : t < PERIOD - 0.8 ? 1 : 1 - ease((t - (PERIOD - 0.8)) / 0.8);
		joy = dt ? approach(joy, hovered ? 1 : 0, dt, 4) : 0;

		// Leans out from behind the edge, with a little sway while he waits.
		const sway = Math.sin(time * 1.6) * 0.03;
		root.position.set(1.9 - 1.6 * out, -0.35 * (1 - out) + Math.sin(time * 2.2) * 0.02, -0.5);
		body.rotation.z = out * 0.28 + sway;
		head.rotation.set(-pointer.y * 0.15, pointer.x * 0.35 + 0.1, -0.12 - sway * 2 + Math.sin(time * 1.1) * 0.04);
		for (const eye of eyes) {
			eye.rotation.set(-pointer.y * 0.3, pointer.x * 0.4, 0);
			// Blinks every few seconds.
			eye.scale.y = time % 3.7 < 0.12 ? 0.1 : 1;
		}
		const raise = joy * 0.05 + (t < 1.6 ? Math.sin((t / 1.6) * Math.PI) * 0.05 : 0);
		brows.forEach((brow) => (brow.position.y = 0.3 + raise));
		moustache.rotation.z = Math.sin(time * 3) * 0.03;
		moustache.scale.setScalar(1 + joy * 0.1);

		// The plate arm: from the shoulder out to the viewer.
		root.updateMatrixWorld(true);
		body.localToWorld(shoulder.set(-0.5, 0.5, 0.05));
		const reach = ease(Math.min(1, Math.max(0, out)));
		wrist.set(root.position.x - 1.55 * reach + 0.3, -0.75 + 0.25 * reach + Math.sin(time * 1.6 + 1) * 0.03, -0.5 + 1.55 * reach);
		bend.copy(shoulder).lerp(wrist, 0.5).add(new Vector3(-0.1, -0.35, 0));
		limb(upper, shoulder, bend);
		limb(lower, bend, wrist);
		elbow.position.copy(bend);
		hand.position.copy(wrist);
		thumb.position.copy(wrist).add(new Vector3(0.05, 0.12, 0.13));
		thumb.rotation.set(0.6, 0, 0.4);
		plate.position.copy(wrist).add(new Vector3(0, 0.1, 0));
		plate.rotation.set(0.42, time * 0.15, 0.08 * Math.sin(time * 1.6));

		grip.visible = out > 0.55;
		grip.position.set(EDGE + 0.02, 0.75 + Math.sin(time * 2.2) * 0.02, 0.2);
	});
}

export const supportsWebGL = () => {
	try {
		return Boolean(document.createElement("canvas").getContext("webgl2"));
	} catch {
		return false;
	}
};
