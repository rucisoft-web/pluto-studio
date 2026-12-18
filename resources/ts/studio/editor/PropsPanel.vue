<script setup lang="ts">
import { computed } from 'vue';
import { ed, page, one, selected, pushHistory, markDirty, align, distribute, layer, group, ungroup, toggleLock, removeSelected, duplicateSel } from './store';
import AssetField from '../components/AssetField.vue';
import ActivityEditor from './ActivityEditor.vue';
import { SHAPES } from '@/renderer/shapes';

const props = defineProps<{ projectId: number }>();
let lastPush = 0;
function onFocus() {
  if (!page.value || Date.now() - lastPush < 800) return;
  pushHistory(page.value);
  lastPush = Date.now();
}
function ch() { if (page.value) markDirty(page.value); }
const c = one;
const p = computed(() => c.value?.props || {});
const BG_PRESETS = ['#FFFFFF', '#EAF6FB', '#F4FBF9', '#FFF8E6', '#FDEFF2', '#F1EEFB', '#13254B', '#0E3B36'];
const GRADIENTS = [
  { k: '', n: 'Tanpa gradasi' },
  { k: 'linear-gradient(135deg,#EAF6FB 0%,#FFFFFF 60%)', n: 'Biru lembut' },
  { k: 'linear-gradient(135deg,#FFF4D6 0%,#FFFFFF 70%)', n: 'Kuning lembut' },
  { k: 'linear-gradient(160deg,#13254B 0%,#1769C2 100%)', n: 'Malam biru' },
  { k: 'linear-gradient(180deg,#BDE7F7 0%,#E9F9EE 100%)', n: 'Langit & rumput' },
];
const COLORS = ['#13254B', '#1769C2', '#14A39A', '#E2A021', '#FFD45E', '#E23D3D', '#B3475F', '#6A4FB3', '#FFFFFF', '#000000'];
const ACTIONS: Record<string, string> = { next: 'Ke layar berikutnya', prev: 'Ke layar sebelumnya', first: 'Ke layar pertama', goto: 'Ke layar tertentu', toggle: 'Tampilkan/sembunyikan objek', speak: 'Bacakan teks' };
const otherComps = computed(() => (page.value?.components || []).filter((x) => x.id !== c.value?.id));
function setCrop(side: 'l' | 't' | 'r' | 'b', v: number) {
  const cr = (p.value.crop ||= { l: 0, t: 0, r: 0, b: 0 });
  cr[side] = Math.max(0, Math.min(45, v));
  ch();
}
function addRow() { p.value.rows.push(p.value.rows[0].map(() => '')); ch(); }
function addCol() { p.value.rows.forEach((r: string[]) => r.push('')); ch(); }
function toggleObjective(id: number, list: number[]) { const i = list.indexOf(id); if (i >= 0) list.splice(i, 1); else list.push(id); ch(); }
</script>

<template>
  <div class="props" @focusin="onFocus" @pointerdown="onFocus">
    <!-- Tidak ada pilihan: properti layar -->
    <template v-if="!selected.length && page">
      <h4>Pengaturan layar</h4>
      <label>Judul layar<input v-model="page.title" @input="ch" /></label>
      <div class="row">
        <label>Jenis<select v-model="page.kind" @change="ch"><option value="materi">Materi</option><option value="aktivitas">Aktivitas</option><option value="penutup">Penutup</option></select></label>
        <label>Durasi (menit)<input v-model.number="page.duration_minutes" type="number" min="0" @input="ch" /></label>
      </div>
      <h5>Latar belakang</h5>
      <div class="swatches">
        <button v-for="col in BG_PRESETS" :key="col" class="sw" :class="{ on: page.background.color === col }" :style="{ background: col }" :title="col" @click="onFocus(); page.background.color = col; ch()" />
        <input v-model="page.background.color" type="color" title="Warna lain" @input="ch" />
      </div>
      <label>Gradasi<select v-model="page.background.gradient" @change="ch"><option v-for="g in GRADIENTS" :key="g.k" :value="g.k">{{ g.n }}</option></select></label>
      <AssetField v-model="page.background.image" kind="image" :project-id="props.projectId" label="Gambar latar" @update:model-value="ch" />
      <label v-if="page.background.image">Penempatan gambar
        <select v-model="page.background.fit" @change="ch"><option value="cover">Penuhi layar (potong)</option><option value="contain">Pas (utuh)</option><option value="stretch">Regangkan</option><option value="tile">Ubin berulang</option></select>
      </label>
      <label>Transisi masuk<select v-model="page.transition" @change="ch"><option value="none">Tanpa</option><option value="fade">Memudar</option><option value="slide">Geser</option><option value="zoom">Perbesar</option></select></label>
      <h5>Tujuan pembelajaran di layar ini</h5>
      <div v-if="!ed.objectives.length" class="hint">Belum ada tujuan. Tambahkan di halaman proyek (Tujuan & Sumber).</div>
      <label v-for="o in ed.objectives" :key="o.id" class="inline obj"><input type="checkbox" :checked="page.objective_ids.includes(o.id)" @change="toggleObjective(o.id, page.objective_ids)" /> {{ o.code ? o.code + ' ' : '' }}{{ o.text }}</label>
      <h5>Catatan guru <small>(hanya tampil di mode guru)</small></h5>
      <textarea v-model="page.teacher_notes" rows="5" placeholder="Langkah mengajar, pertanyaan pemantik, kunci diskusi…" @input="ch" />
    </template>

    <!-- Banyak objek -->
    <template v-else-if="selected.length > 1">
      <h4>{{ selected.length }} objek dipilih</h4>
      <div class="tools-grid">
        <button title="Rata kiri" @click="align('left')">⇤</button><button title="Rata tengah horizontal" @click="align('hcenter')">↔</button><button title="Rata kanan" @click="align('right')">⇥</button>
        <button title="Rata atas" @click="align('top')">⤒</button><button title="Rata tengah vertikal" @click="align('vcenter')">↕</button><button title="Rata bawah" @click="align('bottom')">⤓</button>
        <button title="Sebar horizontal" @click="distribute('h')">⋯</button><button title="Sebar vertikal" @click="distribute('v')">⋮</button>
      </div>
      <div class="row wrap">
        <button class="btn sm" @click="group">🔗 Kelompokkan</button><button class="btn sm" @click="ungroup">Pisahkan</button>
        <button class="btn sm" @click="toggleLock">🔒 Kunci</button><button class="btn sm" @click="duplicateSel">⧉ Duplikat</button>
        <button class="btn sm danger" @click="removeSelected">🗑 Hapus</button>
      </div>
    </template>

    <!-- Satu objek -->
    <template v-else-if="c">
      <div class="row between"><h4>{{ c.name }}</h4><small class="muted">{{ c.type }}</small></div>
      <label>Nama objek<input v-model="c.name" @input="ch" /></label>
      <div class="geo">
        <label>X<input v-model.number="c.x" type="number" @input="ch" /></label><label>Y<input v-model.number="c.y" type="number" @input="ch" /></label>
        <label>Lebar<input v-model.number="c.w" type="number" min="10" @input="ch" /></label><label>Tinggi<input v-model.number="c.h" type="number" min="10" @input="ch" /></label>
        <label>Putar°<input v-model.number="c.rot" type="number" @input="ch" /></label>
        <label>Transparansi<input v-model.number="c.opacity" type="range" min="0.1" max="1" step="0.05" @input="ch" /></label>
      </div>
      <div class="tools-grid">
        <button title="Rata kiri kanvas" @click="align('left')">⇤</button><button title="Tengah horizontal" @click="align('hcenter')">↔</button><button title="Rata kanan" @click="align('right')">⇥</button>
        <button title="Rata atas" @click="align('top')">⤒</button><button title="Tengah vertikal" @click="align('vcenter')">↕</button><button title="Rata bawah" @click="align('bottom')">⤓</button>
        <button title="Paling depan" @click="layer('top')">⏫</button><button title="Maju" @click="layer('up')">🔼</button><button title="Mundur" @click="layer('down')">🔽</button><button title="Paling belakang" @click="layer('bottom')">⏬</button>
      </div>
      <div class="row wrap">
        <label class="inline"><input v-model="c.shadow" type="checkbox" @change="ch" /> Bayangan</label>
        <label class="inline"><input v-model="c.locked" type="checkbox" @change="ch" /> Kunci</label>
        <label class="inline"><input v-model="c.hidden" type="checkbox" @change="ch" /> Sembunyikan di awal</label>
      </div>
      <label>Animasi masuk<select v-model="c.anim" @change="ch"><option value="none">Tanpa</option><option value="fade">Memudar</option><option value="zoom">Membesar</option><option value="slide-up">Naik</option><option value="slide-left">Dari kanan</option></select></label>

      <!-- Teks -->
      <template v-if="c.type === 'text'">
        <h5>Teks</h5>
        <textarea v-model="p.text" rows="4" @input="ch" />
        <div class="row">
          <label>Ukuran<input v-model.number="p.fontSize" type="number" min="12" max="300" @input="ch" /></label>
          <label>Huruf<select v-model="p.font" @change="ch"><option value="sans">Sans</option><option value="rounded">Bulat (anak)</option><option value="serif">Serif</option><option value="mono">Mono</option></select></label>
        </div>
        <div class="row wrap">
          <button class="tbtn" :class="{ on: p.bold }" @click="p.bold = !p.bold; ch()"><b>B</b></button>
          <button class="tbtn" :class="{ on: p.italic }" @click="p.italic = !p.italic; ch()"><i>I</i></button>
          <button class="tbtn" :class="{ on: p.underline }" @click="p.underline = !p.underline; ch()"><u>U</u></button>
          <button v-for="a in ['left', 'center', 'right']" :key="a" class="tbtn" :class="{ on: p.align === a }" @click="p.align = a; ch()">{{ a === 'left' ? '⯇≡' : a === 'center' ? '≡' : '≡⯈' }}</button>
          <select v-model="p.valign" @change="ch"><option value="top">Atas</option><option value="middle">Tengah</option><option value="bottom">Bawah</option></select>
        </div>
        <div class="swatches"><button v-for="col in COLORS" :key="col" class="sw" :style="{ background: col }" @click="onFocus(); p.color = col; ch()" /><input v-model="p.color" type="color" @input="ch" /></div>
        <div class="row"><label>Latar teks<input :value="p.bg || '#ffffff'" type="color" @input="p.bg = ($event.target as HTMLInputElement).value; ch()" /></label><button class="link" @click="p.bg = ''; ch()">tanpa latar</button></div>
        <div class="row"><label>Spasi baris<input v-model.number="p.lineHeight" type="number" step="0.1" min="0.8" max="3" @input="ch" /></label><label>Sudut<input v-model.number="p.radius" type="number" min="0" @input="ch" /></label></div>
        <div class="row"><label>Garis tepi<input v-model.number="p.borderWidth" type="number" min="0" @input="ch" /></label><label>Warna tepi<input v-model="p.borderColor" type="color" @input="ch" /></label></div>
        <label class="inline"><input v-model="p.speak" type="checkbox" @change="ch" /> Tampilkan tombol 🔊 bacakan (bahasa Indonesia)</label>
      </template>

      <!-- Gambar -->
      <template v-else-if="c.type === 'image'">
        <AssetField v-model="p.asset" kind="image" :project-id="projectId" label="Gambar" @update:model-value="ch" />
        <label>Teks alternatif<input v-model="p.alt" placeholder="Deskripsikan isi gambar" @input="ch" /></label>
        <label>Penempatan<select v-model="p.fit" @change="ch"><option value="contain">Utuh</option><option value="cover">Penuhi kotak</option><option value="fill">Regangkan</option></select></label>
        <h5>Potong (crop) %</h5>
        <div class="geo">
          <label>Kiri<input type="number" min="0" max="45" :value="p.crop?.l || 0" @input="setCrop('l', +($event.target as HTMLInputElement).value)" /></label>
          <label>Kanan<input type="number" min="0" max="45" :value="p.crop?.r || 0" @input="setCrop('r', +($event.target as HTMLInputElement).value)" /></label>
          <label>Atas<input type="number" min="0" max="45" :value="p.crop?.t || 0" @input="setCrop('t', +($event.target as HTMLInputElement).value)" /></label>
          <label>Bawah<input type="number" min="0" max="45" :value="p.crop?.b || 0" @input="setCrop('b', +($event.target as HTMLInputElement).value)" /></label>
        </div>
        <div class="row"><label>Sudut<input v-model.number="p.radius" type="number" min="0" @input="ch" /></label><label>Bingkai<input v-model.number="p.borderWidth" type="number" min="0" @input="ch" /></label><label>Warna<input v-model="p.borderColor" type="color" @input="ch" /></label></div>
      </template>

      <!-- Bentuk -->
      <template v-else-if="c.type === 'shape'">
        <label>Bentuk<select v-model="p.shape" @change="ch"><option v-for="(n, k) in SHAPES" :key="k" :value="k">{{ n }}</option></select></label>
        <div class="swatches"><button v-for="col in COLORS" :key="col" class="sw" :style="{ background: col }" @click="onFocus(); p.fill = col; ch()" /><input v-model="p.fill" type="color" title="Isi" @input="ch" /></div>
        <div class="row"><label>Garis tepi<input v-model="p.stroke" type="color" @input="ch" /></label><label>Tebal<input v-model.number="p.strokeWidth" type="number" min="0" @input="ch" /></label><label class="inline"><input v-model="p.dash" type="checkbox" @change="ch" /> Putus-putus</label></div>
        <label v-if="p.shape === 'rect' || p.shape === 'speech'">Sudut membulat<input v-model.number="p.radius" type="number" min="0" @input="ch" /></label>
        <label>Teks di dalam bentuk<input v-model="p.label" @input="ch" /></label>
        <div class="row"><label>Warna teks<input v-model="p.labelColor" type="color" @input="ch" /></label><label>Ukuran<input v-model.number="p.labelSize" type="number" @input="ch" /></label></div>
      </template>

      <!-- Panah & garis -->
      <template v-else-if="c.type === 'arrow' || c.type === 'line'">
        <div class="row"><label>Warna<input v-model="p.color" type="color" @input="ch" /></label><label>Tebal<input v-model.number="p.width" type="number" min="1" @input="ch" /></label></div>
        <label class="inline"><input v-model="p.dash" type="checkbox" @change="ch" /> Putus-putus</label>
        <label v-if="c.type === 'arrow'">Ujung<select v-model="p.head" @change="ch"><option value="end">Satu arah</option><option value="both">Dua arah</option></select></label>
        <p class="hint">Gunakan pegangan ⟳ untuk memutar arah.</p>
      </template>

      <!-- Coretan -->
      <template v-else-if="c.type === 'drawing'">
        <p class="hint">Coretan pena. Ubah warna semua garis:</p>
        <input type="color" :value="p.paths?.[0]?.color" @input="p.paths.forEach((s: any) => (s.color = ($event.target as HTMLInputElement).value)); ch()" />
      </template>

      <!-- Tabel -->
      <template v-else-if="c.type === 'table'">
        <div class="tbl-edit">
          <div v-for="(row, ri) in p.rows" :key="ri" class="row">
            <input v-for="(_cell, ci) in row" :key="ci" v-model="row[ci]" @input="ch" />
            <button class="link danger" :disabled="p.rows.length < 2" @click="p.rows.splice(ri, 1); ch()">✕</button>
          </div>
        </div>
        <div class="row"><button class="btn sm" @click="addRow">+ baris</button><button class="btn sm" @click="addCol">+ kolom</button><button class="btn sm" :disabled="p.rows[0].length < 2" @click="p.rows.forEach((r: string[]) => r.pop()); ch()">− kolom</button></div>
        <label class="inline"><input v-model="p.header" type="checkbox" @change="ch" /> Baris pertama sebagai judul</label>
        <div class="row"><label>Ukuran huruf<input v-model.number="p.fontSize" type="number" @input="ch" /></label><label>Warna judul<input v-model="p.headBg" type="color" @input="ch" /></label></div>
      </template>

      <!-- Kartu -->
      <template v-else-if="c.type === 'card'">
        <label>Judul<input v-model="p.title" @input="ch" /></label>
        <label>Isi<textarea v-model="p.body" rows="3" @input="ch" /></label>
        <div class="row"><label>Latar<input v-model="p.bg" type="color" @input="ch" /></label><label>Teks<input v-model="p.color" type="color" @input="ch" /></label><label>Ukuran<input v-model.number="p.fontSize" type="number" @input="ch" /></label></div>
        <label class="inline"><input v-model="p.flip" type="checkbox" @change="ch" /> Kartu dapat dibalik dengan sentuhan</label>
        <label v-if="p.flip">Sisi belakang<textarea v-model="p.back" rows="2" @input="ch" /></label>
      </template>

      <!-- Hotspot -->
      <template v-else-if="c.type === 'hotspot'">
        <label>Tanda<input v-model="p.label" maxlength="4" @input="ch" /></label>
        <label>Teks yang muncul<textarea v-model="p.reveal" rows="3" @input="ch" /></label>
        <label>Posisi teks<select v-model="p.popSide" @change="ch"><option value="bottom">Bawah</option><option value="top">Atas</option><option value="right">Kanan</option><option value="left">Kiri</option></select></label>
        <label class="inline"><input v-model="p.speak" type="checkbox" @change="ch" /> Tombol bacakan</label>
        <label class="inline"><input v-model="p.showInEditor" type="checkbox" @change="ch" /> Tampilkan teks di editor</label>
      </template>

      <!-- Tombol -->
      <template v-else-if="c.type === 'button'">
        <label>Label<input v-model="p.label" @input="ch" /></label>
        <label>Aksi<select v-model="p.action" @change="ch"><option v-for="(n, k) in ACTIONS" :key="k" :value="k">{{ n }}</option></select></label>
        <label v-if="p.action === 'goto'">Layar tujuan<select v-model="p.target" @change="ch"><option v-for="pg in ed.pages" :key="pg.uid" :value="pg.uid">{{ pg.title }}</option></select></label>
        <label v-if="p.action === 'toggle'">Objek<select v-model="p.target" @change="ch"><option v-for="o in otherComps" :key="o.id" :value="o.id">{{ o.name }} ({{ o.type }})</option></select></label>
        <p v-if="p.action === 'toggle'" class="hint">Tip: centang "Sembunyikan di awal" pada objek tujuan agar muncul saat tombol disentuh.</p>
        <label v-if="p.action === 'speak'">Teks yang dibacakan<textarea v-model="p.speakText" rows="2" @input="ch" /></label>
        <div class="row"><label>Latar<input v-model="p.bg" type="color" @input="ch" /></label><label>Teks<input v-model="p.color" type="color" @input="ch" /></label><label>Ukuran<input v-model.number="p.fontSize" type="number" @input="ch" /></label></div>
      </template>

      <!-- TTS -->
      <template v-else-if="c.type === 'tts'">
        <label>Teks yang dibacakan (bahasa Indonesia)<textarea v-model="p.text" rows="4" @input="ch" /></label>
        <label>Label tombol<input v-model="p.label" @input="ch" /></label>
        <div class="row"><label>Kecepatan<input v-model.number="p.rate" type="range" min="0.6" max="1.4" step="0.05" @input="ch" /></label><label>Nada<input v-model.number="p.pitch" type="range" min="0.6" max="1.6" step="0.05" @input="ch" /></label></div>
        <div class="row"><label>Latar<input v-model="p.bg" type="color" @input="ch" /></label><label>Teks<input v-model="p.color" type="color" @input="ch" /></label></div>
      </template>

      <!-- Audio -->
      <template v-else-if="c.type === 'audio'">
        <AssetField v-model="p.asset" kind="audio" :project-id="projectId" label="Berkas audio" @update:model-value="ch" />
        <label>Label<input v-model="p.label" @input="ch" /></label>
        <label>Transkrip<textarea v-model="p.transcript" rows="3" @input="ch" /></label>
        <label class="inline"><input v-model="p.autoplay" type="checkbox" @change="ch" /> Putar otomatis</label>
      </template>

      <!-- Video -->
      <template v-else-if="c.type === 'video'">
        <AssetField v-model="p.asset" kind="video" :project-id="projectId" label="Berkas video (maks. 15 menit)" @update:model-value="ch" />
        <AssetField v-model="p.poster" kind="image" :project-id="projectId" label="Gambar sampul" @update:model-value="ch" />
        <label>Judul<input v-model="p.label" @input="ch" /></label>
        <h5>Penanda jeda & pertanyaan</h5>
        <div v-for="(cue, i) in p.cues" :key="i" class="row">
          <input v-model.number="cue.time" type="number" min="0" class="num" title="Detik" @input="ch" />
          <select v-model="cue.kind" @change="ch"><option value="pause">Jeda</option><option value="question">Pertanyaan</option></select>
          <input v-model="cue.text" placeholder="Teks" @input="ch" />
          <button class="link danger" @click="p.cues.splice(i, 1); ch()">✕</button>
        </div>
        <button class="link" @click="p.cues.push({ time: 10, kind: 'question', text: '' }); ch()">+ penanda (detik)</button>
        <label>Transkrip/subtitle<textarea v-model="p.transcript" rows="3" @input="ch" /></label>
      </template>

      <!-- Papan tulis -->
      <template v-else-if="c.type === 'whiteboard'">
        <label>Warna latar<input v-model="p.bg" type="color" @input="ch" /></label>
        <label>Tebal awal<input v-model.number="p.width" type="number" min="2" max="40" @input="ch" /></label>
        <p class="hint">Siswa/guru menulis dengan jari atau pena saat pemutaran. Anotasi dapat disimpan sebagai gambar.</p>
      </template>

      <!-- Aktivitas -->
      <template v-else-if="c.type === 'activity'">
        <h5>Aktivitas: {{ p.template }}</h5>
        <ActivityEditor :key="c.id" :comp="c" :project-id="projectId" @change="ch" />
      </template>

      <h5 v-if="ed.objectives.length">Tujuan terkait objek ini</h5>
      <label v-for="o in ed.objectives" :key="o.id" class="inline obj"><input type="checkbox" :checked="(c.objectives ||= []).includes(o.id)" @change="toggleObjective(o.id, c.objectives!)" /> {{ o.code ? o.code + ' ' : '' }}{{ o.text }}</label>
      <div class="row wrap gap-top">
        <button class="btn sm" @click="duplicateSel">⧉ Duplikat</button>
        <button class="btn sm danger" @click="removeSelected">🗑 Hapus</button>
      </div>
    </template>
  </div>
</template>
