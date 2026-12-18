<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { RIGHTS } from '@/types';
import { ApiError, del, get, post, put } from '@/api';
import { session } from '../session';
import { confirmBox, errMsg, toast } from '../ui';
import { fmtDate, fmtSize } from '@/renderer/util';
import Thumb from '../components/Thumb.vue';
import Findings from '../components/Findings.vue';

const route = useRoute();
const router = useRouter();
const id = Number(route.params.id);
const d = ref<any>(null);
const tab = ref<string>((route.query.tab as string) || 'ringkasan');
watch(tab, (t) => router.replace({ query: { tab: t } }));
const meta = reactive<any>({});
const coverage = ref<any[]>([]);
const versions = ref<any>(null);
const validation = ref<any>(null);
const audit = ref<any[]>([]);
const comments = ref<any[]>([]);
const objForm = reactive<any>({ id: null, code: '', text: '', indicator: '' });
const srcForm = ref<any>(null);
const collabEmail = ref('');
const collabPublish = ref(false);
const teachers = ref<any[]>([]);
const lockNote = ref('');
const publishForm = ref<any>(null);
const busy = ref('');

async function load() {
  try {
    d.value = await get(`projects/${id}`);
    Object.assign(meta, d.value.project);
    coverage.value = (await get(`projects/${id}/coverage`)).coverage;
  } catch (e) { toast(errMsg(e), 'err'); }
}
async function loadTab() {
  try {
    if (tab.value === 'versi') { versions.value = await get(`projects/${id}/versions`); if (!validation.value) validation.value = await get(`projects/${id}/validate`); }
    if (tab.value === 'riwayat') audit.value = (await get(`projects/${id}/audit`)).events;
    if (tab.value === 'komentar') comments.value = (await get(`projects/${id}/comments`)).comments;
    if (tab.value === 'tim' && d.value?.can.manage) teachers.value = (await get(`projects/${id}/teachers`)).teachers;
  } catch (e) { toast(errMsg(e), 'err'); }
}
onMounted(async () => { await load(); loadTab(); });
watch(tab, loadTab);

const can = computed(() => d.value?.can || {});
async function saveMeta() {
  try { await put(`projects/${id}`, meta); toast('Identitas materi disimpan.'); load(); } catch (e) { toast(errMsg(e), 'err'); }
}
async function saveObjective() {
  if (!objForm.text.trim()) return;
  try {
    await (objForm.id ? put(`projects/${id}/objectives/${objForm.id}`, objForm) : post(`projects/${id}/objectives`, objForm));
    Object.assign(objForm, { id: null, code: '', text: '', indicator: '' });
    load();
  } catch (e) { toast(errMsg(e), 'err'); }
}
async function delObjective(o: any) { if (await confirmBox('Hapus tujuan?', o.text, 'Hapus', true)) { await del(`projects/${id}/objectives/${o.id}`); load(); } }
function newSource() { srcForm.value = { kind: 'buku', title: '', author: '', publisher: '', edition: '', pages: '', url: '', rights: 'kutipan_wajar', license: '', attribution: '' }; }
async function saveSource() {
  try {
    const s = srcForm.value;
    await (s.id ? put(`projects/${id}/sources/${s.id}`, s) : post(`projects/${id}/sources`, s));
    srcForm.value = null; load(); toast('Sumber disimpan.');
  } catch (e) { toast(errMsg(e), 'err'); }
}
async function delSource(s: any) { if (await confirmBox('Hapus sumber?', s.title, 'Hapus', true)) { await del(`projects/${id}/sources/${s.id}`); load(); } }
async function addCollab() {
  try { await post(`projects/${id}/collaborators`, { email: collabEmail.value, can_publish: collabPublish.value }); collabEmail.value = ''; toast('Kolaborator ditambahkan.'); load(); } catch (e) { toast(errMsg(e), 'err'); }
}
async function rmCollab(c: any) { if (await confirmBox('Cabut akses?', c.name, 'Cabut', true)) { await del(`projects/${id}/collaborators/${c.id}`); load(); } }

async function lock() {
  busy.value = 'lock';
  try {
    const r = await post(`projects/${id}/versions`, { note: lockNote.value });
    toast(r.existing ? 'Tidak ada perubahan sejak versi ' + r.version.label + '.' : 'Versi ' + r.version.label + ' dikunci.', r.existing ? 'info' : 'ok');
    lockNote.value = '';
    versions.value = await get(`projects/${id}/versions`);
    load();
  } catch (e) { toast(errMsg(e), 'err'); }
  busy.value = '';
}
async function revalidate() { validation.value = await get(`projects/${id}/validate`); }
async function requestReview(v: any) {
  try { await post(`versions/${v.id}/review`, {}); toast('Tinjauan diajukan ke penelaah sekolah.'); versions.value = await get(`projects/${id}/versions`); load(); } catch (e) { toast(errMsg(e), 'err'); }
}
async function exportV(v: any, confirm = false) {
  busy.value = 'exp' + v.id;
  try {
    const r = await post(`versions/${v.id}/export`, { confirm_warnings: confirm });
    toast(r.existing ? 'Paket sudah tersedia untuk versi ini.' : r.export.status === 'berhasil' ? 'Pluto Media berhasil dibuat.' : 'Ekspor gagal. Lihat log.', r.export.status === 'gagal' ? 'err' : 'ok');
    versions.value = await get(`projects/${id}/versions`);
    if (r.export.download_url) window.location.href = r.export.download_url;
  } catch (e) {
    if (e instanceof ApiError && e.status === 409 && e.data?.needs_confirmation) {
      validation.value = e.data.validation;
      busy.value = '';
      if (await confirmBox('Ada peringatan', e.message + ' Anda sudah memeriksa peringatan tersebut?', 'Ya, ekspor')) return exportV(v, true);
    } else if (e instanceof ApiError && e.data?.validation) { validation.value = e.data.validation; toast(e.message, 'err'); }
    else toast(errMsg(e), 'err');
  }
  busy.value = '';
}
const mkt = computed(() => session.me?.user.marketplace);
async function publish() {
  busy.value = 'pub';
  try {
    const r = await post(`versions/${publishForm.value.v.id}/publish`, publishForm.value);
    toast(r.marketplace ? r.message : 'Diajukan ke Marketplace.', r.findings?.some((f: any) => f.level === 'error') ? 'info' : 'ok');
    if (r.url) mkResult.value = r;
    publishForm.value = null; versions.value = await get(`projects/${id}/versions`); load();
  } catch (e) { toast(errMsg(e), 'err'); } finally { busy.value = ''; }
}
const mkResult = ref<any>(null);
async function syncMarketplace() {
  try { const r = await post(`projects/${id}/marketplace-sync`); toast(r.marketplace ? 'Status Marketplace: ' + r.marketplace.status_label : 'Belum ada karya ini di Marketplace.'); versions.value = await get(`projects/${id}/versions`); load(); } catch (e) { toast(errMsg(e), 'err'); }
}
async function withdraw(pr: any) { if (await confirmBox('Tarik publikasi?', 'Listing akan ditarik dari Marketplace.', 'Tarik', true)) { await post(`publish-requests/${pr.id}/withdraw`); versions.value = await get(`projects/${id}/versions`); load(); } }
async function dup() { const r = await post(`projects/${id}/duplicate`); router.push('/proyek/' + r.project.id); }
async function archive() { await post(`projects/${id}/archive`, { restore: d.value.project.archived }); load(); toast(d.value.project.archived ? 'Dipulihkan.' : 'Diarsipkan.'); }
async function remove() { if (await confirmBox('Hapus materi?', 'Materi dan semua layarnya akan dihapus. Versi yang sudah diekspor tetap tercatat di audit.', 'Hapus', true)) { await del(`projects/${id}`); router.push('/'); } }
async function addComment(body: string) { const r = await post(`projects/${id}/comments`, { body }); comments.value.unshift(r.comment); }
const ACT: Record<string, string> = { proyek_dibuat: 'membuat proyek', versi_dikunci: 'mengunci versi', tinjauan_diajukan: 'mengajukan tinjauan', tinjauan_disetujui: 'menyetujui tinjauan', tinjauan_perlu_revisi: 'meminta revisi', ekspor_diminta: 'mengekspor', paket_diunduh: 'mengunduh paket', ai_diminta: 'meminta AI', ai_diterima: 'menerima draf AI', ai_disunting: 'menyunting & menerima draf AI', ai_ditolak: 'membuang draf AI', aset_diunggah: 'mengunggah aset', layar_dihapus: 'menghapus layar', publikasi_diajukan: 'mengajukan ke Marketplace', kurasi_terbit: 'menerbitkan', kurasi_ditolak: 'menolak publikasi', kolaborator_ditambah: 'menambah kolaborator', akses_ditolak: 'ditolak aksesnya', proyek_diarsipkan: 'mengarsipkan', proyek_diduplikasi: 'menduplikasi' };
const newCm = ref('');
</script>

<template>
  <div v-if="d" class="project">
    <div class="proj-head">
      <div>
        <div class="crumbs"><router-link to="/">Beranda</router-link> › {{ d.project.subject }} · Kelas {{ d.project.grade }}</div>
        <h1>{{ d.project.title }} <span class="badge" :class="'st-' + d.project.status">{{ d.project.status_label }}</span></h1>
        <div class="muted">{{ d.project.school }} · pemilik {{ d.project.owner }} · peran Anda: <b>{{ d.my_role }}</b></div>
      </div>
      <div class="row wrap">
        <router-link :to="'/proyek/' + id + '/editor'" class="btn primary lg">{{ can.edit ? '✎ Buka editor' : '👁 Lihat isi' }}</router-link>
        <button class="btn" @click="dup">⧉ Duplikat</button>
        <button v-if="can.manage" class="btn" @click="archive">{{ d.project.archived ? 'Pulihkan' : 'Arsipkan' }}</button>
        <button v-if="can.manage" class="btn danger" @click="remove">Hapus</button>
      </div>
    </div>

    <nav class="tabs">
      <button v-for="(n, k) in { ringkasan: 'Ringkasan & peta materi', tujuan: 'Tujuan & sumber', tim: 'Kolaborator', versi: 'Versi, tinjauan & ekspor', komentar: 'Komentar', riwayat: 'Riwayat' }" :key="k" :class="{ on: tab === k }" @click="tab = k">{{ n }}</button>
    </nav>

    <!-- Ringkasan -->
    <section v-if="tab === 'ringkasan'" class="grid-2">
      <div class="card form">
        <h3>Identitas materi</h3>
        <fieldset :disabled="!can.edit">
          <label>Judul<input v-model="meta.title" /></label>
          <div class="grid3"><label>Kelas<input v-model.number="meta.grade" type="number" min="1" max="12" /></label><label>Fase<input v-model="meta.phase" /></label><label>Durasi (menit)<input v-model.number="meta.duration_minutes" type="number" /></label></div>
          <label>Mata pelajaran<select v-model="meta.subject"><option v-for="s in session.me?.subjects" :key="s">{{ s }}</option></select></label>
          <label>Topik<input v-model="meta.topic" /></label>
          <label>Deskripsi<textarea v-model="meta.description" rows="3" /></label>
          <label>Prasyarat<textarea v-model="meta.prerequisites" rows="2" /></label>
          <label v-if="can.manage">Lingkup hak<select v-model="meta.rights_mode"><option value="school">Sekolah</option><option value="private">Pribadi</option><option value="marketplace">Marketplace</option></select></label>
          <button class="btn primary" @click="saveMeta">Simpan</button>
        </fieldset>
      </div>
      <div class="card">
        <h3>Peta materi ({{ d.pages.length }} layar · {{ d.pages.reduce((s: number, p: any) => s + p.duration_minutes, 0) }} menit)</h3>
        <div class="map">
          <router-link v-for="(p, i) in d.pages" :key="p.uid" :to="{ path: '/proyek/' + id + '/editor', query: { layar: i } }" class="map-item">
            <Thumb :page="p" />
            <div><b>{{ String(Number(i) + 1).padStart(2, '0') }} {{ p.title }}</b><div class="small muted">{{ p.kind }} · {{ p.duration_minutes }} mnt · {{ p.components.length }} objek</div></div>
          </router-link>
        </div>
        <h3>Cakupan tujuan</h3>
        <div v-for="c in coverage" :key="c.id" class="cov" :class="{ gap: !c.activities }">
          <b>{{ c.code }}</b> {{ c.text }}
          <div class="small">{{ c.pages.length ? 'Layar: ' + c.pages.join(', ') : 'Belum ditautkan ke layar' }} · {{ c.activities }} layar beraktivitas <span v-if="!c.activities" class="danger">⚠ belum ada aktivitas</span></div>
        </div>
        <p v-if="!coverage.length" class="muted">Belum ada tujuan pembelajaran.</p>
      </div>
    </section>

    <!-- Tujuan & sumber -->
    <section v-if="tab === 'tujuan'" class="grid-2">
      <div class="card">
        <h3>Tujuan pembelajaran</h3>
        <div v-for="o in d.objectives" :key="o.id" class="obj">
          <div><b>{{ o.code }}</b> {{ o.text }}<div v-if="o.indicator" class="small muted">Indikator: {{ o.indicator }}</div></div>
          <span v-if="can.edit"><button class="link" @click="Object.assign(objForm, o)">Ubah</button><button class="link danger" @click="delObjective(o)">Hapus</button></span>
        </div>
        <div v-if="can.edit" class="form sub">
          <div class="row"><input v-model="objForm.code" class="code" placeholder="Kode" /><input v-model="objForm.text" placeholder="Peserta didik dapat …" /></div>
          <input v-model="objForm.indicator" placeholder="Indikator keberhasilan" />
          <button class="btn sm primary" @click="saveObjective">{{ objForm.id ? 'Simpan perubahan' : '+ Tambah tujuan' }}</button>
        </div>
      </div>
      <div class="card">
        <div class="row between"><h3>Sumber & hak penggunaan</h3><button v-if="can.edit" class="btn sm primary" @click="newSource">+ Sumber</button></div>
        <table class="tbl">
          <tr><th>Sumber</th><th>Hak</th><th /></tr>
          <tr v-for="s in d.sources" :key="s.id">
            <td><b>{{ s.title }}</b><div class="small muted">{{ [s.author, s.publisher, s.edition, s.pages && 'hlm. ' + s.pages].filter(Boolean).join(' · ') }}</div><div v-if="s.attribution" class="small">{{ s.attribution }}</div></td>
            <td><span class="badge" :class="s.rights === 'belum_jelas' ? 'warn' : 'ok'">{{ RIGHTS[s.rights] }}</span></td>
            <td v-if="can.edit"><button class="link" @click="srcForm = { ...s }">Ubah</button><button class="link danger" @click="delSource(s)">Hapus</button></td>
          </tr>
        </table>
        <p v-if="!d.sources.length" class="muted">Catat buku teks, modul, atau situs yang menjadi rujukan materi.</p>
      </div>
      <div v-if="srcForm" class="modal" @click.self="srcForm = null">
        <div class="modal-box form">
          <h3>{{ srcForm.id ? 'Ubah' : 'Tambah' }} sumber</h3>
          <div class="grid2"><label>Jenis<select v-model="srcForm.kind"><option value="buku">Buku</option><option value="berkas">Berkas</option><option value="situs">Situs</option><option value="lainnya">Lainnya</option></select></label><label>Judul *<input v-model="srcForm.title" /></label></div>
          <div class="grid2"><label>Penulis<input v-model="srcForm.author" /></label><label>Penerbit<input v-model="srcForm.publisher" /></label></div>
          <div class="grid3"><label>Edisi<input v-model="srcForm.edition" /></label><label>Halaman<input v-model="srcForm.pages" /></label><label>URL (bila ada)<input v-model="srcForm.url" /></label></div>
          <div class="grid2"><label>Hak penggunaan<select v-model="srcForm.rights"><option v-for="(v, k) in RIGHTS" :key="k" :value="k">{{ v }}</option></select></label><label>Lisensi<input v-model="srcForm.license" placeholder="mis. CC BY-SA 4.0" /></label></div>
          <label>Atribusi<textarea v-model="srcForm.attribution" rows="2" /></label>
          <div class="row end"><button class="btn" @click="srcForm = null">Batal</button><button class="btn primary" @click="saveSource">Simpan</button></div>
        </div>
      </div>
    </section>

    <!-- Kolaborator -->
    <section v-if="tab === 'tim'" class="card">
      <h3>Kolaborator</h3>
      <p class="hint">Kolaborator dapat menyunting layar dan aset serta memberi komentar. Hak mengajukan publikasi hanya bila Anda izinkan.</p>
      <div v-for="c in d.collaborators" :key="c.id" class="row between collab">
        <div><b>{{ c.name }}</b> <span class="muted">{{ c.email }}</span> <span v-if="c.can_publish" class="badge ok">boleh publikasi</span></div>
        <button v-if="can.manage" class="link danger" @click="rmCollab(c)">Cabut</button>
      </div>
      <p v-if="!d.collaborators.length" class="muted">Belum ada kolaborator.</p>
      <div v-if="can.manage" class="row wrap form sub">
        <input v-model="collabEmail" list="teachers" placeholder="Email guru di sekolah yang sama" />
        <datalist id="teachers"><option v-for="t in teachers" :key="t.id" :value="t.email">{{ t.name }}</option></datalist>
        <label class="inline"><input v-model="collabPublish" type="checkbox" /> Boleh mengajukan publikasi</label>
        <button class="btn primary" @click="addCollab">Undang</button>
      </div>
    </section>

    <!-- Versi -->
    <section v-if="tab === 'versi'" class="grid-2 versi">
      <div>
        <div class="card">
          <h3>1. Validasi draf saat ini</h3>
          <Findings v-if="validation" :result="validation" @go="(f) => router.push({ path: '/proyek/' + id + '/editor', query: { layar: d.pages.findIndex((p: any) => p.uid === f.page_uid) } })" />
          <button class="btn sm" @click="revalidate">↻ Periksa ulang</button>
        </div>
        <div v-if="can.edit" class="card">
          <h3>2. Kunci versi</h3>
          <p class="hint">Mengunci menyimpan snapshot isi, aset, hash, penulis, dan waktu. Versi terkunci tidak berubah; revisi berikutnya menjadi versi baru.</p>
          <input v-model="lockNote" placeholder="Catatan versi (opsional)" />
          <button class="btn primary" :disabled="busy === 'lock'" @click="lock">🔒 Kunci versi dari draf</button>
        </div>
      </div>
      <div class="card">
        <h3>Daftar versi</h3>
        <div v-for="v in versions?.versions || []" :key="v.id" class="version">
          <div class="row between">
            <div><b>Versi {{ v.label }}</b> <span class="badge" :class="v.status === 'disetujui' ? 'ok' : ''">{{ v.status }}</span></div>
            <router-link :to="'/versi/' + v.id" class="btn sm">▶ Pratinjau</router-link>
          </div>
          <div class="small muted">oleh {{ v.created_by }} · {{ fmtDate(v.created_at) }} · hash {{ v.snapshot_hash.slice(0, 12) }}…</div>
          <div v-if="v.note" class="small">📝 {{ v.note }}</div>
          <div v-if="v.approved_by" class="small ok">✔ Disetujui {{ v.approved_by }} · {{ fmtDate(v.approved_at) }}</div>
          <div v-for="r in v.reviews" :key="r.id" class="small review" :class="r.status">Tinjauan: <b>{{ r.status }}</b><template v-if="r.reviewer"> oleh {{ r.reviewer }}</template><template v-if="r.note"> — “{{ r.note }}”</template></div>
          <div v-for="e in v.exports" :key="e.id" class="small export">
            📦 Ekspor {{ e.status }} · {{ fmtSize(e.size) }} · {{ fmtDate(e.created_at) }}
            <a v-if="e.download_url" :href="e.download_url" class="btn sm teal">⬇ Unduh .pluto</a>
            <details><summary>Log & hash</summary><div class="mono">SHA-256 {{ e.package_hash }}</div><div v-for="(l, i) in e.log" :key="i" class="mono">{{ l.m }}</div></details>
          </div>
          <div v-for="pr in v.publish" :key="pr.id" class="small">🛒 Marketplace: <b>{{ pr.status }}</b>
            <template v-if="pr.channel === 'marketplace'"> · {{ pr.marketplace_status }} <a v-if="pr.marketplace_url" :href="pr.marketplace_url" target="_blank" rel="noopener">Buka di Marketplace ↗</a> <button class="link" @click="syncMarketplace">⟳ Perbarui status</button></template>
            <span v-if="pr.curator_note">— {{ pr.curator_note }}</span> <button v-if="pr.channel !== 'marketplace' && (pr.status === 'terbit' || pr.status === 'diajukan')" class="link danger" @click="withdraw(pr)">Tarik</button></div>
          <div v-if="can.edit" class="row wrap gap-top">
            <button v-if="!v.reviews.some((r: any) => r.status === 'menunggu') && v.status !== 'disetujui'" class="btn sm" @click="requestReview(v)">📝 Ajukan tinjauan sekolah</button>
            <button class="btn sm teal" :disabled="busy === 'exp' + v.id" @click="exportV(v)">{{ busy === 'exp' + v.id ? 'Mengemas…' : '📦 Ekspor Pluto Media (.pluto)' }}</button>
            <button v-if="can.publish && v.approved_by && !v.publish.some((p: any) => ['diajukan', 'terbit'].includes(p.status))" class="btn sm" @click="publishForm = { v, confirm_rights: false, price: 0, listing_note: '' }">🛒 {{ mkt?.url ? 'Kirim ke Marketplace' : 'Ajukan ke Marketplace' }}</button>
          </div>
        </div>
        <p v-if="versions && !versions.versions.length" class="muted">Belum ada versi. Kunci draf untuk membuat versi pertama.</p>
      </div>
      <div v-if="publishForm" class="modal" @click.self="publishForm = null">
        <div class="modal-box form">
          <h3>{{ mkt?.url ? 'Kirim' : 'Ajukan' }} versi {{ publishForm.v.label }} ke Marketplace</h3>
          <template v-if="mkt?.url">
            <div v-if="!mkt.connected" class="notice warn">Akun Marketplace belum terhubung. <router-link to="/profil">Hubungkan di Profil</router-link> dengan Token Studio dari Marketplace.</div>
            <div v-else class="notice">Berkas .pluto hasil ekspor versi ini dikirim ke <b>{{ mkt.url }}</b> sebagai draf di <b>Karya saya</b> ({{ mkt.creator }}). Harga, gambar sampul, dan halaman contoh diatur di Marketplace sebelum diajukan ke kurator.</div>
            <p v-if="!publishForm.v.exports?.some((e: any) => e.status === 'berhasil')" class="notice warn">Ekspor versi ini ke .pluto terlebih dahulu.</p>
          </template>
          <label v-else>Harga (Rp, 0 = gratis)<input v-model.number="publishForm.price" type="number" min="0" /></label>
          <label>{{ mkt?.url ? 'Catatan perubahan / pesan untuk Marketplace' : 'Catatan listing' }}<textarea v-model="publishForm.listing_note" rows="3" /></label>
          <label class="inline"><input v-model="publishForm.confirm_rights" type="checkbox" /> Saya menyatakan memiliki hak atau izin untuk mempublikasikan seluruh isi, sumber, dan aset materi ini.</label>
          <div class="row end"><button class="btn" @click="publishForm = null">Batal</button><button class="btn primary" :disabled="!publishForm.confirm_rights || busy === 'pub' || (!!mkt?.url && !mkt.connected)" @click="publish">{{ busy === 'pub' ? 'Mengirim…' : mkt?.url ? 'Kirim ke Marketplace' : 'Ajukan' }}</button>
          </div>
        </div>
      </div>
      <div v-if="mkResult" class="modal" @click.self="mkResult = null">
        <div class="modal-box">
          <h3>Terkirim ke Pluto Marketplace</h3>
          <p>{{ mkResult.message }}</p>
          <ul v-if="mkResult.findings?.length" class="small"><li v-for="(f, i) in mkResult.findings" :key="i">{{ f.level === 'error' ? '⛔' : '⚠️' }} {{ f.message }}</li></ul>
          <div class="row end"><button class="btn" @click="mkResult = null">Tutup</button><a :href="mkResult.url" target="_blank" rel="noopener" class="btn primary">Lengkapi di Marketplace ↗</a></div>
        </div>
      </div>
    </section>

    <!-- Komentar -->
    <section v-if="tab === 'komentar'" class="card">
      <div class="row"><input v-model="newCm" placeholder="Tulis catatan untuk proyek…" /><button class="btn primary" @click="addComment(newCm); newCm = ''">Kirim</button></div>
      <div v-for="c in comments" :key="c.id" class="comment" :class="{ resolved: c.resolved }">
        <div class="row between"><b>{{ c.user }}</b><small class="muted">{{ fmtDate(c.created_at) }}<template v-if="c.page_uid"> · {{ d.pages.find((p: any) => p.uid === c.page_uid)?.title }}</template></small></div>
        <div>{{ c.body }}</div>
      </div>
    </section>

    <!-- Riwayat -->
    <section v-if="tab === 'riwayat'" class="card">
      <table class="tbl"><tr><th>Waktu</th><th>Pengguna</th><th>Tindakan</th><th>Rincian</th></tr>
        <tr v-for="e in audit" :key="e.id"><td class="nowrap">{{ fmtDate(e.at) }}</td><td>{{ e.actor }}</td><td>{{ ACT[e.action] || e.action }}</td><td class="small muted">{{ e.metadata ? Object.entries(e.metadata).filter(([k]) => k !== 'project_id').map(([k, v]) => k + ': ' + v).join(', ') : '' }}</td></tr>
      </table>
    </section>
  </div>
  <div v-else class="loading">Memuat…</div>
</template>
