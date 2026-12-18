<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { onBeforeRouteLeave, useRoute, useRouter } from 'vue-router';
import type { CompType, Finding, PageData } from '@/types';
import { get, post } from '@/api';
import { ed, page, selected, anyDirty, saveAll, undo, redo, addComp, makeComp, removeSelected, copySel, paste, duplicateSel, group, ungroup, toggleLock, layer, mutate, selectComp, addPage, duplicatePage, deletePage, reorderPages, resolveConflict, ACTIVITY_DEFAULTS } from './store';
import EditorCanvas from './EditorCanvas.vue';
import PropsPanel from './PropsPanel.vue';
import AiPanel from './AiPanel.vue';
import AssetLibrary from '../components/AssetLibrary.vue';
import Thumb from '../components/Thumb.vue';
import Findings from '../components/Findings.vue';
import PlayerShell from '@/renderer/PlayerShell.vue';
import { assetStore, loadAssets, resolveStudio, uploadAsset } from '../assets';
import { confirmBox, errMsg, toast } from '../ui';
import { SHAPES } from '@/renderer/shapes';
import { fmtDate } from '@/renderer/util';

const route = useRoute();
const router = useRouter();
const pid = Number(route.params.id);
const project = ref<any>(null);
const can = ref<any>({});
const tab = ref<'layar' | 'objek' | 'aset' | 'ai' | 'komentar'>('layar');
const preview = ref(false);
const showTouches = ref(true);
const validation = ref<any>(null);
const comments = ref<any[]>([]);
const newComment = ref('');
const canvas = ref<InstanceType<typeof EditorCanvas> | null>(null);
const menu = ref<string | null>(null);
const loading = ref(true);
const panelsHidden = ref(false);

async function load() {
  loading.value = true;
  try {
    const r = await get(`projects/${pid}`);
    project.value = r.project;
    can.value = r.can;
    ed.projectId = pid;
    ed.pages = r.pages;
    ed.objectives = r.objectives;
    ed.readonly = !r.can.edit;
    ed.cur = Math.min(Number(route.query.layar || 0), Math.max(0, r.pages.length - 1));
    ed.sel = []; ed.dirty = {}; ed.undo = {}; ed.redo = {}; ed.conflict = null;
    assetStore.loaded = false;
    await loadAssets(pid);
    loadComments();
  } catch (e) { toast(errMsg(e), 'err'); }
  loading.value = false;
}
async function loadComments() { comments.value = (await get(`projects/${pid}/comments`)).comments; }

// ---------- Palet: seret ke kanvas (jari/pena/mouse) atau sentuh untuk menambah
type PaletteItem = { type: CompType; label: string; icon: string; props?: Record<string, any>; w?: number; h?: number };
const BASIC: PaletteItem[] = [
  { type: 'text', label: 'Teks', icon: 'T' },
  { type: 'text', label: 'Judul', icon: 'H', props: { text: 'Judul', fontSize: 72, bold: true }, w: 1200, h: 130 },
  { type: 'image', label: 'Gambar', icon: '🖼️' },
  { type: 'audio', label: 'Audio', icon: '🎵' },
  { type: 'video', label: 'Video', icon: '🎬' },
  { type: 'tts', label: 'Bacakan', icon: '🔊' },
  { type: 'table', label: 'Tabel', icon: '▦' },
  { type: 'card', label: 'Kartu', icon: '🗂' },
  { type: 'hotspot', label: 'Hotspot', icon: '◎' },
  { type: 'button', label: 'Tombol', icon: '⏵' },
  { type: 'whiteboard', label: 'Papan tulis', icon: '✍️' },
];
const SHAPE_ITEMS: PaletteItem[] = [
  ...Object.entries(SHAPES).map(([k, n]) => ({ type: 'shape' as CompType, label: n, icon: '◆', props: { shape: k, radius: k === 'rect' ? 24 : 0 } })),
  { type: 'line', label: 'Garis', icon: '─' },
  { type: 'arrow', label: 'Panah', icon: '➜' },
  { type: 'arrow', label: 'Panah dua arah', icon: '⟷', props: { head: 'both' } },
];
const ACT_ITEMS: PaletteItem[] = [
  { type: 'activity', label: 'Kuis', icon: '❓', props: ACTIVITY_DEFAULTS.quiz },
  { type: 'activity', label: 'Seret-lepas', icon: '🖐', props: ACTIVITY_DEFAULTS.dragdrop },
  { type: 'activity', label: 'Pasangkan', icon: '🔗', props: ACTIVITY_DEFAULTS.match },
  { type: 'activity', label: 'Urutkan', icon: '🔢', props: ACTIVITY_DEFAULTS.sequence },
  { type: 'activity', label: 'Label gambar', icon: '📍', props: ACTIVITY_DEFAULTS.label },
  { type: 'activity', label: 'Pecahan', icon: '◔', props: ACTIVITY_DEFAULTS.fraction, w: 1400, h: 720 },
  { type: 'activity', label: 'Simulasi', icon: '🎚', props: ACTIVITY_DEFAULTS.simulation },
  { type: 'activity', label: 'Kolaborasi tim', icon: '👥', props: ACTIVITY_DEFAULTS.collab },
];

const ghost = ref<{ item: PaletteItem; x: number; y: number } | null>(null);
let pdStart: { x: number; y: number } | null = null;
function palDown(e: PointerEvent, item: PaletteItem) {
  if (ed.readonly) return;
  e.preventDefault();
  pdStart = { x: e.clientX, y: e.clientY };
  ghost.value = { item, x: e.clientX, y: e.clientY };
  window.addEventListener('pointermove', palMove);
  window.addEventListener('pointerup', palUp, { once: true });
}
function palMove(e: PointerEvent) { if (ghost.value) { ghost.value.x = e.clientX; ghost.value.y = e.clientY; } }
function palUp(e: PointerEvent) {
  window.removeEventListener('pointermove', palMove);
  const g = ghost.value;
  ghost.value = null;
  menu.value = null;
  if (!g || !page.value) return;
  const moved = pdStart && Math.hypot(e.clientX - pdStart.x, e.clientY - pdStart.y) > 8;
  const c = makeComp(g.item.type, { w: g.item.w, h: g.item.h }, JSON.parse(JSON.stringify(g.item.props || {})));
  c.name = g.item.label;
  const area = canvas.value?.area as HTMLElement | undefined;
  const r = area?.getBoundingClientRect();
  if (moved && r && e.clientX >= r.left && e.clientX <= r.right && e.clientY >= r.top && e.clientY <= r.bottom) {
    const pt = canvas.value!.toStage(e.clientX, e.clientY);
    c.x = Math.round(pt.x - c.w / 2); c.y = Math.round(pt.y - c.h / 2);
  } else if (moved) return;
  addComp(c);
  tab.value = tab.value === 'layar' ? 'layar' : tab.value;
}

async function onDropFiles(files: File[], at: { x: number; y: number }) {
  for (const f of files) {
    try {
      const r = await uploadAsset(pid, f);
      const a = r.asset;
      if (r.warning) toast(r.warning, 'info');
      if (a.kind === 'document') { toast('Dokumen ditambahkan ke pustaka. Gunakan di panel AI.'); continue; }
      const w = a.kind === 'image' && a.width && a.height ? Math.min(900, a.width) : undefined;
      const h = w && a.width && a.height ? Math.round((w * a.height) / a.width) : undefined;
      const c = makeComp(a.kind as CompType, { w, h }, { asset: 'asset:' + a.id, alt: a.alt_text || '', label: a.name });
      c.x = Math.round(at.x - c.w / 2); c.y = Math.round(at.y - c.h / 2);
      addComp(c);
    } catch (e) { toast(errMsg(e), 'err'); }
  }
}

// ---------- Validasi & pratinjau
async function runValidate() {
  await saveAll();
  validation.value = await get(`projects/${pid}/validate`);
}
function goFinding(f: Finding) {
  const i = ed.pages.findIndex((p) => p.uid === f.page_uid);
  if (i >= 0) { ed.cur = i; ed.sel = f.component_id ? [f.component_id] : []; }
  validation.value = null;
}
async function openPreview() { await saveAll(); preview.value = true; }

// ---------- Keyboard
function onKey(e: KeyboardEvent) {
  const t = e.target as HTMLElement;
  if (preview.value || ['INPUT', 'TEXTAREA', 'SELECT'].includes(t.tagName) || t.isContentEditable) return;
  const mod = e.ctrlKey || e.metaKey;
  const k = e.key.toLowerCase();
  if (mod && k === 'z' && !e.shiftKey) { e.preventDefault(); undo(); }
  else if (mod && (k === 'y' || (k === 'z' && e.shiftKey))) { e.preventDefault(); redo(); }
  else if (mod && k === 's') { e.preventDefault(); saveAll(); }
  else if (mod && k === 'c') copySel();
  else if (mod && k === 'v') paste();
  else if (mod && k === 'd') { e.preventDefault(); duplicateSel(); }
  else if (mod && k === 'g') { e.preventDefault(); e.shiftKey ? ungroup() : group(); }
  else if (mod && k === 'a') { e.preventDefault(); ed.sel = page.value?.components.map((c) => c.id) || []; }
  else if (k === 'delete' || k === 'backspace') { if (ed.sel.length) { e.preventDefault(); removeSelected(); } }
  else if (k === 'escape') { ed.sel = []; ed.tool = 'select'; }
  else if (k.startsWith('arrow') && ed.sel.length) {
    e.preventDefault();
    const d = e.shiftKey ? 20 : 1;
    mutate(() => selected.value.filter((c) => !c.locked).forEach((c) => {
      if (k === 'arrowleft') c.x -= d; if (k === 'arrowright') c.x += d; if (k === 'arrowup') c.y -= d; if (k === 'arrowdown') c.y += d;
    }));
  }
}
function beforeUnload(e: BeforeUnloadEvent) { if (anyDirty.value) { saveAll(); e.preventDefault(); e.returnValue = ''; } }
onMounted(() => { load(); window.addEventListener('keydown', onKey); window.addEventListener('beforeunload', beforeUnload); });
onBeforeUnmount(() => { window.removeEventListener('keydown', onKey); window.removeEventListener('beforeunload', beforeUnload); });
const autosave = window.setInterval(() => anyDirty.value && saveAll(), 10000);
onBeforeUnmount(() => clearInterval(autosave));
onBeforeRouteLeave(async () => {
  if (anyDirty.value) await saveAll();
  if (anyDirty.value) return await confirmBox('Perubahan belum tersimpan', 'Ada perubahan yang gagal disimpan. Tetap tinggalkan editor?', 'Tinggalkan', true);
  return true;
});

// ---------- Layar
const dragPage = ref<number | null>(null);
async function newPage() { try { await saveAll(); await addPage(ed.pages[ed.cur]?.id); } catch (e) { toast(errMsg(e), 'err'); } }
async function dupPage(i: number) { try { await duplicatePage(i); } catch (e) { toast(errMsg(e), 'err'); } }
async function rmPage(i: number) {
  if (!(await confirmBox('Hapus layar?', `Layar "${ed.pages[i].title}" akan dihapus.`, 'Hapus', true))) return;
  try { await deletePage(i); } catch (e) { toast(errMsg(e), 'err'); }
}
function onPagesCreated(pages: PageData[]) { ed.pages.push(...pages); ed.cur = ed.pages.length - pages.length; tab.value = 'layar'; }
async function movePage(i: number, d: number) { try { await reorderPages(i, i + d); } catch (e) { toast(errMsg(e), 'err'); } }
async function dropPage(to: number) { if (dragPage.value === null) return; const f = dragPage.value; dragPage.value = null; try { await reorderPages(f, to); } catch (e) { toast(errMsg(e), 'err'); } }

// ---------- Komentar
const pageComments = computed(() => comments.value.filter((c) => c.page_uid === page.value?.uid));
async function addComment() {
  if (!newComment.value.trim()) return;
  try {
    const r = await post(`projects/${pid}/comments`, { body: newComment.value, page_uid: page.value?.uid, component_id: ed.sel[0] || null });
    comments.value.unshift(r.comment);
    newComment.value = '';
  } catch (e) { toast(errMsg(e), 'err'); }
}
async function resolveComment(c: any) { const r = await post(`comments/${c.id}/resolve`, { resolved: !c.resolved }); Object.assign(c, r.comment); }

const saveLabel = computed(() => ed.readonly ? 'Hanya baca' : ed.conflict ? '⚠ Konflik' : ed.saving ? 'Menyimpan…' : anyDirty.value ? '● Belum tersimpan' : ed.error ? '⚠ Gagal menyimpan' : ed.lastSaved ? '✓ Tersimpan ' + ed.lastSaved.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' }) : '✓ Tersimpan');
const zoomPct = computed(() => (ed.zoom ? Math.round(ed.zoom * 100) + '%' : 'Pas'));
function zoomBy(d: number) { const z = ed.zoom || 0.5; ed.zoom = Math.max(0.15, Math.min(2, Math.round((z + d) * 100) / 100)); }
const layersTop = computed(() => (page.value ? page.value.components.slice().reverse() : []));
const ICON: Record<string, string> = { text: 'T', image: '🖼', shape: '◆', arrow: '➜', line: '─', table: '▦', card: '🗂', hotspot: '◎', button: '⏵', audio: '🎵', video: '🎬', tts: '🔊', whiteboard: '✍', drawing: '✎', activity: '🧩' };
</script>

<template>
  <div class="editor" :class="{ ifp: ed.ifp, nopanels: panelsHidden }">
    <!-- Bilah atas -->
    <header class="ed-top">
      <button class="ed-back" title="Kembali ke proyek" @click="router.push('/proyek/' + pid)">‹</button>
      <div class="ed-brand">PLUTO STUDIO</div>
      <div class="ed-crumb" v-if="project">{{ project.title }} <span>/</span> {{ project.status_label }} · rev {{ project.revision }}</div>
      <div class="spacer" />
      <span class="ed-save" :class="{ dirty: anyDirty, err: ed.error || ed.conflict }">{{ saveLabel }}</span>
      <button v-if="!ed.readonly" class="btn ghost-light" @click="saveAll">Simpan</button>
      <button class="btn ghost-light" @click="runValidate">Validasi</button>
      <button class="btn teal" @click="openPreview">▶ Pratinjau</button>
    </header>

    <!-- Toolbar grafis -->
    <div v-if="!ed.readonly" class="ed-toolbar" @pointerdown="menu && ($event.target as HTMLElement).closest('.tb-menu') === null && (menu = null)">
      <div class="tb-group">
        <button class="tb" title="Urungkan (Ctrl+Z)" @click="undo">↶</button>
        <button class="tb" title="Ulangi (Ctrl+Y)" @click="redo">↷</button>
      </div>
      <div class="tb-group">
        <button class="tb" :class="{ on: ed.tool === 'select' }" title="Pilih & pindah" @click="ed.tool = 'select'">➤</button>
        <button class="tb" :class="{ on: ed.tool === 'pen' }" title="Pena: menggambar bebas" @click="ed.tool = ed.tool === 'pen' ? 'select' : 'pen'">✎</button>
        <template v-if="ed.tool === 'pen'">
          <input v-model="ed.pen.color" type="color" title="Warna pena" />
          <select v-model.number="ed.pen.width" title="Tebal"><option :value="4">Tipis</option><option :value="8">Sedang</option><option :value="16">Tebal</option><option :value="28">Spidol</option></select>
        </template>
      </div>
      <div class="tb-group palette">
        <button v-for="it in BASIC" :key="it.label" class="tb pal" :title="'Seret atau sentuh untuk menambah ' + it.label" @pointerdown="palDown($event, it)"><span class="i">{{ it.icon }}</span><span class="l">{{ it.label }}</span></button>
        <div class="tb-menu">
          <button class="tb pal" @click="menu = menu === 'shape' ? null : 'shape'"><span class="i">◆</span><span class="l">Bentuk ▾</span></button>
          <div v-if="menu === 'shape'" class="tb-drop">
            <button v-for="it in SHAPE_ITEMS" :key="it.label" @pointerdown="palDown($event, it)">{{ it.icon }} {{ it.label }}</button>
          </div>
        </div>
        <div class="tb-menu">
          <button class="tb pal act" @click="menu = menu === 'act' ? null : 'act'"><span class="i">🧩</span><span class="l">Aktivitas ▾</span></button>
          <div v-if="menu === 'act'" class="tb-drop">
            <button v-for="it in ACT_ITEMS" :key="it.label" @pointerdown="palDown($event, it)">{{ it.icon }} {{ it.label }}</button>
          </div>
        </div>
      </div>
      <div class="tb-group" :class="{ dim: !ed.sel.length }">
        <button class="tb" title="Salin (Ctrl+C)" @click="copySel">⎘</button>
        <button class="tb" title="Tempel (Ctrl+V)" @click="paste()">📋</button>
        <button class="tb" title="Duplikat (Ctrl+D)" @click="duplicateSel">⧉</button>
        <button class="tb" title="Kelompokkan (Ctrl+G)" @click="group">🔗</button>
        <button class="tb" title="Pisahkan kelompok" @click="ungroup">⛓</button>
        <button class="tb" title="Kunci/buka" @click="toggleLock">🔒</button>
        <button class="tb" title="Ke depan" @click="layer('up')">⬆</button>
        <button class="tb" title="Ke belakang" @click="layer('down')">⬇</button>
        <button class="tb danger" title="Hapus (Delete)" @click="removeSelected">🗑</button>
      </div>
      <div class="tb-group">
        <button class="tb" title="Perkecil" @click="zoomBy(-0.1)">−</button>
        <button class="tb wide" title="Pas layar" @click="ed.zoom = 0">{{ zoomPct }}</button>
        <button class="tb" title="Perbesar" @click="zoomBy(0.1)">+</button>
        <button class="tb" :class="{ on: ed.grid }" title="Grid" @click="ed.grid = !ed.grid">#</button>
        <button class="tb" :class="{ on: ed.snap }" title="Snap ke grid & objek" @click="ed.snap = !ed.snap">🧲</button>
        <button class="tb" :class="{ on: ed.safe }" title="Zona aman IFP" @click="ed.safe = !ed.safe">▭</button>
        <button class="tb" :class="{ on: ed.ifp }" title="Mode IFP: tombol & pegangan besar untuk layar sentuh" @click="ed.ifp = !ed.ifp">👆 IFP</button>
        <button class="tb" :class="{ on: panelsHidden }" title="Lipat panel" @click="panelsHidden = !panelsHidden">⇔</button>
      </div>
    </div>

    <div class="ed-body" v-if="!loading">
      <!-- Panel kiri -->
      <aside class="ed-left">
        <nav class="ed-tabs">
          <button :class="{ on: tab === 'layar' }" @click="tab = 'layar'">Layar</button>
          <button :class="{ on: tab === 'objek' }" @click="tab = 'objek'">Objek</button>
          <button :class="{ on: tab === 'aset' }" @click="tab = 'aset'">Aset</button>
          <button :class="{ on: tab === 'ai' }" @click="tab = 'ai'">AI</button>
          <button :class="{ on: tab === 'komentar' }" @click="tab = 'komentar'">💬 {{ comments.filter((c) => !c.resolved).length || '' }}</button>
        </nav>
        <div class="ed-tabbody">
          <template v-if="tab === 'layar'">
            <div class="row between"><b>Struktur materi</b><button v-if="!ed.readonly" class="btn sm primary" @click="newPage">+ Layar</button></div>
            <div v-for="(p, i) in ed.pages" :key="p.uid" class="pg-item" :class="{ on: i === ed.cur, dragging: dragPage === i }" :draggable="!ed.readonly" @click="ed.cur = i; ed.sel = []" @dragstart="dragPage = i" @dragover.prevent @drop="dropPage(i)">
              <div class="pg-no">{{ String(i + 1).padStart(2, '0') }}</div>
              <Thumb :page="p" />
              <div class="pg-meta">
                <div class="pg-title">{{ p.title }}</div>
                <div class="pg-sub">{{ p.kind }} · {{ p.duration_minutes }} mnt <span v-if="ed.dirty[p.uid]" class="dot" title="Belum tersimpan">●</span></div>
                <div v-if="!ed.readonly && i === ed.cur" class="pg-act" @click.stop>
                  <button title="Naik" :disabled="i === 0" @click="movePage(i, -1)">▲</button>
                  <button title="Turun" :disabled="i === ed.pages.length - 1" @click="movePage(i, 1)">▼</button>
                  <button title="Duplikat" @click="dupPage(i)">⧉</button>
                  <button title="Hapus" :disabled="ed.pages.length < 2" @click="rmPage(i)">🗑</button>
                </div>
              </div>
            </div>
          </template>
          <template v-else-if="tab === 'objek'">
            <b>Lapisan objek</b> <small class="muted">(atas = paling depan)</small>
            <div v-for="c in layersTop" :key="c.id" class="layer" :class="{ on: ed.sel.includes(c.id) }" @click="selectComp(c.id, $event.shiftKey)">
              <span class="ic">{{ ICON[c.type] }}</span><span class="nm">{{ c.name }}</span>
              <span v-if="c.group" class="grp" title="Dalam kelompok">🔗</span>
              <button title="Tampil/sembunyi di awal" @click.stop="mutate(() => (c.hidden = !c.hidden))">{{ c.hidden ? '🙈' : '👁' }}</button>
              <button title="Kunci" @click.stop="mutate(() => (c.locked = !c.locked))">{{ c.locked ? '🔒' : '🔓' }}</button>
            </div>
            <div v-if="!layersTop.length" class="muted pad">Layar ini masih kosong. Seret elemen dari toolbar ke kanvas.</div>
          </template>
          <AssetLibrary v-else-if="tab === 'aset'" :project-id="pid" :readonly="ed.readonly" />
          <AiPanel v-else-if="tab === 'ai' && !ed.readonly" :project-id="pid" @pages-created="onPagesCreated" />
          <template v-else-if="tab === 'komentar'">
            <b>Komentar layar ini</b>
            <textarea v-model="newComment" rows="2" :placeholder="ed.sel.length ? 'Komentar untuk objek terpilih…' : 'Tulis komentar untuk layar ini…'" />
            <button class="btn sm primary" @click="addComment">Kirim</button>
            <div v-for="c in pageComments" :key="c.id" class="comment" :class="{ resolved: c.resolved }">
              <div class="row between"><b>{{ c.user }}</b><small class="muted">{{ fmtDate(c.created_at) }}</small></div>
              <div>{{ c.body }}</div>
              <div class="row"><button v-if="c.component_id" class="link" @click="ed.sel = [c.component_id]">Lihat objek</button><button class="link" @click="resolveComment(c)">{{ c.resolved ? 'Buka lagi' : '✓ Selesai' }}</button></div>
            </div>
            <div v-if="!pageComments.length" class="muted pad">Belum ada komentar di layar ini.</div>
          </template>
        </div>
      </aside>

      <!-- Kanvas -->
      <main class="ed-center">
        <div v-if="ed.readonly" class="notice">Anda membuka proyek ini dalam mode baca (penelaah/kurator). Gunakan tab 💬 untuk memberi catatan.</div>
        <EditorCanvas v-if="page" ref="canvas" :resolve="resolveStudio" @drop-files="onDropFiles" />
        <div v-else class="muted pad">Belum ada layar. <button class="btn primary" @click="newPage">+ Tambah layar</button></div>
        <div class="ed-foot">
          <span>Area aman IFP 16:9 · sentuh, pena & mouse · seret file gambar/video langsung ke kanvas</span>
          <div class="spacer" />
          <router-link :to="'/proyek/' + pid + '?tab=versi'">Kunci versi & Ekspor .pluto →</router-link>
        </div>
      </main>

      <!-- Panel kanan -->
      <aside class="ed-right"><PropsPanel v-if="!ed.readonly || true" :project-id="pid" /></aside>
    </div>
    <div v-else class="loading">Memuat editor…</div>

    <div v-if="ghost" class="pal-ghost" :style="{ left: ghost.x + 'px', top: ghost.y + 'px' }">{{ ghost.item.icon }} {{ ghost.item.label }}</div>

    <!-- Konflik versi -->
    <div v-if="ed.conflict" class="modal">
      <div class="modal-box">
        <h3>⚠ Konflik perubahan</h3>
        <p>{{ ed.conflict.message }}</p>
        <p class="hint">Pilih salah satu. Tidak ada perubahan yang ditimpa tanpa persetujuan Anda.</p>
        <div class="conflict-cmp">
          <div><b>Versi saya</b><Thumb :page="ed.conflict.page" /></div>
          <div><b>Versi {{ ed.conflict.by || 'server' }}</b><Thumb :page="ed.conflict.server" /></div>
        </div>
        <div class="row end"><button class="btn" @click="resolveConflict('server')">Pakai versi {{ ed.conflict.by || 'server' }}</button><button class="btn primary" @click="resolveConflict('mine')">Simpan versi saya</button></div>
      </div>
    </div>

    <!-- Validasi -->
    <div v-if="validation" class="modal" @click.self="validation = null">
      <div class="modal-box wide">
        <div class="row between"><h3>Hasil validasi</h3><button class="btn ghost" @click="validation = null">✕</button></div>
        <Findings :result="validation" @go="goFinding" />
      </div>
    </div>

    <!-- Pratinjau IFP -->
    <div v-if="preview" class="preview-overlay">
      <PlayerShell :title="project?.title || ''" :pages="ed.pages" :resolve="resolveStudio" :start-index="ed.cur" :show-touches="showTouches" closable @close="preview = false" />
      <label class="preview-touch"><input v-model="showTouches" type="checkbox" /> Tampilkan titik sentuh</label>
    </div>
  </div>
</template>
