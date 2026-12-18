<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import type { PageData } from '@/types';
import { get, post } from '@/api';
import { assetStore, loadAssets, uploadAsset } from '../assets';
import { errMsg, toast } from '../ui';
import { fmtDate } from '@/renderer/util';
import { addComp, makeComp, ACTIVITY_DEFAULTS, ed } from './store';

const props = defineProps<{ projectId: number }>();
const emit = defineEmits<{ pagesCreated: [pages: PageData[]] }>();

const TASKS: Record<string, { n: string; d: string }> = {
  susun_draf: { n: '✨ Susun draf materi dari sumber', d: 'Unggah buku/modul (PDF, DOCX, TXT). AI menyusun beberapa layar lengkap dengan teks, poin penting, narasi, dan kuis.' },
  kerangka: { n: 'Kerangka pelajaran', d: 'Urutan kegiatan pendahuluan–inti–penutup dengan catatan guru.' },
  teks: { n: 'Teks bahan ajar', d: 'Paragraf singkat dan daftar istilah penting untuk satu layar.' },
  soal: { n: 'Soal & rubrik', d: 'Soal pilihan ganda, benar-salah, atau isian lengkap dengan kunci dan pembahasan.' },
  aktivitas: { n: 'Aktivitas IFP', d: 'Konfigurasi pasangkan, urutkan, seret-lepas, atau kuis.' },
  narasi: { n: 'Naskah narasi (dibacakan)', d: 'Naskah singkat untuk tombol Bacakan bahasa Indonesia.' },
  storyboard: { n: 'Storyboard video pendek', d: 'Adegan, visual, dan narasi untuk video yang akan dibuat.' },
  ilustrasi: { n: 'Rancangan ilustrasi', d: 'Deskripsi gambar, teks alternatif, dan kata kunci pencarian gambar berlisensi.' },
  periksa: { n: 'Periksa draf', d: 'Temuan faktual & pedagogis atas isi layar saat ini, untuk diperiksa guru.' },
};

const task = ref('susun_draf');
const form = reactive<any>({ instruction: '', screens: 6, include_quiz: true, about: '', count: 5, kinds: ['pilihan'], difficulty: 'campuran', template: 'match', seconds: 90, style: 'kartun ramah anak', length: 'pendek', extra_text: '', source_asset_ids: [] as number[] });
const jobs = ref<any[]>([]);
const info = ref<any>({ available: false, quota: {} });
const running = ref(false);
const openJob = ref<any>(null);
const editing = ref<any>(null);
const uploading = ref(0);

const docs = computed(() => assetStore.list.filter((a) => a.kind === 'document'));

async function load() {
  const r = await get(`projects/${props.projectId}/ai-jobs`);
  jobs.value = r.jobs;
  info.value = r;
}
onMounted(() => { load().catch((e) => toast(errMsg(e), 'err')); loadAssets(props.projectId).catch(() => {}); });

async function uploadDoc(e: Event) {
  const f = (e.target as HTMLInputElement).files?.[0];
  if (!f) return;
  uploading.value = 1;
  try {
    const r = await uploadAsset(props.projectId, f, { rights: 'milik_sendiri' }, (p) => (uploading.value = Math.max(1, p)));
    if (r.warning) toast(r.warning, 'info');
    form.source_asset_ids.push(r.asset.id);
  } catch (err) { toast(errMsg(err), 'err'); }
  uploading.value = 0;
  (e.target as HTMLInputElement).value = '';
}

async function run() {
  running.value = true;
  try {
    const r = await post(`projects/${props.projectId}/ai-jobs`, { task: task.value, input: { ...form } });
    jobs.value.unshift(r.job);
    if (r.job.status === 'berhasil') { openJob.value = r.job; toast('Draf AI siap ditinjau.'); }
    else if (r.job.status === 'gagal') toast(r.job.error || 'AI gagal.', 'err');
    else poll(r.job.id);
  } catch (e) { toast(errMsg(e), 'err'); }
  running.value = false;
  load().catch(() => {});
}
function poll(id: number, n = 0) {
  if (n > 60) return;
  setTimeout(async () => {
    const r = await get(`ai-jobs/${id}`).catch(() => null);
    if (!r) return;
    const i = jobs.value.findIndex((j) => j.id === id);
    if (i >= 0) jobs.value[i] = r.job;
    if (['menunggu', 'diproses'].includes(r.job.status)) poll(id, n + 1);
    else if (r.job.status === 'berhasil') toast('Draf AI siap ditinjau.');
  }, 4000);
}

async function decide(job: any, decision: 'diterima' | 'disunting' | 'ditolak', createPages = false) {
  try {
    const body: any = { decision, create_pages: createPages };
    if (decision === 'disunting' && editing.value) body.result = editing.value;
    const r = await post(`ai-jobs/${job.id}/decision`, body);
    Object.assign(job, r.job);
    if (r.pages?.length) { emit('pagesCreated', r.pages); toast(r.pages.length + ' layar dibuat dari draf AI. Periksa dan sunting sebelum dipakai.'); }
    else toast(decision === 'ditolak' ? 'Draf AI dibuang.' : 'Keputusan dicatat.');
    openJob.value = null;
    editing.value = null;
  } catch (e) { toast(errMsg(e), 'err'); }
}

function startEdit(job: any) { editing.value = JSON.parse(JSON.stringify(job.result)); }
const res = computed(() => editing.value || openJob.value?.result);

function q2(q: any) {
  if (q.kind === 'pilihan') return { kind: 'pilihan', prompt: q.prompt, options: q.options, answer: Math.max(0, q.answer_index), explanation: q.explanation };
  if (q.kind === 'benar_salah') return { kind: 'benar_salah', prompt: q.prompt, options: ['Benar', 'Salah'], answer: !!q.answer_bool, explanation: q.explanation };
  return { kind: 'isian', prompt: q.prompt, options: [], answer: q.accepted, explanation: q.explanation };
}
/** Sisipkan hasil ke layar aktif lalu catat sebagai diterima/disunting. */
async function insert(job: any) {
  const r = res.value;
  if (!ed.pages.length) return;
  switch (job.task) {
    case 'soal':
      addComp(makeComp('activity', { y: 200 }, { ...ACTIVITY_DEFAULTS.quiz, questions: r.questions.map(q2) }));
      break;
    case 'teks':
      addComp(makeComp('text', { x: 120, y: 200, w: 1680, h: 520 }, { text: (r.heading ? r.heading + '\n\n' : '') + r.paragraphs.join('\n\n'), fontSize: 38 }));
      if (r.terms?.length) addComp(makeComp('table', { x: 1180, y: 600, w: 620, h: 300 }, { rows: [['Istilah', 'Arti'], ...r.terms.map((t: any) => [t.term, t.meaning])], header: true, fontSize: 26 }));
      break;
    case 'aktivitas': {
      const t = r.template;
      const base: Record<string, any> = { ...ACTIVITY_DEFAULTS[t], instruction: r.instruction };
      if (t === 'match') base.pairs = r.pairs;
      if (t === 'sequence') base.items = r.items;
      if (t === 'quiz') base.questions = r.questions.map(q2);
      if (t === 'dragdrop') {
        base.targets = r.targets.map((l: string, i: number) => ({ id: 't' + i, label: l, color: ['#1769C2', '#14A39A', '#E2A021', '#B3475F'][i % 4] }));
        base.items = r.drag_items.map((d: any, i: number) => ({ id: 'i' + i, label: d.label, target: 't' + Math.max(0, r.targets.indexOf(d.target)) }));
      }
      addComp(makeComp('activity', { y: 200 }, base));
      break;
    }
    case 'narasi':
      addComp(makeComp('tts', { x: 120, y: 900 }, { text: r.script }));
      break;
    case 'storyboard':
      addComp(makeComp('table', { x: 120, y: 200, w: 1680, h: 700 }, { rows: [['Durasi', 'Visual', 'Narasi', 'Teks layar'], ...r.scenes.map((s: any) => [s.duration_seconds + ' dtk', s.visual, s.narration, s.on_screen_text])], header: true, fontSize: 22 }));
      break;
    case 'ilustrasi':
      addComp(makeComp('card', { x: 120, y: 200, w: 900, h: 560 }, { title: 'Rancangan ilustrasi', body: r.description + '\n\nAlt: ' + r.alt_text + '\nKata kunci: ' + r.keywords.join(', '), fontSize: 26 }));
      break;
  }
  await decide(job, editing.value ? 'disunting' : 'diterima');
}
const STATUS: Record<string, string> = { menunggu: '⏳ Menunggu', diproses: '⚙️ Diproses', berhasil: '✅ Berhasil', gagal: '❌ Gagal', dibatalkan: 'Dibatalkan' };
</script>

<template>
  <div class="aipanel">
    <div v-if="!info.available" class="notice warn">AI belum diaktifkan di server. Admin perlu mengisi <code>ANTHROPIC_API_KEY</code> di berkas <code>.env</code>. Semua fitur lain tetap dapat dipakai secara manual.</div>
    <div v-else class="muted small">Model: {{ info.model }} · Kuota hari ini: {{ info.quota.user_used }}/{{ info.quota.user_max }} (Anda), {{ info.quota.school_used }}/{{ info.quota.school_max }} (sekolah)</div>

    <label>Jenis bantuan<select v-model="task"><option v-for="(t, k) in TASKS" :key="k" :value="k">{{ t.n }}</option></select></label>
    <p class="hint">{{ TASKS[task].d }}</p>

    <template v-if="task === 'susun_draf' || task === 'kerangka'">
      <h5>Materi sumber</h5>
      <label v-for="d in docs" :key="d.id" class="inline"><input v-model="form.source_asset_ids" type="checkbox" :value="d.id" /> 📄 {{ d.name }} <small v-if="!d.has_text" class="danger">(teks tidak terbaca)</small></label>
      <label class="btn sm upl">{{ uploading ? 'Mengunggah ' + uploading + '%' : '⬆ Unggah materi (PDF/DOCX/TXT)' }}<input type="file" accept=".pdf,.docx,.txt" hidden @change="uploadDoc" /></label>
      <label>atau tempel teks sumber<textarea v-model="form.extra_text" rows="3" placeholder="Tempel ringkasan bab, LKS, atau catatan Anda…" /></label>
      <label v-if="task === 'susun_draf'">Jumlah layar<input v-model.number="form.screens" type="number" min="2" max="15" /></label>
      <label v-if="task === 'susun_draf'" class="inline"><input v-model="form.include_quiz" type="checkbox" /> Sertakan kuis</label>
    </template>
    <template v-if="['teks', 'narasi', 'storyboard', 'ilustrasi'].includes(task)">
      <label>Tentang<input v-model="form.about" placeholder="mis. bagian-bagian tumbuhan" /></label>
    </template>
    <template v-if="task === 'teks'"><label>Panjang<select v-model="form.length"><option>pendek</option><option>sedang</option></select></label></template>
    <template v-if="task === 'soal'">
      <div class="row"><label>Jumlah<input v-model.number="form.count" type="number" min="1" max="20" /></label>
        <label>Kesulitan<select v-model="form.difficulty"><option>mudah</option><option>sedang</option><option>sulit</option><option>campuran</option></select></label></div>
      <div class="row wrap"><label class="inline"><input v-model="form.kinds" type="checkbox" value="pilihan" /> Pilihan ganda</label><label class="inline"><input v-model="form.kinds" type="checkbox" value="benar_salah" /> Benar/salah</label><label class="inline"><input v-model="form.kinds" type="checkbox" value="isian" /> Isian</label></div>
    </template>
    <template v-if="task === 'aktivitas'"><label>Templat<select v-model="form.template"><option value="match">Pasangkan</option><option value="sequence">Urutkan</option><option value="dragdrop">Seret-lepas</option><option value="quiz">Kuis</option></select></label></template>
    <template v-if="task === 'storyboard'"><label>Durasi (detik)<input v-model.number="form.seconds" type="number" min="15" max="600" /></label></template>
    <template v-if="task === 'ilustrasi'"><label>Gaya<input v-model="form.style" /></label></template>
    <label>Permintaan khusus (opsional)<textarea v-model="form.instruction" rows="2" placeholder="mis. gunakan contoh makanan khas daerah" /></label>
    <button class="btn primary block" :disabled="running || !info.available" @click="run">{{ running ? 'AI sedang menyusun… (bisa 1–2 menit)' : 'Minta draf AI' }}</button>
    <p class="hint">Hasil AI selalu berupa draf. Anda yang memeriksa, menyunting, lalu memutuskan.</p>

    <h5>Riwayat permintaan</h5>
    <div v-for="j in jobs" :key="j.id" class="ai-job" :class="j.status">
      <div class="row between"><b>{{ TASKS[j.task]?.n || j.task }}</b><span>{{ STATUS[j.status] }}</span></div>
      <div class="small muted">{{ j.user }} · {{ fmtDate(j.created_at) }}<template v-if="j.decision"> · {{ j.decision }} oleh {{ j.decided_by }}</template></div>
      <div v-if="j.error" class="small danger">{{ j.error }}</div>
      <button v-if="j.status === 'berhasil' && !j.decision" class="btn sm" @click="openJob = j; editing = null">Tinjau draf</button>
    </div>

    <!-- Tinjau hasil -->
    <div v-if="openJob" class="modal" @click.self="openJob = null">
      <div class="modal-box wide">
        <div class="row between"><h3>Tinjau draf AI · {{ TASKS[openJob.task]?.n }}</h3><button class="btn ghost" @click="openJob = null">✕</button></div>
        <div class="notice">Status: <b>DRAF</b>. Periksa kebenaran isi, kesesuaian kurikulum, dan hak cipta sebelum menerima.</div>
        <div class="ai-result">
          <template v-if="openJob.task === 'susun_draf'">
            <p v-if="res.catatan_pemeriksaan" class="hint">📝 {{ res.catatan_pemeriksaan }}</p>
            <div v-for="(s, i) in res.screens" :key="i" class="ai-screen">
              <template v-if="editing">
                <input v-model="s.title" /><textarea v-model="s.body" rows="3" />
                <input :value="s.key_points.join(' | ')" @input="s.key_points = ($event.target as HTMLInputElement).value.split('|').map((x: string) => x.trim()).filter(Boolean)" />
                <textarea v-model="s.narration" rows="2" placeholder="Narasi" /><textarea v-model="s.teacher_notes" rows="2" placeholder="Catatan guru" />
                <div v-for="(q, qi) in s.questions" :key="qi" class="row"><input v-model="q.prompt" /><button class="link danger" @click="s.questions.splice(qi, 1)">✕</button></div>
                <button class="link danger" @click="res.screens.splice(i, 1)">Hapus layar ini</button>
              </template>
              <template v-else>
                <b>{{ Number(i) + 1 }}. {{ s.title }}</b> <small class="muted">({{ s.kind }}, {{ s.duration_minutes }} mnt)</small>
                <p>{{ s.body }}</p>
                <ul v-if="s.key_points.length"><li v-for="k in s.key_points" :key="k">{{ k }}</li></ul>
                <p v-if="s.questions.length" class="small">❓ {{ s.questions.length }} soal: {{ s.questions.map((q: any) => q.prompt).join(' · ') }}</p>
                <p v-if="s.image_idea" class="small muted">🖼 {{ s.image_idea }}</p>
                <p class="small muted">👩‍🏫 {{ s.teacher_notes }}</p>
              </template>
            </div>
          </template>
          <template v-else-if="openJob.task === 'kerangka'">
            <div v-for="(s, i) in res.steps" :key="i" class="ai-screen"><b>{{ s.phase }} · {{ s.title }}</b> ({{ s.duration_minutes }} mnt)<p>{{ s.activity }}</p><p class="small muted">{{ s.teacher_notes }}</p></div>
          </template>
          <template v-else-if="openJob.task === 'soal'">
            <div v-for="(q, i) in res.questions" :key="i" class="ai-screen">
              <template v-if="editing"><textarea v-model="q.prompt" rows="2" /><input v-for="(_o, oi) in q.options" :key="oi" v-model="q.options[oi]" /><textarea v-model="q.explanation" rows="2" /></template>
              <template v-else><b>{{ Number(i) + 1 }}. {{ q.prompt }}</b> <small>({{ q.kind }}, {{ q.difficulty }})</small>
                <ol type="A" v-if="q.options.length"><li v-for="(o, oi) in q.options" :key="oi" :class="{ okc: q.kind === 'pilihan' && oi === q.answer_index }">{{ o }}</li></ol>
                <p v-if="q.kind === 'benar_salah'">Kunci: {{ q.answer_bool ? 'Benar' : 'Salah' }}</p><p v-if="q.kind === 'isian'">Kunci: {{ q.accepted.join(' / ') }}</p>
                <p class="small muted">{{ q.explanation }}</p></template>
            </div>
            <h5 v-if="res.rubric?.length">Rubrik</h5>
            <table v-if="res.rubric?.length" class="tbl"><tr v-for="(r, i) in res.rubric" :key="i"><td>{{ r.criteria }}</td><td>{{ r.score }}</td><td>{{ r.description }}</td></tr></table>
          </template>
          <template v-else-if="openJob.task === 'periksa'">
            <p>{{ res.summary }}</p>
            <div v-for="(f, i) in res.findings" :key="i" class="finding" :class="f.level"><b>{{ f.level }} · {{ f.category }}</b> — {{ f.location }}<div>{{ f.message }}</div><div class="small">Saran: {{ f.suggestion }}</div></div>
          </template>
          <pre v-else class="ai-raw">{{ JSON.stringify(res, null, 2) }}</pre>
        </div>
        <div class="row end wrap">
          <button class="btn danger" @click="decide(openJob, 'ditolak')">Buang</button>
          <button v-if="!editing && ['susun_draf', 'soal'].includes(openJob.task)" class="btn" @click="startEdit(openJob)">✎ Sunting dulu</button>
          <button v-if="openJob.task === 'susun_draf' || openJob.task === 'kerangka'" class="btn primary" @click="decide(openJob, editing ? 'disunting' : 'diterima', true)">Terima & buat layar</button>
          <button v-else-if="openJob.task === 'periksa'" class="btn primary" @click="decide(openJob, 'diterima')">Tandai sudah ditinjau</button>
          <button v-else class="btn primary" @click="insert(openJob)">Sisipkan ke layar ini</button>
        </div>
      </div>
    </div>
  </div>
</template>
