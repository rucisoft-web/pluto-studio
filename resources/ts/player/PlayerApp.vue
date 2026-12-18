<script setup lang="ts">
import { computed, onMounted, ref, shallowRef, toRaw, watch } from 'vue';
import PlayerShell from '@/renderer/PlayerShell.vue';
import type { PageData, Resolver } from '@/types';
import { fmtSize } from '@/renderer/util';
import { PLUTO_EDUKASI_URL } from '@/pluto-edukasi';
import { PLAYER_VERSION, deleteMedia, importPackage, listMedia, loadPages, makeResolver, putMedia, type StoredMedia } from './store';

const library = ref<StoredMedia[]>([]);
const playing = shallowRef<{ media: StoredMedia; pages: PageData[]; resolve: Resolver } | null>(null);
const progress = ref<{ msg: string; pct: number } | null>(null);
const message = ref<{ kind: 'ok' | 'err'; text: string } | null>(null);
interface Sample { file: string; title: string; subject: string; grade: number; author: string; school?: string; topic?: string; media_id?: string; pages?: number }
const samples = ref<Sample[]>([]);
const bulk = ref<{ done: number; total: number } | null>(null);

// ---- Saringan: kelas, mapel, guru, cari (diingat di perangkat; mudah direset untuk guru berikutnya)
const FKEY = 'pluto-player-filter';
const saved = (() => { try { return JSON.parse(localStorage.getItem(FKEY) || '{}'); } catch { return {}; } })();
const fGrade = ref<number | null>(saved.grade ?? null);
const fSubject = ref<string | null>(saved.subject ?? null);
const fAuthor = ref<string | null>(saved.author ?? null);
const fText = ref<string>('');
watch([fGrade, fSubject, fAuthor], () => localStorage.setItem(FKEY, JSON.stringify({ grade: fGrade.value, subject: fSubject.value, author: fAuthor.value })));
const anyFilter = computed(() => fGrade.value !== null || !!fSubject.value || !!fAuthor.value || !!fText.value.trim());
function resetFilter() { fGrade.value = null; fSubject.value = null; fAuthor.value = null; fText.value = ''; }

type Row = { title: string; subject: string; grade: number; author: string; topic?: string; school?: string };
const norm = (t: string) => t.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
function match(r: Row, skip?: 'grade' | 'subject' | 'author') {
  if (skip !== 'grade' && fGrade.value !== null && r.grade !== fGrade.value) return false;
  if (skip !== 'subject' && fSubject.value && r.subject !== fSubject.value) return false;
  if (skip !== 'author' && fAuthor.value && r.author !== fAuthor.value) return false;
  const q = norm(fText.value.trim());
  if (q && !norm([r.title, r.subject, r.topic, r.author, r.school].filter(Boolean).join(' ')).includes(q)) return false;
  return true;
}
const allRows = computed<Row[]>(() => [...library.value, ...samples.value.filter((s) => !inLibrary(s))]);
function counts<K extends 'grade' | 'subject' | 'author'>(key: K) {
  const m = new Map<Row[K], number>();
  for (const r of allRows.value) if (match(r, key)) m.set(r[key], (m.get(r[key]) || 0) + 1);
  return m;
}
const gradeOpts = computed(() => { const c = counts('grade'); return [1, 2, 3, 4, 5, 6].map((g) => ({ g, n: c.get(g) || 0 })); });
const subjectOpts = computed(() => { const c = counts('subject'); return [...new Set(allRows.value.map((r) => r.subject))].sort().map((x) => ({ x, n: c.get(x) || 0 })); });
const authorOpts = computed(() => { const c = counts('author'); return [...new Set(allRows.value.map((r) => r.author))].sort().map((x) => ({ x, n: c.get(x) || 0 })); });

const byOrder = (a: Row, b: Row) => a.grade - b.grade || a.subject.localeCompare(b.subject) || a.title.localeCompare(b.title);
const shown = computed(() => library.value.filter((m) => match(m)).sort(byOrder));
const groups = computed(() => {
  const out: { grade: number; items: StoredMedia[] }[] = [];
  for (const m of shown.value) { let g = out.find((x) => x.grade === m.grade); if (!g) out.push((g = { grade: m.grade, items: [] })); g.items.push(m); }
  return out;
});
const recent = computed(() => anyFilter.value ? [] : library.value.filter((m) => m.last_opened_at).sort((a, b) => b.last_opened_at!.localeCompare(a.last_opened_at!)).slice(0, 4));
function inLibrary(s: Sample) { return library.value.some((m) => (s.media_id ? m.media_id === s.media_id : m.title === s.title)); }
const samplesShown = computed(() => samples.value.filter((s) => !inLibrary(s) && match(s)).sort(byOrder));
const storage = ref('');
const online = ref(navigator.onLine);
const touches = ref(false);
const fileInput = ref<HTMLInputElement | null>(null);
const dragging = ref(false);

async function refresh() {
  library.value = (await listMedia()).sort((a, b) => (b.last_opened_at || b.imported_at).localeCompare(a.last_opened_at || a.imported_at));
  if (navigator.storage?.estimate) {
    const e = await navigator.storage.estimate();
    storage.value = `${fmtSize(e.usage || 0)} dipakai dari ± ${fmtSize(e.quota || 0)}`;
  }
}
onMounted(async () => {
  window.addEventListener('online', () => (online.value = true));
  window.addEventListener('offline', () => (online.value = false));
  try { await navigator.storage?.persist?.(); } catch { /* opsional */ }
  await refresh();
  try { const r = await fetch('/contoh/index.json'); if (r.ok) samples.value = (await r.json()).items || []; } catch { /* offline */ }
});

async function doImport(file: Blob, name: string) {
  message.value = null;
  progress.value = { msg: 'Mulai…', pct: 0 };
  try {
    const r = await importPackage(file, name, (msg, pct) => (progress.value = { msg, pct: pct ?? progress.value?.pct ?? 0 }));
    message.value = { kind: 'ok', text: r.replaced ? `“${r.media.title}” diperbarui dari versi ${r.replaced} ke ${r.media.version}.` : `“${r.media.title}” berhasil diimpor dan siap diputar tanpa internet.` };
    await refresh();
  } catch (e) {
    message.value = { kind: 'err', text: 'Impor gagal: ' + (e as Error).message + ' Materi yang sudah ada tidak berubah.' };
  }
  progress.value = null;
}
function onPick(e: Event) {
  const f = (e.target as HTMLInputElement).files?.[0];
  if (f) doImport(f, f.name);
  (e.target as HTMLInputElement).value = '';
}
function onDrop(e: DragEvent) {
  dragging.value = false;
  const f = e.dataTransfer?.files?.[0];
  if (f) doImport(f, f.name);
}
async function loadSample(s: { file: string }) {
  progress.value = { msg: 'Mengunduh contoh…', pct: 2 };
  try {
    const r = await fetch('/contoh/' + s.file);
    if (!r.ok) throw new Error('Contoh tidak tersedia.');
    await doImport(await r.blob(), s.file);
  } catch (e) { progress.value = null; message.value = { kind: 'err', text: (e as Error).message }; }
}
async function loadAllSamples() {
  const list = samplesShown.value.slice();
  bulk.value = { done: 0, total: list.length };
  for (const s of list) {
    try {
      const r = await fetch('/contoh/' + s.file);
      if (r.ok) await importPackage(await r.blob(), s.file, () => {});
    } catch { /* lanjut ke berikutnya */ }
    bulk.value = { done: bulk.value.done + 1, total: list.length };
  }
  bulk.value = null;
  message.value = { kind: 'ok', text: `${list.length} materi contoh tersimpan di perangkat ini dan siap diputar tanpa internet.` };
  await refresh();
}
async function play(m: StoredMedia) {
  try {
    const pages = await loadPages(m);
    const raw = toRaw(m);
    raw.last_opened_at = new Date().toISOString();
    putMedia(raw).catch(() => {});
    playing.value = { media: m, pages, resolve: makeResolver(m) };
    document.documentElement.requestFullscreen?.().catch(() => {});
  } catch (e) { message.value = { kind: 'err', text: 'Materi tidak dapat dibuka: ' + (e as Error).message }; }
}
async function remove(m: StoredMedia) {
  if (!window.confirm(`Hapus “${m.title}” dari perangkat ini?`)) return;
  await deleteMedia(m.media_id);
  refresh();
}
function close() {
  playing.value = null;
  if (document.fullscreenElement) document.exitFullscreen().catch(() => {});
  refresh();
}
const ICON: Record<string, string> = { Matematika: '➗', IPAS: '🔬', 'Bahasa Indonesia': '📖', 'Bahasa Inggris': '🔤', 'Pendidikan Pancasila': '🦅', 'Seni Budaya': '🎨', PJOK: '⚽', 'Muatan Lokal': '🪀', 'Pendidikan Agama': '🕊️' };
const SHORT: Record<string, string> = { 'Bahasa Indonesia': 'B. Indonesia', 'Bahasa Inggris': 'B. Inggris', 'Pendidikan Pancasila': 'Pend. Pancasila', 'Pendidikan Agama': 'Pend. Agama' };
</script>

<template>
  <div v-if="playing" class="player-full">
    <PlayerShell :title="playing.media.title" :pages="playing.pages" :resolve="playing.resolve" :show-touches="touches" closable @close="close" />
  </div>
  <div v-else class="player-lib" :class="{ dragging }" @dragover.prevent="dragging = true" @dragleave="dragging = false" @drop.prevent="onDrop">
    <header class="lib-top">
      <div class="brand"><img src="/pluto-icon.svg" alt="" width="26" height="26" /> PLUTO PLAYER</div>
      <span class="pill" :class="online ? 'ok' : 'warn'">{{ online ? '● Daring' : '● Luring — tetap bisa memutar materi' }}</span>
      <span class="spacer" />
      <label class="inline light"><input v-model="touches" type="checkbox" /> Tampilkan sentuhan</label>
      <button class="btn primary xl" @click="fileInput?.click()">📂 Impor dari flashdisk</button>
      <input ref="fileInput" type="file" accept=".pluto" hidden @change="onPick" />
    </header>

    <main class="lib-main">
      <div v-if="progress" class="lib-progress"><div class="bar"><i :style="{ width: progress.pct + '%' }" /></div><span>{{ progress.msg }}</span></div>
      <div v-if="message" class="notice" :class="message.kind" @click="message = null">{{ message.text }}</div>

      <div class="lib-head">
        <h1>Pustaka materi</h1>
        <span class="muted">{{ library.length }} materi di perangkat ini</span>
      </div>

      <section v-if="allRows.length" class="lib-filter" aria-label="Saring materi">
        <div class="f-row">
          <span class="f-lbl">Kelas</span>
          <button class="chip" :class="{ on: fGrade === null }" @click="fGrade = null">Semua</button>
          <button v-for="o in gradeOpts" :key="o.g" class="chip big" :class="{ on: fGrade === o.g, dim: !o.n }" :disabled="!o.n && fGrade !== o.g" @click="fGrade = fGrade === o.g ? null : o.g">{{ o.g }}<small>{{ o.n }}</small></button>
        </div>
        <div class="f-row">
          <span class="f-lbl">Mapel</span>
          <button class="chip" :class="{ on: !fSubject }" @click="fSubject = null">Semua</button>
          <button v-for="o in subjectOpts" :key="o.x" class="chip" :class="{ on: fSubject === o.x, dim: !o.n }" :disabled="!o.n && fSubject !== o.x" @click="fSubject = fSubject === o.x ? null : o.x">{{ ICON[o.x] || '📚' }} {{ SHORT[o.x] || o.x }}<small>{{ o.n }}</small></button>
        </div>
        <div class="f-row">
          <span class="f-lbl">Guru</span>
          <select v-model="fAuthor" class="f-select">
            <option :value="null">Semua guru</option>
            <option v-for="o in authorOpts" :key="o.x" :value="o.x" :disabled="!o.n">{{ o.x }} ({{ o.n }})</option>
          </select>
          <input v-model="fText" class="f-search" type="search" placeholder="🔍 Cari judul atau topik…" />
          <button v-if="anyFilter" class="chip reset" @click="resetFilter">✕ Hapus saringan</button>
        </div>
      </section>

      <div v-if="!library.length" class="lib-empty">
        <div class="big">💾</div>
        <p>Belum ada materi di perangkat ini.</p>
        <p class="muted">Ketuk <b>Impor dari flashdisk</b> lalu pilih berkas <code>.pluto</code>, atau seret berkas ke layar ini.</p>
      </div>

      <section v-if="recent.length" class="lib-recent">
        <h2>Baru dibuka</h2>
        <div class="recent-row">
          <button v-for="m in recent" :key="m.media_id" class="recent" @click="play(m)">
            <span class="ic">{{ ICON[m.subject] || '📚' }}</span>
            <span><b>{{ m.title }}</b><small>Kelas {{ m.grade }} · {{ SHORT[m.subject] || m.subject }}</small></span>
            <span class="go">▶</span>
          </button>
        </div>
      </section>

      <p v-if="library.length && !shown.length" class="lib-none">Tidak ada materi di perangkat yang cocok dengan saringan. <button class="chip reset" @click="resetFilter">✕ Hapus saringan</button></p>

      <section v-for="g in groups" :key="g.grade" class="lib-group">
        <h2 class="g-head"><span class="g-badge">Kelas {{ g.grade }}</span> <span class="muted">{{ g.items.length }} materi</span></h2>
        <div class="lib-grid">
          <div v-for="m in g.items" :key="m.media_id" class="lib-card" @click="play(m)">
            <div class="lib-card-ic">{{ ICON[m.subject] || '📚' }}</div>
            <h2>{{ m.title }}</h2>
            <div class="muted">{{ m.subject }} · Kelas {{ m.grade }} · {{ m.page_count }} layar</div>
            <div class="muted small">{{ m.author }} · {{ m.school }}</div>
            <div class="lib-card-foot">
              <span class="small muted">Versi {{ m.version }} · {{ fmtSize(m.size) }}</span>
              <button class="btn sm" title="Hapus dari perangkat" @click.stop="remove(m)">🗑</button>
            </div>
            <div class="lib-play">▶ Mulai</div>
          </div>
        </div>
      </section>

      <section v-if="samplesShown.length && online" class="lib-samples">
        <div class="s-head">
          <h2>Contoh materi dari Pluto Studio <span class="muted">({{ samplesShown.length }})</span></h2>
          <button class="btn primary lg" :disabled="!!bulk || !!progress" @click="loadAllSamples">⬇ Simpan {{ anyFilter ? 'yang tampil' : 'semua' }} ke perangkat</button>
        </div>
        <div v-if="bulk" class="lib-progress"><div class="bar"><i :style="{ width: (bulk.done / bulk.total) * 100 + '%' }" /></div><span>Menyimpan {{ bulk.done }} dari {{ bulk.total }} materi…</span></div>
        <div class="sample-grid">
          <button v-for="s in samplesShown" :key="s.file" class="sample" :disabled="!!bulk" @click="loadSample(s)">
            <span class="ic">{{ ICON[s.subject] || '📚' }}</span>
            <span class="txt"><b>{{ s.title }}</b><small>Kelas {{ s.grade }} · {{ SHORT[s.subject] || s.subject }} · {{ s.author }}</small></span>
            <span class="dl">⬇</span>
          </button>
        </div>
      </section>
    </main>
    <footer class="lib-foot">Pluto Player {{ PLAYER_VERSION }} · <a :href="PLUTO_EDUKASI_URL" target="_blank" rel="noopener">Pluto Edukasi</a> · Perangkat LUnak Tutorial Online · {{ storage }} · powered by rucisoft.id</footer>
  </div>
</template>
