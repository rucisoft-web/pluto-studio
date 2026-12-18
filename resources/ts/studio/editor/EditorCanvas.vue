<script setup lang="ts">
import { computed, nextTick, reactive, ref } from 'vue';
import type { Comp, Resolver } from '@/types';
import Stage from '@/renderer/Stage.vue';
import PageView from '@/renderer/PageView.vue';
import { provideRender } from '@/renderer/context';
import { ed, page, mutate, pushHistory, markDirty, selectComp, makeComp, addComp } from './store';

const props = defineProps<{ resolve: Resolver }>();
const emit = defineEmits(['edit-text', 'drop-files']);
provideRender({ mode: 'edit', resolve: props.resolve, state: reactive({ teacher: false, toggled: {}, revealAll: 0, resetAll: 0 }), nav: () => {}, notify: () => {}, record: () => {} });

const stageRef = ref<InstanceType<typeof Stage> | null>(null);
const area = ref<HTMLElement | null>(null);
const scale = computed(() => (ed.zoom || (stageRef.value?.scale as unknown as number) || 0.5));
const GRID = 20;

const guides = ref<{ x: number[]; y: number[] }>({ x: [], y: [] });
const marquee = ref<{ x: number; y: number; w: number; h: number } | null>(null);
const penPath = ref<{ x: number; y: number }[]>([]);
const editing = ref<string | null>(null);

type Drag = { kind: 'move' | 'resize' | 'rotate' | 'marquee' | 'pen'; handle?: string; sx: number; sy: number; orig: Record<string, { x: number; y: number; w: number; h: number; rot: number }>; moved: boolean; additive?: boolean };
let drag: Drag | null = null;
const pointers = new Map<number, { x: number; y: number }>();
let pinch: { d0: number; orig: { x: number; y: number; w: number; h: number } } | null = null;

function toStage(clientX: number, clientY: number) {
  const el = area.value?.querySelector('.pl-stage') as HTMLElement | null;
  if (!el) return { x: 0, y: 0 };
  const r = el.getBoundingClientRect();
  return { x: (clientX - r.left) / scale.value, y: (clientY - r.top) / scale.value };
}
defineExpose({ toStage, area });

const comps = computed(() => page.value?.components || []);
const selBox = computed(() => {
  const s = comps.value.filter((c) => ed.sel.includes(c.id));
  if (!s.length) return null;
  const x = Math.min(...s.map((c) => c.x)), y = Math.min(...s.map((c) => c.y));
  return { x, y, w: Math.max(...s.map((c) => c.x + c.w)) - x, h: Math.max(...s.map((c) => c.y + c.h)) - y, one: s.length === 1 ? s[0] : null };
});

function snapVal(v: number) { return ed.snap ? Math.round(v / GRID) * GRID : Math.round(v); }

/** Snap tepi/tengah ke kanvas & objek lain, dengan garis bantu. */
function smartSnap(box: { x: number; y: number; w: number; h: number }) {
  const gx: number[] = [], gy: number[] = [];
  const xs = [0, 960, 1920, 96, 1824], ys = [0, 540, 1080, 54, 1026];
  for (const c of comps.value) if (!ed.sel.includes(c.id)) { xs.push(c.x, c.x + c.w / 2, c.x + c.w); ys.push(c.y, c.y + c.h / 2, c.y + c.h); }
  const th = 10 / Math.max(scale.value, 0.3);
  let bx = box.x, by = box.y, sx = false, sy = false;
  for (const cand of [[0, box.x], [box.w / 2, box.x + box.w / 2], [box.w, box.x + box.w]] as const) {
    for (const t of xs) if (!sx && Math.abs(cand[1] - t) < th) { bx = t - cand[0]; gx.push(t); sx = true; }
  }
  for (const cand of [[0, box.y], [box.h / 2, box.y + box.h / 2], [box.h, box.y + box.h]] as const) {
    for (const t of ys) if (!sy && Math.abs(cand[1] - t) < th) { by = t - cand[0]; gy.push(t); sy = true; }
  }
  guides.value = { x: gx, y: gy };
  return { x: sx ? Math.round(bx) : snapVal(box.x), y: sy ? Math.round(by) : snapVal(box.y) };
}

function beginOrig() {
  const o: Drag['orig'] = {};
  comps.value.filter((c) => ed.sel.includes(c.id)).forEach((c) => (o[c.id] = { x: c.x, y: c.y, w: c.w, h: c.h, rot: c.rot }));
  return o;
}

function onCompDown(e: PointerEvent, c: Comp) {
  if (ed.readonly) { selectComp(c.id); return; }
  if (ed.tool === 'pen') return;
  e.stopPropagation();
  pointers.set(e.pointerId, { x: e.clientX, y: e.clientY });
  if (pointers.size === 2) { startPinch(); return; }
  if (!ed.sel.includes(c.id) || e.shiftKey || e.ctrlKey || e.metaKey) selectComp(c.id, e.shiftKey || e.ctrlKey || e.metaKey);
  (e.currentTarget as Element).setPointerCapture(e.pointerId);
  drag = { kind: 'move', sx: e.clientX, sy: e.clientY, orig: beginOrig(), moved: false };
}

function onHandleDown(e: PointerEvent, handle: string) {
  e.stopPropagation();
  (e.currentTarget as Element).setPointerCapture(e.pointerId);
  drag = { kind: handle === 'rot' ? 'rotate' : 'resize', handle, sx: e.clientX, sy: e.clientY, orig: beginOrig(), moved: false };
}

function onBgDown(e: PointerEvent) {
  pointers.set(e.pointerId, { x: e.clientX, y: e.clientY });
  if (pointers.size === 2) { startPinch(); return; }
  (e.currentTarget as Element).setPointerCapture(e.pointerId);
  const p = toStage(e.clientX, e.clientY);
  if (ed.tool === 'pen' && !ed.readonly) {
    drag = { kind: 'pen', sx: e.clientX, sy: e.clientY, orig: {}, moved: false };
    penPath.value = [p];
    return;
  }
  if (!e.shiftKey) ed.sel = [];
  drag = { kind: 'marquee', sx: e.clientX, sy: e.clientY, orig: {}, moved: false, additive: e.shiftKey };
  marquee.value = { x: p.x, y: p.y, w: 0, h: 0 };
}

function startPinch() {
  drag = null;
  const c = comps.value.find((x) => ed.sel.includes(x.id) && !x.locked);
  if (!c || ed.sel.length !== 1) return;
  const [a, b] = [...pointers.values()];
  pushHistory(page.value!);
  pinch = { d0: Math.hypot(a.x - b.x, a.y - b.y), orig: { x: c.x, y: c.y, w: c.w, h: c.h } };
}

function onMove(e: PointerEvent) {
  if (pointers.has(e.pointerId)) pointers.set(e.pointerId, { x: e.clientX, y: e.clientY });
  if (pinch && pointers.size === 2) {
    const [a, b] = [...pointers.values()];
    const k = Math.max(0.2, Math.min(5, Math.hypot(a.x - b.x, a.y - b.y) / pinch.d0));
    const c = comps.value.find((x) => ed.sel.includes(x.id));
    if (c) {
      const o = pinch.orig;
      c.w = Math.round(o.w * k); c.h = Math.round(o.h * k);
      c.x = Math.round(o.x + o.w / 2 - c.w / 2); c.y = Math.round(o.y + o.h / 2 - c.h / 2);
      markDirty(page.value!);
    }
    return;
  }
  if (!drag) return;
  const dx = (e.clientX - drag.sx) / scale.value, dy = (e.clientY - drag.sy) / scale.value;
  if (!drag.moved && Math.abs(dx) + Math.abs(dy) < 3) return;
  if (!drag.moved && (drag.kind === 'move' || drag.kind === 'resize' || drag.kind === 'rotate')) pushHistory(page.value!);
  drag.moved = true;
  const p = page.value!;
  if (drag.kind === 'move') {
    const ids = Object.keys(drag.orig).filter((id) => !p.components.find((c) => c.id === id)?.locked);
    if (!ids.length) return;
    const o0 = drag.orig;
    const bx = Math.min(...ids.map((i) => o0[i].x)), by = Math.min(...ids.map((i) => o0[i].y));
    const bw = Math.max(...ids.map((i) => o0[i].x + o0[i].w)) - bx, bh = Math.max(...ids.map((i) => o0[i].y + o0[i].h)) - by;
    const s = e.altKey ? { x: Math.round(bx + dx), y: Math.round(by + dy) } : smartSnap({ x: bx + dx, y: by + dy, w: bw, h: bh });
    for (const id of ids) {
      const c = p.components.find((x) => x.id === id)!;
      c.x = o0[id].x + (s.x - bx);
      c.y = o0[id].y + (s.y - by);
    }
    markDirty(p);
  } else if (drag.kind === 'resize') {
    const c = selBox.value?.one;
    if (!c || c.locked) return;
    const o = drag.orig[c.id], h = drag.handle!;
    let { x, y, w, h: hh } = o;
    if (h.includes('e')) w = o.w + dx;
    if (h.includes('s')) hh = o.h + dy;
    if (h.includes('w')) { w = o.w - dx; x = o.x + dx; }
    if (h.includes('n')) { hh = o.h - dy; y = o.y + dy; }
    const keep = e.shiftKey || ['image', 'video'].includes(c.type) && h.length === 2;
    if (keep && h.length === 2) { const r = o.w / o.h; if (w / hh > r) w = hh * r; else hh = w / r; if (h.includes('w')) x = o.x + o.w - w; if (h.includes('n')) y = o.y + o.h - hh; }
    c.w = Math.max(20, ed.snap && !keep ? snapVal(w) : Math.round(w));
    c.h = Math.max(20, ed.snap && !keep ? snapVal(hh) : Math.round(hh));
    c.x = Math.round(x); c.y = Math.round(y);
    markDirty(p);
  } else if (drag.kind === 'rotate') {
    const c = selBox.value?.one;
    if (!c || c.locked) return;
    const m = toStage(e.clientX, e.clientY);
    let a = (Math.atan2(m.y - (c.y + c.h / 2), m.x - (c.x + c.w / 2)) * 180) / Math.PI + 90;
    if (!e.altKey) a = Math.round(a / 15) * 15;
    c.rot = Math.round(((a % 360) + 360) % 360);
    markDirty(p);
  } else if (drag.kind === 'marquee' && marquee.value) {
    const a = toStage(drag.sx, drag.sy), b = toStage(e.clientX, e.clientY);
    marquee.value = { x: Math.min(a.x, b.x), y: Math.min(a.y, b.y), w: Math.abs(a.x - b.x), h: Math.abs(a.y - b.y) };
  } else if (drag.kind === 'pen') {
    penPath.value.push(toStage(e.clientX, e.clientY));
  }
}

function onUp(e: PointerEvent) {
  pointers.delete(e.pointerId);
  if (pinch) { if (pointers.size < 2) pinch = null; return; }
  guides.value = { x: [], y: [] };
  if (!drag) return;
  if (drag.kind === 'marquee' && marquee.value) {
    const m = marquee.value;
    if (m.w > 5 || m.h > 5) {
      const hit = comps.value.filter((c) => c.x < m.x + m.w && c.x + c.w > m.x && c.y < m.y + m.h && c.y + c.h > m.y).map((c) => c.id);
      ed.sel = drag.additive ? [...new Set([...ed.sel, ...hit])] : hit;
    }
    marquee.value = null;
  }
  if (drag.kind === 'pen' && penPath.value.length > 1) finishPen();
  drag = null;
}

function finishPen() {
  const pts = penPath.value;
  penPath.value = [];
  const pad = ed.pen.width;
  const minX = Math.min(...pts.map((p) => p.x)) - pad, minY = Math.min(...pts.map((p) => p.y)) - pad;
  const maxX = Math.max(...pts.map((p) => p.x)) + pad, maxY = Math.max(...pts.map((p) => p.y)) + pad;
  const w = Math.max(10, maxX - minX), h = Math.max(10, maxY - minY);
  const d = 'M' + pts.map((p) => (p.x - minX).toFixed(1) + ' ' + (p.y - minY).toFixed(1)).join(' L');
  const c = makeComp('drawing', { x: Math.round(minX), y: Math.round(minY), w: Math.round(w), h: Math.round(h) }, { paths: [{ d, color: ed.pen.color, width: ed.pen.width }], vw: Math.round(w), vh: Math.round(h) });
  addComp(c);
  ed.sel = [];
}

function onDbl(c: Comp) {
  if (ed.readonly || c.locked) return;
  if (['text', 'card', 'button', 'tts', 'hotspot', 'shape'].includes(c.type)) {
    editing.value = c.id;
    nextTick(() => (area.value?.querySelector('.ed-inline textarea') as HTMLTextAreaElement | null)?.focus());
  } else emit('edit-text', c);
}
const editComp = computed(() => comps.value.find((c) => c.id === editing.value) || null);
const editKey = computed(() => (editComp.value ? ({ text: 'text', card: 'body', button: 'label', tts: 'text', hotspot: 'reveal', shape: 'label' } as Record<string, string>)[editComp.value.type] : 'text'));
function editInput(v: string) {
  if (!editComp.value) return;
  mutate(() => (editComp.value!.props[editKey.value] = v), { history: false });
}
function startInlineEdit() { if (editComp.value) pushHistory(page.value!); }

function onDragOver(e: DragEvent) { if (e.dataTransfer?.types.includes('Files')) e.preventDefault(); }
function onDrop(e: DragEvent) {
  if (!e.dataTransfer?.files?.length) return;
  e.preventDefault();
  emit('drop-files', Array.from(e.dataTransfer.files), toStage(e.clientX, e.clientY));
}

const HANDLES = ['nw', 'n', 'ne', 'e', 'se', 's', 'sw', 'w'];
const hpos = (h: string, b: { w: number; h: number }) => ({ left: (h.includes('w') ? 0 : h.includes('e') ? b.w : b.w / 2) + 'px', top: (h.includes('n') ? 0 : h.includes('s') ? b.h : b.h / 2) + 'px' });
const hs = computed(() => (ed.ifp ? 34 : 18) / scale.value);
const pen = computed(() => (penPath.value.length ? 'M' + penPath.value.map((p) => p.x.toFixed(1) + ' ' + p.y.toFixed(1)).join(' L') : ''));
</script>

<template>
  <div ref="area" class="ed-canvas" :class="{ pen: ed.tool === 'pen' }" @pointermove="onMove" @pointerup="onUp" @pointercancel="onUp" @dragover="onDragOver" @drop="onDrop">
    <Stage v-if="page" ref="stageRef" :zoom="ed.zoom || null">
      <PageView :page="page" />
      <div class="ed-overlay" @pointerdown="onBgDown">
        <div v-if="ed.grid" class="ed-grid" />
        <div v-if="ed.safe" class="ed-safe" title="Zona aman tepi IFP (5%)" />
        <div v-for="c in comps" :key="c.id" class="ed-hit" :class="{ locked: c.locked, hiddenc: c.hidden, sel: ed.sel.includes(c.id) }"
          :style="{ left: c.x + 'px', top: c.y + 'px', width: c.w + 'px', height: c.h + 'px', transform: c.rot ? `rotate(${c.rot}deg)` : undefined, outlineWidth: 2 / scale + 'px' }"
          @pointerdown="onCompDown($event, c)" @dblclick="onDbl(c)">
          <span v-if="c.locked" class="ed-lock" :style="{ fontSize: 22 / scale + 'px' }">🔒</span>
        </div>
        <template v-if="selBox && !ed.readonly">
          <div class="ed-selbox" :style="{ left: selBox.x + 'px', top: selBox.y + 'px', width: selBox.w + 'px', height: selBox.h + 'px', transform: selBox.one?.rot ? `rotate(${selBox.one.rot}deg)` : undefined, borderWidth: 2 / scale + 'px' }">
            <template v-if="selBox.one && !selBox.one.locked">
              <div v-for="h in HANDLES" :key="h" class="ed-handle" :class="'h-' + h" :style="{ ...hpos(h, selBox), width: hs + 'px', height: hs + 'px', borderWidth: 2 / scale + 'px' }" @pointerdown="onHandleDown($event, h)" />
              <div class="ed-rot" :style="{ left: selBox.w / 2 + 'px', top: -60 / scale + 'px', width: hs + 'px', height: hs + 'px' }" title="Putar" @pointerdown="onHandleDown($event, 'rot')">⟳</div>
              <div class="ed-dim" :style="{ fontSize: 14 / scale + 'px', top: selBox.h + 8 / scale + 'px' }">{{ Math.round(selBox.w) }} × {{ Math.round(selBox.h) }}<template v-if="selBox.one.rot"> · {{ selBox.one.rot }}°</template></div>
            </template>
          </div>
        </template>
        <div v-for="x in guides.x" :key="'gx' + x" class="ed-guide v" :style="{ left: x + 'px', width: 2 / scale + 'px' }" />
        <div v-for="y in guides.y" :key="'gy' + y" class="ed-guide h" :style="{ top: y + 'px', height: 2 / scale + 'px' }" />
        <div v-if="marquee" class="ed-marquee" :style="{ left: marquee.x + 'px', top: marquee.y + 'px', width: marquee.w + 'px', height: marquee.h + 'px' }" />
        <svg v-if="pen" class="ed-penlive" viewBox="0 0 1920 1080"><path :d="pen" :stroke="ed.pen.color" :stroke-width="ed.pen.width" fill="none" stroke-linecap="round" stroke-linejoin="round" /></svg>
        <div v-if="editComp" class="ed-inline" :style="{ left: editComp.x + 'px', top: editComp.y + 'px', width: Math.max(editComp.w, 300) + 'px', height: Math.max(editComp.h, 120) + 'px' }" @pointerdown.stop>
          <textarea :value="editComp.props[editKey]" :style="{ fontSize: (editComp.props.fontSize || 36) + 'px' }" @focus="startInlineEdit" @input="editInput(($event.target as HTMLTextAreaElement).value)" @blur="editing = null" @keydown.esc="editing = null" />
        </div>
      </div>
    </Stage>
  </div>
</template>
