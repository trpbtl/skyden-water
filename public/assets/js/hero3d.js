/*
 * AI declaration: AI-assisted about 25% · done independently by me (Eyram Awoye) about 75%.
 * AI-assisted: finding the water-pack product images and debugging the 3D pack renders (lighting, shrink-wrap, camera) with Claude.
 * Mine: the 3D home-page idea (inspired by matchball.today), the scene and its look.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
// Home page hero: shrink-wrapped water packs (Verna, Voltic, Awake, ...) float across the screen in 3D.
// Built with Three.js from the jsDelivr CDN (no build step). Every pack is made in code:
//   bottles .... a lathe (a bottle outline spun around its axis), drawn once per pack with InstancedMesh
//   caps ....... small cylinders in the brand's cap colour
//   label ...... a band around the pack with a texture painted on a <canvas> (brand name + pack size)
//   film ....... a thin, see-through box for the shrink wrap
// Hover a pack to see its brand; click or tap it to shop that brand.
// Respects "reduce motion", pauses when off screen, and falls back to photos without WebGL.
import * as THREE from 'https://cdn.jsdelivr.net/npm/three@0.170.0/build/three.module.js';

const canvas = document.getElementById('hero-gl');
const hero = document.getElementById('hero');
const tip = document.getElementById('hero-tip');
const hint = document.getElementById('hero-hint');
const PACKS = JSON.parse(canvas?.dataset.packs || '[]');
const reduceMotion = matchMedia('(prefers-reduced-motion: reduce)').matches;

// Brand looks, from the real packs: label band, text colours and cap colour. Unknown brands use their admin colour.
const LOOKS = {
  verna:      { band: '#e3195b', ink: '#1f2f8f', paper: '#ffffff', cap: '#ea5c9d', tint: 0x5fa8ff, style: 'heart', sub: 'PURIFIED DRINKING WATER' },
  voltic:     { band: '#2a1849', ink: '#ffffff', paper: '#d8b45a', cap: '#2747c8', tint: 0x4d78f0, style: 'serif', sub: 'STILL NATURAL MINERAL WATER' },
  awake:      { band: '#0e2434', ink: '#ffffff', paper: '#79d651', cap: '#69c743', tint: 0x55acf5, style: 'stripe', sub: 'PURIFIED DRINKING WATER' },
  'bel aqua': { band: '#2456c9', ink: '#ffffff', paper: '#9fd3ff', cap: '#16348f', tint: 0x5c94f2, style: 'wave', sub: 'MINERAL WATER' },
  sky:        { band: '#1fb6e0', ink: '#1aa6c9', paper: '#ffffff', cap: '#2fc0dc', tint: 0x55b8f2, style: 'cloud', sub: 'PREMIUM NATURAL MINERAL WATER' },
  perla:      { band: '#1f2f7a', ink: '#ffffff', paper: '#ef6a1a', cap: '#f26b1d', tint: 0x6aa8f5, style: 'stripe', sub: 'MINERAL WATER' },
  slemfit:    { band: '#1d3fae', ink: '#1d3fae', paper: '#ffffff', cap: '#e9eef5', tint: 0x7fb6f5, style: 'wave', sub: 'PURIFIED WATER' },
};
const lookFor = (p) => LOOKS[p.name.toLowerCase()] || { band: p.color, ink: '#ffffff', paper: '#ffffff', cap: p.color, tint: 0x5fa8ff, style: 'plain', sub: 'DRINKING WATER' };

let renderer;
try {
  if (!canvas || !PACKS.length) throw new Error('nothing to show');
  renderer = new THREE.WebGLRenderer({ canvas, antialias: true, alpha: true, powerPreference: 'high-performance' });
} catch (e) {
  renderer = null;   // the photo fallback in the page stays visible
}

if (renderer) start().catch(() => { hero.classList.remove('gl-on'); });

async function start() {
  // Wait for the display font so the labels are painted with it.
  try { await Promise.race([document.fonts.load('80px Anton'), new Promise(r => setTimeout(r, 1500))]); } catch (e) { /* use the fallback font */ }

  renderer.setPixelRatio(Math.min(devicePixelRatio, 1.75));
  renderer.outputColorSpace = THREE.SRGBColorSpace;
  renderer.toneMapping = THREE.ACESFilmicToneMapping;
  renderer.toneMappingExposure = 1.05;

  const scene = new THREE.Scene();
  scene.environment = studioEnvironment(renderer);
  const camera = new THREE.PerspectiveCamera(32, 1, 0.1, 100);
  camera.position.set(0, 0, 16);

  scene.add(new THREE.HemisphereLight(0xffffff, 0xc8d4e4, 0.7));
  const sun = new THREE.DirectionalLight(0xffffff, 1.6);
  sun.position.set(5, 9, 7);
  scene.add(sun);

  // One model per brand; the fliers are clones of these.
  const models = PACKS.map(p => ({ pack: p, object: buildPack(p, lookFor(p)) }));

  /* ---------- Flying packs ---------- */
  let halfW = 8, halfH = 4.6;
  const fliers = [];
  // Lanes along the bottom of the hero, below the text (like balls rolling past).
  const lane = (i) => -halfH + 1.25 + (i % (camera.aspect < 0.8 ? 2 : 3)) * Math.min(0.95, halfH * 0.2) + Math.random() * 0.25;
  function makeFliers() {
    fliers.forEach(f => scene.remove(f.group));
    fliers.length = 0;
    const n = Math.max(4, Math.min(9, Math.round((halfW * 2) / 2.4)));
    for (let i = 0; i < n; i++) {
      const m = models[i % models.length];
      const group = m.object.clone();
      group.userData.pack = m.pack;
      const f = {
        group, pack: m.pack,
        z: -2.5 + Math.random() * 3.5,
        speed: 0.55 + Math.random() * 0.45,
        spin: (Math.random() < 0.5 ? -1 : 1) * (0.25 + Math.random() * 0.35),
        phase: Math.random() * Math.PI * 2,
        y: lane(i),
        x: -halfW + (i + 0.5) * (2 * halfW / n) + (Math.random() - 0.5) * 0.8,
        hover: 0,
      };
      group.rotation.y = Math.random() * Math.PI * 2;
      group.position.set(f.x, f.y, f.z);
      scene.add(group);
      fliers.push(f);
    }
  }

  function resize() {
    const w = canvas.clientWidth, h = canvas.clientHeight;
    if (!w || !h) return;
    renderer.setSize(w, h, false);
    camera.aspect = w / h;
    // Narrow screens: pull back so packs aren't huge.
    camera.position.z = w < 640 ? 25 : 16;
    camera.updateProjectionMatrix();
    halfH = Math.tan(THREE.MathUtils.degToRad(camera.fov / 2)) * camera.position.z;
    halfW = halfH * camera.aspect;
    makeFliers();
    if (reduceMotion) render(0);
  }
  new ResizeObserver(resize).observe(canvas);
  resize();

  /* ---------- Pointer: parallax, hover label, click to shop ---------- */
  const pointer = new THREE.Vector2(), aim = new THREE.Vector2();
  const ray = new THREE.Raycaster();
  let hovered = null, down = null;
  function flierAt(clientX, clientY) {
    const r = canvas.getBoundingClientRect();
    pointer.set(((clientX - r.left) / r.width) * 2 - 1, -((clientY - r.top) / r.height) * 2 + 1);
    ray.setFromCamera(pointer, camera);
    const hit = ray.intersectObjects(fliers.map(f => f.group), true)[0];
    if (!hit) return null;
    let o = hit.object;
    while (o && !o.userData.pack) o = o.parent;
    return fliers.find(f => f.group === o) || null;
  }
  // Listen on the hero (the text sits above the canvas) but ignore the buttons and links.
  hero.addEventListener('pointermove', e => {
    const r = canvas.getBoundingClientRect();
    aim.set(((e.clientX - r.left) / r.width) * 2 - 1, -((e.clientY - r.top) / r.height) * 2 + 1);
    if (e.pointerType !== 'mouse') return;
    hovered = e.target.closest('a, button') ? null : flierAt(e.clientX, e.clientY);
    canvas.classList.toggle('is-hover', !!hovered);
    hero.style.cursor = hovered ? 'pointer' : '';
    if (reduceMotion) render(0);
  });
  hero.addEventListener('pointerleave', () => { hovered = null; tip.hidden = true; hero.style.cursor = ''; });
  hero.addEventListener('pointerdown', e => { down = e.target.closest('a, button') ? null : { x: e.clientX, y: e.clientY }; });
  hero.addEventListener('pointerup', e => {
    if (!down || Math.hypot(e.clientX - down.x, e.clientY - down.y) > 8) return;
    const f = flierAt(e.clientX, e.clientY);
    if (f) location.href = f.pack.url;
  });

  /* ---------- Animation loop (paused when the hero is off screen or the tab is hidden) ---------- */
  let visible = true, last = performance.now();
  new IntersectionObserver(([entry]) => { visible = entry.isIntersecting; if (visible) { last = performance.now(); loop(); } }).observe(hero);
  document.addEventListener('visibilitychange', () => { if (!document.hidden) { last = performance.now(); loop(); } });

  const tmp = new THREE.Vector3();
  function render(dt) {
    const t = performance.now() / 1000;
    camera.position.x += (aim.x * 0.7 - camera.position.x) * 0.04;
    camera.position.y += (aim.y * 0.35 - camera.position.y) * 0.04;
    camera.lookAt(0, 0, 0);
    for (const f of fliers) {
      const isHover = f === hovered;
      f.hover += ((isHover ? 1 : 0) - f.hover) * 0.12;
      const depthW = halfW * (camera.position.z - f.z) / camera.position.z;   // visible half-width at this depth
      f.x -= f.speed * dt * (1 - 0.85 * f.hover);
      if (f.x < -depthW - 2.5) {   // left the screen: come back on the right in a new lane
        f.x = depthW + 2.5;
        f.y = lane(Math.floor(Math.random() * 3));
      }
      const g = f.group;
      g.position.set(f.x, f.y + Math.sin(t * 0.9 + f.phase) * 0.18, f.z);
      g.rotation.y += f.spin * dt * (1 - 0.7 * f.hover);
      g.rotation.x = 0.2 + Math.sin(t * 0.6 + f.phase) * 0.1;
      g.rotation.z = Math.sin(t * 0.5 + f.phase) * 0.08;
      g.scale.setScalar(1 + 0.08 * f.hover);
    }
    renderer.render(scene, camera);

    if (hovered) {
      tmp.copy(hovered.group.position).add(new THREE.Vector3(0, 1.4, 0)).project(camera);
      const r = canvas.getBoundingClientRect(), hr = hero.getBoundingClientRect();
      tip.textContent = 'Shop ' + hovered.pack.name + ' →';
      tip.style.left = ((tmp.x + 1) / 2 * r.width + r.left - hr.left) + 'px';
      tip.style.top = ((1 - tmp.y) / 2 * r.height + r.top - hr.top) + 'px';
      tip.hidden = false;
    } else tip.hidden = true;
  }

  let running = false;
  function loop() {
    if (running || reduceMotion) return;
    running = true;
    const step = now => {
      if (!visible || document.hidden) { running = false; return; }
      const dt = Math.min(0.05, (now - last) / 1000);
      last = now;
      render(dt);
      requestAnimationFrame(step);
    };
    requestAnimationFrame(step);
  }

  hero.classList.add('gl-on');
  if (hint) hint.hidden = false;
  render(0);
  loop();
}

/* =====================================================================
   Building one pack
   ===================================================================== */

/** Columns × rows of bottles for a pack size (e.g. 12 -> 4 × 3, 6 -> 3 × 2). */
function grid(qty) {
  const known = { 6: [3, 2], 8: [4, 2], 9: [3, 3], 10: [5, 2], 12: [4, 3], 15: [5, 3], 16: [4, 4], 18: [6, 3], 20: [5, 4], 24: [6, 4] };
  if (known[qty]) return known[qty];
  const rows = Math.max(1, Math.round(Math.sqrt(qty * 0.6)));
  return [Math.ceil(qty / rows), rows];
}

/** Bottle radius and height (scene units) from its size in ml. */
function bottleSize(ml) {
  if (ml <= 350) return [0.26, 1.55];
  if (ml <= 600) return [0.3, 1.95];
  if (ml <= 800) return [0.33, 2.2];
  return [0.42, 2.75];
}

const geoCache = new Map();
function bottleGeometry(r, h) {
  const key = r + ':' + h;
  if (!geoCache.has(key)) {
    // Outline of half a bottle (radius, height), spun 360° by LatheGeometry. Includes a grip ring.
    const outline = [[0, 0], [0.82, 0], [0.96, 0.015], [1, 0.05], [1, 0.58], [0.93, 0.61], [1, 0.64], [1, 0.72],
      [0.96, 0.76], [0.8, 0.84], [0.55, 0.92], [0.44, 0.95], [0.44, 1], [0, 1]];
    geoCache.set(key, {
      bottle: new THREE.LatheGeometry(outline.map(([x, y]) => new THREE.Vector2(x * r, y * h)), 28),
      cap: new THREE.CylinderGeometry(r * 0.47, r * 0.47, h * 0.075, 22),
    });
  }
  return geoCache.get(key);
}

function buildPack(pack, look) {
  const [cols, rows] = grid(pack.qty);
  const [r, h] = bottleSize(pack.ml);
  const sp = r * 2.06;
  const W = cols * sp, D = rows * sp;
  const { bottle, cap } = bottleGeometry(r, h);
  const group = new THREE.Group();
  const inner = new THREE.Group();
  group.add(inner);

  const bottleMat = new THREE.MeshPhysicalMaterial({
    color: look.tint, transparent: true, opacity: 0.5, roughness: 0.05, metalness: 0.1,
    clearcoat: 1, clearcoatRoughness: 0.05, envMapIntensity: 0.55, depthWrite: false,
    specularIntensity: 0.6,
  });
  const capMat = new THREE.MeshStandardMaterial({ color: look.cap, roughness: 0.35, metalness: 0.05 });
  const bottles = new THREE.InstancedMesh(bottle, bottleMat, cols * rows);
  const caps = new THREE.InstancedMesh(cap, capMat, cols * rows);
  const m = new THREE.Matrix4();
  let i = 0;
  for (let c = 0; c < cols; c++) {
    for (let z = 0; z < rows; z++) {
      const x = (c - (cols - 1) / 2) * sp, zz = (z - (rows - 1) / 2) * sp;
      m.makeTranslation(x, 0, zz); bottles.setMatrixAt(i, m);
      m.makeTranslation(x, h * 1.035, zz); caps.setMatrixAt(i, m);
      i++;
    }
  }
  bottles.renderOrder = 2;
  inner.add(bottles, caps);

  // Label band all the way round (front/back show the brand, the ends show the pack size).
  const bandH = h * 0.3, bandY = h * 0.4;
  const front = labelTexture(pack, look, W / bandH, 'front');
  const end = labelTexture(pack, look, D / bandH, 'end');
  const mat = tex => new THREE.MeshStandardMaterial({ map: tex, roughness: 0.4, metalness: 0, envMapIntensity: 0.8 });
  const none = new THREE.MeshBasicMaterial({ visible: false });
  const band = new THREE.Mesh(new THREE.BoxGeometry(W + 0.03, bandH, D + 0.03), [mat(end), mat(end), none, none, mat(front), mat(front)]);
  band.position.y = bandY;
  inner.add(band);

  // Shrink-wrap film: a faint glossy box, open at the top so the necks and caps show.
  const filmMat = new THREE.MeshPhysicalMaterial({ color: 0xffffff, transparent: true, opacity: 0.07, roughness: 0.1, clearcoat: 1, depthWrite: false, side: THREE.DoubleSide });
  const film = new THREE.Mesh(new THREE.BoxGeometry(W + 0.07, h * 0.78, D + 0.07), [filmMat, filmMat, none, filmMat, filmMat, filmMat]);
  film.position.y = h * 0.39;
  film.renderOrder = 3;
  inner.add(film);

  // Centre the pack and scale it to a similar on-screen size whatever the pack.
  inner.position.y = -h * 0.55;
  group.scale.setScalar(2.2 / Math.max(W, h * 1.05));
  return group;
}

/** Paint a label for one side of the pack. ratio = width / height of that side of the band. */
function labelTexture(pack, look, ratio, side) {
  const H = 256, W = Math.max(256, Math.round(H * ratio));
  const c = document.createElement('canvas');
  c.width = W; c.height = H;
  const g = c.getContext('2d');
  g.fillStyle = look.band;
  g.fillRect(0, 0, W, H);
  const sizeText = pack.qty + ' × ' + (pack.ml >= 1000 ? (pack.ml / 1000) + ' L' : pack.ml + ' ml');

  if (side === 'end') {
    g.fillStyle = look.ink === '#1f2f8f' ? '#ffffff' : look.ink;
    g.textAlign = 'center'; g.textBaseline = 'middle';
    g.font = '400 ' + Math.round(H * 0.34) + 'px Anton, Impact, sans-serif';
    g.fillText(sizeText.toUpperCase(), W / 2, H * 0.44);
    g.font = '700 ' + Math.round(H * 0.1) + 'px "Inter Tight", Arial, sans-serif';
    g.fillText('BOTTLES', W / 2, H * 0.72);
    return finish(c);
  }

  const name = pack.name;
  if (look.style === 'heart') {
    // Big white heart with the brand name across it.
    g.fillStyle = look.paper;
    heart(g, W * 0.5, H * 0.08, H * 1.25);
    g.fillStyle = look.ink;
    g.textAlign = 'center'; g.textBaseline = 'middle';
    g.font = 'italic 800 ' + Math.round(H * 0.4) + 'px Georgia, "Times New Roman", serif';
    g.fillText(name, W * 0.5, H * 0.48);
    g.font = '700 ' + Math.round(H * 0.075) + 'px "Inter Tight", Arial, sans-serif';
    g.fillText(look.sub, W * 0.5, H * 0.74);
  } else if (look.style === 'serif') {
    // Dark label, gold emblem, spaced capitals.
    g.fillStyle = look.paper;
    g.beginPath(); g.arc(W * 0.5, H * 0.2, H * 0.1, 0, Math.PI * 2); g.fill();
    g.fillStyle = look.band;
    g.beginPath(); g.moveTo(W * 0.5 - H * 0.06, H * 0.15); g.lineTo(W * 0.5 + H * 0.06, H * 0.15); g.lineTo(W * 0.5, H * 0.27); g.fill();
    g.fillStyle = look.ink;
    g.textAlign = 'center'; g.textBaseline = 'middle';
    g.font = '600 ' + Math.round(H * 0.3) + 'px Georgia, "Times New Roman", serif';
    spaced(g, name.toUpperCase(), W * 0.5, H * 0.52, H * 0.03);
    g.font = '600 ' + Math.round(H * 0.08) + 'px "Inter Tight", Arial, sans-serif';
    spaced(g, look.sub, W * 0.5, H * 0.78, H * 0.012);
  } else if (look.style === 'cloud') {
    // Sky: yellow sun peeking behind a white cloud, lowercase "sky" over "water".
    g.fillStyle = '#ffc21a';
    g.beginPath(); g.arc(W * 0.3, H * 0.3, H * 0.17, 0, Math.PI * 2); g.fill();
    g.fillStyle = look.paper;
    [[0.42, 0.5, 0.26], [0.56, 0.38, 0.3], [0.68, 0.52, 0.24], [0.5, 0.64, 0.24], [0.62, 0.66, 0.22]]
      .forEach(([x, y, r]) => { g.beginPath(); g.arc(W * x, H * y, H * r, 0, Math.PI * 2); g.fill(); });
    g.fillStyle = look.ink;
    g.textAlign = 'center'; g.textBaseline = 'middle';
    g.font = 'italic 800 ' + Math.round(H * 0.36) + 'px "Inter Tight", Arial, sans-serif';
    g.fillText('sky', W * 0.55, H * 0.44);
    g.font = '600 ' + Math.round(H * 0.15) + 'px "Inter Tight", Arial, sans-serif';
    g.fillText('water', W * 0.55, H * 0.68);
    g.fillStyle = '#ffffff';
    g.font = '700 ' + Math.round(H * 0.06) + 'px "Inter Tight", Arial, sans-serif';
    g.fillText(look.sub, W * 0.5, H * 0.92);
  } else {
    // Clean label: stripe or wave accent, bold name.
    g.fillStyle = look.paper;
    if (look.style === 'stripe') g.fillRect(0, H * 0.82, W, H * 0.08);
    if (look.style === 'wave') {
      g.globalAlpha = 0.35;
      g.beginPath(); g.moveTo(0, H * 0.8);
      for (let x = 0; x <= W; x += 8) g.lineTo(x, H * 0.8 + Math.sin(x / 40) * H * 0.05);
      g.lineTo(W, H); g.lineTo(0, H); g.fill();
      g.globalAlpha = 1;
    }
    g.fillStyle = look.ink;
    g.textAlign = 'center'; g.textBaseline = 'middle';
    g.font = '400 ' + Math.round(H * 0.42) + 'px Anton, Impact, sans-serif';
    spaced(g, name.toUpperCase(), W * 0.5, H * 0.42, H * 0.02);
    g.font = '700 ' + Math.round(H * 0.075) + 'px "Inter Tight", Arial, sans-serif';
    g.fillText(look.sub, W * 0.5, H * 0.7);
  }
  // Pack size in the corner, like the real packs.
  g.fillStyle = (look.style === 'heart' || look.style === 'cloud') ? '#ffffff' : look.ink;
  g.textAlign = 'left'; g.textBaseline = 'top';
  g.font = '400 ' + Math.round(H * 0.13) + 'px Anton, Impact, sans-serif';
  g.fillText(sizeText.toUpperCase(), H * 0.08, H * 0.07);
  return finish(c);
}

function finish(c) {
  const t = new THREE.CanvasTexture(c);
  t.colorSpace = THREE.SRGBColorSpace;
  t.anisotropy = 8;
  return t;
}

/** A heart whose top centre is at (cx, top), size s tall. */
function heart(g, cx, top, s) {
  const w = s * 0.62;
  g.beginPath();
  g.moveTo(cx, top + s * 0.25);
  g.bezierCurveTo(cx - w * 0.1, top, cx - w, top - s * 0.02, cx - w, top + s * 0.32);
  g.bezierCurveTo(cx - w, top + s * 0.55, cx - w * 0.35, top + s * 0.7, cx, top + s * 0.86);
  g.bezierCurveTo(cx + w * 0.35, top + s * 0.7, cx + w, top + s * 0.55, cx + w, top + s * 0.32);
  g.bezierCurveTo(cx + w, top - s * 0.02, cx + w * 0.1, top, cx, top + s * 0.25);
  g.fill();
}

/** Draw text centred at (x, y) with extra letter spacing. */
function spaced(g, text, x, y, gap) {
  const widths = [...text].map(ch => g.measureText(ch).width);
  const total = widths.reduce((a, b) => a + b, 0) + gap * (text.length - 1);
  let cx = x - total / 2;
  const align = g.textAlign;
  g.textAlign = 'left';
  [...text].forEach((ch, i) => { g.fillText(ch, cx, y); cx += widths[i] + gap; });
  g.textAlign = align;
}

/** A soft "photo studio" for reflections on the plastic: a bright room with a few light panels. */
function studioEnvironment(renderer) {
  const env = new THREE.Scene();
  env.background = new THREE.Color(0xe9edf2);
  const panel = (w, h, x, y, z, ry, intensity) => {
    const mesh = new THREE.Mesh(new THREE.PlaneGeometry(w, h), new THREE.MeshBasicMaterial({ color: new THREE.Color(intensity, intensity, intensity), side: THREE.DoubleSide }));
    mesh.position.set(x, y, z); mesh.rotation.y = ry; mesh.lookAt(0, 0, 0);
    env.add(mesh);
  };
  panel(8, 4, 0, 6, 4, 0, 4);
  panel(3, 6, -7, 1, 2, 0, 2.5);
  panel(3, 6, 7, 1, -2, 0, 2);
  panel(10, 2, 0, -5, -4, 0, 0.6);
  const pmrem = new THREE.PMREMGenerator(renderer);
  const tex = pmrem.fromScene(env, 0.04).texture;
  pmrem.dispose();
  return tex;
}
