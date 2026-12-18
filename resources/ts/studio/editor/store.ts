import { computed, reactive } from 'vue';
import type { Comp, CompType, PageData } from '@/types';
import { ApiError, post, put, del } from '@/api';
import { uid } from '@/renderer/util';

export interface Conflict { page: PageData; server: PageData; by: string | null; message: string }

export const ed = reactive({
  projectId: 0,
  pages: [] as PageData[],
  cur: 0,
  sel: [] as string[],
  zoom: 0 as number, // 0 = pas layar
  grid: true,
  snap: true,
  safe: true,
  ifp: false,
  tool: 'select' as 'select' | 'pen',
  pen: { color: '#E23D3D', width: 8 },
  dirty: {} as Record<string, boolean>,
  saving: false,
  lastSaved: null as Date | null,
  error: '' as string,
  conflict: null as Conflict | null,
  clipboard: [] as Comp[],
  undo: {} as Record<string, string[]>,
  redo: {} as Record<string, string[]>,
  readonly: false,
  objectives: [] as { id: number; code: string | null; text: string }[],
});

export const page = computed<PageData | undefined>(() => ed.pages[ed.cur]);
export const selected = computed<Comp[]>(() => (page.value ? page.value.components.filter((c) => ed.sel.includes(c.id)) : []));
export const one = computed<Comp | null>(() => (selected.value.length === 1 ? selected.value[0] : null));
export const anyDirty = computed(() => Object.values(ed.dirty).some(Boolean));

let saveTimer: number | undefined;

function snapshot(p: PageData): string {
  return JSON.stringify({ components: p.components, background: p.background, title: p.title, kind: p.kind, teacher_notes: p.teacher_notes, transition: p.transition, objective_ids: p.objective_ids, duration_minutes: p.duration_minutes });
}

/** Catat langkah untuk undo, lalu terapkan perubahan. */
export function mutate(fn: (p: PageData) => void, opts: { history?: boolean } = {}) {
  const p = page.value;
  if (!p || ed.readonly) return;
  if (opts.history !== false) pushHistory(p);
  fn(p);
  markDirty(p);
}

export function pushHistory(p: PageData) {
  const st = (ed.undo[p.uid] ||= []);
  st.push(snapshot(p));
  if (st.length > 80) st.shift();
  ed.redo[p.uid] = [];
}

export function markDirty(p: PageData) {
  ed.dirty[p.uid] = true;
  clearTimeout(saveTimer);
  saveTimer = window.setTimeout(saveAll, 1500);
}

function restore(p: PageData, s: string) {
  Object.assign(p, JSON.parse(s));
  markDirty(p);
}
export function undo() {
  const p = page.value; if (!p) return;
  const st = ed.undo[p.uid]; if (!st?.length) return;
  (ed.redo[p.uid] ||= []).push(snapshot(p));
  restore(p, st.pop()!);
  ed.sel = ed.sel.filter((id) => p.components.some((c) => c.id === id));
}
export function redo() {
  const p = page.value; if (!p) return;
  const st = ed.redo[p.uid]; if (!st?.length) return;
  (ed.undo[p.uid] ||= []).push(snapshot(p));
  restore(p, st.pop()!);
}

export async function savePage(p: PageData, force = false) {
  if (!p.id) return;
  try {
    const body: any = { revision: p.revision, title: p.title, kind: p.kind, duration_minutes: p.duration_minutes, background: p.background, components: p.components, objective_ids: p.objective_ids, teacher_notes: p.teacher_notes, transition: p.transition };
    if (force && ed.conflict) body.revision = ed.conflict.server.revision;
    const r = await put<{ page: PageData }>(`projects/${ed.projectId}/pages/${p.id}`, body);
    p.revision = r.page.revision;
    p.updated_at = r.page.updated_at;
    ed.dirty[p.uid] = false;
    ed.error = '';
  } catch (e) {
    if (e instanceof ApiError && e.status === 409) {
      ed.conflict = { page: p, server: e.data.server_page, by: e.data.updated_by, message: e.message };
    } else {
      ed.error = (e as Error).message;
    }
    throw e;
  }
}

export async function saveAll() {
  clearTimeout(saveTimer);
  if (ed.saving || ed.conflict || ed.readonly) return;
  const todo = ed.pages.filter((p) => ed.dirty[p.uid]);
  if (!todo.length) return;
  ed.saving = true;
  try {
    for (const p of todo) await savePage(p);
    ed.lastSaved = new Date();
  } catch { /* status ditampilkan */ } finally {
    ed.saving = false;
  }
}

export async function resolveConflict(choice: 'server' | 'mine') {
  const c = ed.conflict; if (!c) return;
  if (choice === 'server') {
    Object.assign(c.page, c.server);
    ed.dirty[c.page.uid] = false;
    ed.conflict = null;
  } else {
    try { await savePage(c.page, true); ed.conflict = null; } catch { /* */ }
  }
}

// ---------- Komponen baru
const BASE: Record<CompType, { w: number; h: number; name: string; props: Record<string, any> }> = {
  text: { w: 900, h: 160, name: 'Teks', props: { text: 'Ketik teks di sini', fontSize: 44, color: '#13254B', bold: false, italic: false, underline: false, align: 'left', valign: 'top', bg: '', font: 'sans', lineHeight: 1.3, speak: false, padding: 16, radius: 0 } },
  image: { w: 640, h: 420, name: 'Gambar', props: { asset: null, alt: '', fit: 'contain', radius: 0, crop: { l: 0, t: 0, r: 0, b: 0 } } },
  shape: { w: 360, h: 360, name: 'Bentuk', props: { shape: 'rect', fill: '#14A39A', stroke: '#13254B', strokeWidth: 0, radius: 24, label: '', labelColor: '#FFFFFF', labelSize: 44 } },
  arrow: { w: 400, h: 80, name: 'Panah', props: { color: '#13254B', width: 12, head: 'end', dash: false } },
  line: { w: 500, h: 30, name: 'Garis', props: { color: '#13254B', width: 8, dash: false } },
  table: { w: 900, h: 360, name: 'Tabel', props: { rows: [['Kolom 1', 'Kolom 2', 'Kolom 3'], ['', '', ''], ['', '', '']], header: true, fontSize: 32, color: '#13254B', border: '#9DB0CF', headBg: '#13254B' } },
  card: { w: 520, h: 360, name: 'Kartu', props: { title: 'Judul kartu', body: 'Isi kartu', bg: '#FFF4D6', color: '#13254B', fontSize: 34, flip: false, back: 'Sisi belakang', backBg: '#13254B', radius: 24 } },
  hotspot: { w: 140, h: 140, name: 'Hotspot', props: { label: '?', reveal: 'Penjelasan yang muncul saat disentuh.', color: 'rgba(255,212,94,.55)', border: '#E2A021', speak: true, popSide: 'bottom' } },
  button: { w: 320, h: 110, name: 'Tombol', props: { label: 'Lanjut ▶', action: 'next', target: '', bg: '#1769C2', color: '#FFFFFF', fontSize: 36, radius: 20, speakText: '' } },
  audio: { w: 620, h: 140, name: 'Audio', props: { asset: null, label: 'Dengarkan', autoplay: false, transcript: '', bg: '#EAF2FF', color: '#13254B' } },
  video: { w: 1120, h: 630, name: 'Video', props: { asset: null, poster: null, label: 'Video', cues: [], transcript: '' } },
  tts: { w: 420, h: 110, name: 'Bacakan', props: { text: 'Teks yang akan dibacakan.', label: '🔊 Bacakan', rate: 0.95, pitch: 1, bg: '#14A39A', color: '#FFFFFF', fontSize: 34, radius: 20 } },
  whiteboard: { w: 1500, h: 700, name: 'Papan tulis', props: { bg: '#FFFFFF', colors: ['#13254B', '#E23D3D', '#1769C2', '#14A39A', '#E2A021'], width: 8 } },
  drawing: { w: 100, h: 100, name: 'Coretan', props: { paths: [], vw: 100, vh: 100 } },
  activity: { w: 1600, h: 700, name: 'Aktivitas', props: {} },
};

export const ACTIVITY_DEFAULTS: Record<string, Record<string, any>> = {
  quiz: { template: 'quiz', instruction: 'Pilih jawaban yang benar.', questions: [{ kind: 'pilihan', prompt: 'Pertanyaan?', options: ['Pilihan A', 'Pilihan B', 'Pilihan C'], answer: 0, explanation: '' }], shuffle: false },
  dragdrop: { template: 'dragdrop', instruction: 'Seret setiap objek ke kelompok yang tepat.', targets: [{ id: 't1', label: 'Kelompok 1', color: '#1769C2' }, { id: 't2', label: 'Kelompok 2', color: '#14A39A' }], items: [{ id: 'i1', label: 'Objek 1', target: 't1' }, { id: 'i2', label: 'Objek 2', target: 't2' }] },
  match: { template: 'match', instruction: 'Pasangkan kartu kiri dengan kartu kanan.', pairs: [{ left: 'Kiri 1', right: 'Kanan 1' }, { left: 'Kiri 2', right: 'Kanan 2' }, { left: 'Kiri 3', right: 'Kanan 3' }], shuffle: true, timeLimit: 0 },
  sequence: { template: 'sequence', instruction: 'Urutkan kartu berikut dengan benar.', items: ['Langkah pertama', 'Langkah kedua', 'Langkah ketiga'] },
  label: { template: 'label', instruction: 'Tempelkan label pada titik yang tepat.', image: null, alt: '', points: [{ id: 'p1', x: 30, y: 40, answer: 'Label 1' }, { id: 'p2', x: 65, y: 55, answer: 'Label 2' }], distractors: [] },
  fraction: { template: 'fraction', instruction: 'Warnai bagian untuk membentuk pecahan.', mode: 'circle', parts: 4, target: 1, color: '#FFD45E', showTarget: true },
  simulation: { template: 'simulation', instruction: 'Geser nilai dan amati hasilnya.', variables: [{ name: 'p', label: 'Panjang', min: 1, max: 20, step: 1, value: 5, unit: 'cm' }, { name: 'l', label: 'Lebar', min: 1, max: 20, step: 1, value: 3, unit: 'cm' }], formula: 'p * l', outputLabel: 'Luas', outputUnit: 'cm²', reflection: 'Apa yang terjadi pada luas jika panjang dijadikan dua kali?' },
  collab: { template: 'collab', instruction: 'Bermain bergiliran antar tim.', teams: ['Tim A', 'Tim B'], questions: [{ kind: 'benar_salah', prompt: 'Pernyataan?', options: ['Benar', 'Salah'], answer: true, explanation: '' }] },
};

export function makeComp(type: CompType, extraIn: Partial<Comp> = {}, props: Record<string, any> = {}): Comp {
  const b = BASE[type];
  const extra = Object.fromEntries(Object.entries(extraIn).filter(([, v]) => v !== undefined)) as Partial<Comp>;
  const w = extra.w ?? b.w, h = extra.h ?? b.h;
  return {
    id: uid(), type, name: b.name, x: Math.round((1920 - w) / 2), y: Math.round((1080 - h) / 2), w, h, rot: 0, opacity: 1, locked: false, hidden: false,
    group: null, shadow: false, anim: 'none', objectives: [],
    ...extra,
    props: JSON.parse(JSON.stringify({ ...b.props, ...props })),
  } as Comp;
}

export function addComp(c: Comp) {
  mutate((p) => p.components.push(c));
  ed.sel = [c.id];
}

export function removeSelected() {
  if (!ed.sel.length) return;
  mutate((p) => { p.components = p.components.filter((c) => !ed.sel.includes(c.id) || c.locked); });
  ed.sel = [];
}

export function copySel() { ed.clipboard = JSON.parse(JSON.stringify(selected.value)); }
export function paste(offset = 40) {
  if (!ed.clipboard.length) return;
  const map: Record<string, string> = {};
  const items = ed.clipboard.map((c) => {
    const n = JSON.parse(JSON.stringify(c)) as Comp;
    n.id = uid();
    if (n.group) n.group = map[n.group] ||= uid('g');
    n.x += offset; n.y += offset; n.locked = false;
    return n;
  });
  mutate((p) => p.components.push(...items));
  ed.sel = items.map((i) => i.id);
  ed.clipboard = items.map((i) => JSON.parse(JSON.stringify(i)));
}
export function duplicateSel() { copySel(); paste(); }

export function layer(dir: 'up' | 'down' | 'top' | 'bottom') {
  mutate((p) => {
    const ids = ed.sel;
    const arr = p.components;
    if (dir === 'top') p.components = [...arr.filter((c) => !ids.includes(c.id)), ...arr.filter((c) => ids.includes(c.id))];
    else if (dir === 'bottom') p.components = [...arr.filter((c) => ids.includes(c.id)), ...arr.filter((c) => !ids.includes(c.id))];
    else {
      const a = arr.slice();
      const order = dir === 'up' ? [...a.keys()].reverse() : [...a.keys()];
      for (const i of order) {
        if (!ids.includes(a[i].id)) continue;
        const j = dir === 'up' ? i + 1 : i - 1;
        if (j < 0 || j >= a.length || ids.includes(a[j].id)) continue;
        [a[i], a[j]] = [a[j], a[i]];
      }
      p.components = a;
    }
  });
}

export function align(how: 'left' | 'hcenter' | 'right' | 'top' | 'vcenter' | 'bottom') {
  const s = selected.value.filter((c) => !c.locked);
  if (!s.length) return;
  // satu objek → rata terhadap kanvas; beberapa → terhadap kotak gabungan
  const box = s.length === 1 ? { x: 0, y: 0, r: 1920, b: 1080 } : { x: Math.min(...s.map((c) => c.x)), y: Math.min(...s.map((c) => c.y)), r: Math.max(...s.map((c) => c.x + c.w)), b: Math.max(...s.map((c) => c.y + c.h)) };
  mutate(() => {
    for (const c of s) {
      if (how === 'left') c.x = box.x;
      if (how === 'right') c.x = box.r - c.w;
      if (how === 'hcenter') c.x = Math.round((box.x + box.r) / 2 - c.w / 2);
      if (how === 'top') c.y = box.y;
      if (how === 'bottom') c.y = box.b - c.h;
      if (how === 'vcenter') c.y = Math.round((box.y + box.b) / 2 - c.h / 2);
    }
  });
}

export function distribute(axis: 'h' | 'v') {
  const s = selected.value.filter((c) => !c.locked).slice().sort((a, b) => (axis === 'h' ? a.x - b.x : a.y - b.y));
  if (s.length < 3) return;
  mutate(() => {
    const first = s[0], last = s[s.length - 1];
    const total = s.reduce((t, c) => t + (axis === 'h' ? c.w : c.h), 0);
    const span = axis === 'h' ? last.x + last.w - first.x : last.y + last.h - first.y;
    const gap = (span - total) / (s.length - 1);
    let pos = axis === 'h' ? first.x : first.y;
    for (const c of s) {
      if (axis === 'h') { c.x = Math.round(pos); pos += c.w + gap; } else { c.y = Math.round(pos); pos += c.h + gap; }
    }
  });
}

export function group() {
  if (ed.sel.length < 2) return;
  const g = uid('g');
  mutate(() => selected.value.forEach((c) => (c.group = g)));
}
export function ungroup() {
  mutate(() => selected.value.forEach((c) => (c.group = null)));
}
export function toggleLock() {
  const lock = !selected.value.every((c) => c.locked);
  mutate(() => selected.value.forEach((c) => (c.locked = lock)));
}

/** Pilih objek (beserta anggota grupnya). */
export function selectComp(id: string, additive = false) {
  const p = page.value; if (!p) return;
  const c = p.components.find((x) => x.id === id);
  const ids = c?.group ? p.components.filter((x) => x.group === c.group).map((x) => x.id) : [id];
  if (additive) {
    const has = ids.every((i) => ed.sel.includes(i));
    ed.sel = has ? ed.sel.filter((i) => !ids.includes(i)) : [...new Set([...ed.sel, ...ids])];
  } else ed.sel = ids;
}

// ---------- Layar
export async function addPage(after?: number, data: Partial<PageData> = {}) {
  const r = await post<{ page: PageData }>(`projects/${ed.projectId}/pages`, { after, title: data.title || 'Layar baru', components: data.components || [], background: data.background, kind: data.kind, teacher_notes: data.teacher_notes });
  const i = after ? ed.pages.findIndex((p) => p.id === after) + 1 : ed.pages.length;
  ed.pages.splice(i, 0, r.page);
  ed.cur = i;
  ed.sel = [];
}
export async function duplicatePage(i: number) {
  await saveAll();
  const p = ed.pages[i];
  const r = await post<{ page: PageData }>(`projects/${ed.projectId}/pages/${p.id}/duplicate`);
  ed.pages.splice(i + 1, 0, r.page);
  ed.cur = i + 1;
}
export async function deletePage(i: number) {
  const p = ed.pages[i];
  await del(`projects/${ed.projectId}/pages/${p.id}`);
  ed.pages.splice(i, 1);
  ed.cur = Math.max(0, Math.min(ed.cur, ed.pages.length - 1));
  ed.sel = [];
}
export async function reorderPages(from: number, to: number) {
  if (from === to) return;
  await saveAll();
  const [m] = ed.pages.splice(from, 1);
  ed.pages.splice(to, 0, m);
  ed.cur = to;
  const r = await post<{ pages: PageData[] }>(`projects/${ed.projectId}/pages/reorder`, { order: ed.pages.map((p) => p.id) });
  r.pages.forEach((sp) => { const lp = ed.pages.find((p) => p.id === sp.id); if (lp) lp.revision = sp.revision; });
}
