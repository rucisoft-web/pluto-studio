<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { useRouter } from 'vue-router';
import { get, post } from '@/api';
import { activeSchools, session } from '../session';
import { errMsg, toast } from '../ui';

const router = useRouter();
const step = ref(1);
const templates = ref<any[]>([]);
const busy = ref(false);
const f = reactive({
  school_id: activeSchools()[0]?.school_id || 0,
  title: '', jenjang: 'SD', grade: 4, phase: '', subject: 'Matematika', topic: '', description: '', duration_minutes: 35, prerequisites: '',
  template: 'pelajaran', rights_mode: 'school',
  objectives: [{ code: '', text: '', indicator: '' }] as { code: string; text: string; indicator: string }[],
});
const phase = computed(() => (f.grade <= 2 ? 'A' : f.grade <= 4 ? 'B' : 'C'));
onMounted(async () => { templates.value = (await get('templates')).templates; });

function next() {
  if (step.value === 1 && (!f.title.trim() || !f.subject)) return toast('Isi judul dan mata pelajaran.', 'err');
  step.value++;
}
async function create() {
  busy.value = true;
  try {
    const r = await post('projects', { ...f, phase: f.phase || phase.value, objectives: f.objectives.filter((o) => o.text.trim()) });
    toast('Proyek dibuat. Selamat berkarya!');
    router.push('/proyek/' + r.project.id + '/editor');
  } catch (e) { toast(errMsg(e), 'err'); }
  busy.value = false;
}
</script>

<template>
  <div class="wizard">
    <h1>Buat materi baru</h1>
    <ol class="wiz-steps"><li :class="{ on: step >= 1 }">1. Identitas</li><li :class="{ on: step >= 2 }">2. Tujuan pembelajaran</li><li :class="{ on: step >= 3 }">3. Templat</li></ol>

    <div v-if="step === 1" class="card form">
      <label v-if="activeSchools().length > 1">Sekolah<select v-model="f.school_id"><option v-for="m in activeSchools()" :key="m.school_id" :value="m.school_id">{{ m.school }}</option></select></label>
      <div v-else class="muted">Sekolah: <b>{{ activeSchools()[0]?.school }}</b></div>
      <label>Judul materi *<input v-model="f.title" placeholder="mis. Mengenal Pecahan Sederhana" /></label>
      <div class="grid3">
        <label>Jenjang<select v-model="f.jenjang"><option>SD</option><option>SMP</option><option>SMA</option></select></label>
        <label>Kelas *<select v-model.number="f.grade"><option v-for="g in 6" :key="g" :value="g">Kelas {{ g }}</option></select></label>
        <label>Fase<input v-model="f.phase" :placeholder="'Otomatis: ' + phase" /></label>
      </div>
      <div class="grid2">
        <label>Mata pelajaran *<select v-model="f.subject"><option v-for="s in session.me?.subjects" :key="s">{{ s }}</option></select></label>
        <label>Alokasi waktu (menit)<input v-model.number="f.duration_minutes" type="number" min="5" /></label>
      </div>
      <label>Topik / bab<input v-model="f.topic" placeholder="mis. Pecahan satu per dua dan satu per empat" /></label>
      <label>Deskripsi singkat<textarea v-model="f.description" rows="2" /></label>
      <label>Kemampuan prasyarat<textarea v-model="f.prerequisites" rows="2" placeholder="mis. Siswa sudah memahami pembagian sama banyak" /></label>
      <div class="row end"><button class="btn primary" @click="next">Lanjut →</button></div>
    </div>

    <div v-if="step === 2" class="card form">
      <p class="hint">Tuliskan tujuan pembelajaran (TP) dan indikatornya. Tujuan dapat ditautkan ke layar dan aktivitas, lalu Studio menampilkan tujuan yang belum punya aktivitas.</p>
      <div v-for="(o, i) in f.objectives" :key="i" class="obj-row">
        <input v-model="o.code" class="code" placeholder="Kode (TP 1)" />
        <textarea v-model="o.text" rows="2" placeholder="Peserta didik dapat …" />
        <textarea v-model="o.indicator" rows="2" placeholder="Indikator keberhasilan" />
        <button class="link danger" :disabled="f.objectives.length < 2" @click="f.objectives.splice(i, 1)">✕</button>
      </div>
      <button class="btn sm" @click="f.objectives.push({ code: 'TP ' + (f.objectives.length + 1), text: '', indicator: '' })">+ Tujuan</button>
      <div class="row between"><button class="btn" @click="step--">← Kembali</button><button class="btn primary" @click="next">Lanjut →</button></div>
    </div>

    <div v-if="step === 3" class="card form">
      <div class="tpl-grid">
        <button v-for="t in templates" :key="t.key" class="tpl" :class="{ on: f.template === t.key }" @click="f.template = t.key"><b>{{ t.name }}</b><span>{{ t.desc }}</span></button>
      </div>
      <label>Lingkup hak penggunaan
        <select v-model="f.rights_mode"><option value="school">Sekolah (dipakai internal sekolah)</option><option value="private">Pribadi</option><option value="marketplace">Akan diajukan ke Marketplace</option></select>
      </label>
      <p class="hint">Setelah dibuat, Anda bisa menambahkan sumber/rujukan dan mengunggah materi (PDF/DOCX) untuk dibantu AI menyusun draf.</p>
      <div class="row between"><button class="btn" @click="step--">← Kembali</button><button class="btn primary lg" :disabled="busy" @click="create">{{ busy ? 'Membuat…' : 'Buat & buka editor' }}</button></div>
    </div>
  </div>
</template>
