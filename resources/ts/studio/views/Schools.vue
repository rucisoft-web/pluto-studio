<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { get, post, put } from '@/api';
import { session } from '../session';
import { confirmBox, errMsg, toast } from '../ui';

const schools = ref<any[]>([]);
const stats = ref<any>(null);
const edit = ref<any>(null);
const isAdmin = () => !!session.me?.user.is_platform_admin;
async function load() {
  try {
    schools.value = (await get('admin/schools')).schools;
    if (isAdmin()) stats.value = await get('admin/stats');
  } catch (e) { toast(errMsg(e), 'err'); }
}
onMounted(load);
function create() { edit.value = { name: '', npsn: '', jenjang: 'SD', city: '', address: '', status: 'aktif', ai_daily_quota: 200 }; }
async function save() {
  try {
    if (edit.value.id) await put('admin/schools/' + edit.value.id, edit.value); else await post('admin/schools', edit.value);
    toast('Data sekolah tersimpan.'); edit.value = null; load();
  } catch (e) { toast(errMsg(e), 'err'); }
}
async function regen(s: any) {
  if (!(await confirmBox('Ganti kode bergabung?', 'Kode lama tidak bisa dipakai lagi untuk mendaftar.', 'Ganti kode'))) return;
  try { await post(`admin/schools/${s.id}/code`); toast('Kode baru dibuat.'); load(); } catch (e) { toast(errMsg(e), 'err'); }
}
function copy(code: string) { navigator.clipboard?.writeText(code); toast('Kode disalin: ' + code, 'info'); }
const ACT: Record<string, string> = { login: 'Masuk', akses_ditolak: 'Akses ditolak', versi_dikunci: 'Versi dikunci', ekspor_selesai: 'Ekspor selesai' };
</script>

<template>
  <div>
    <div class="row between wrap">
      <h1>Sekolah & Guru</h1>
      <button v-if="isAdmin()" class="btn primary" @click="create">＋ Tambah sekolah</button>
    </div>
    <p class="muted">Setiap sekolah punya kode bergabung. Guru mendaftar di halaman <b>Daftar</b> dengan kode ini, lalu admin sekolah menyetujuinya. Admin sekolah juga bisa menambahkan guru secara langsung.</p>

    <div v-if="stats" class="stat-row">
      <div class="stat"><b>{{ stats.schools }}</b><span>sekolah</span></div>
      <div class="stat"><b>{{ stats.users }}</b><span>pengguna</span></div>
      <div class="stat"><b>{{ stats.projects }}</b><span>proyek materi</span></div>
      <div class="stat"><b>{{ stats.ai_jobs_today }}</b><span>tugas AI hari ini</span></div>
      <div class="stat"><b>${{ stats.ai_cost_month.toFixed(2) }}</b><span>biaya AI bulan ini</span></div>
    </div>

    <div class="cards">
      <div v-for="s in schools" :key="s.id" class="pcard static">
        <div class="row between"><h3>🏫 {{ s.name }}</h3><span class="badge" :class="s.status === 'aktif' ? 'st-disetujui_internal' : 'st-ditolak'">{{ s.status }}</span></div>
        <div class="muted small">{{ s.jenjang }} · NPSN {{ s.npsn || '-' }} · {{ s.city }}</div>
        <div class="row wrap small">
          <span>👩‍🏫 {{ s.teacher_count }} aktif</span>
          <span v-if="s.pending_count" class="pill warn">⏳ {{ s.pending_count }} menunggu</span>
          <span>📚 {{ s.project_count }} materi</span>
        </div>
        <div class="joincode">Kode bergabung: <code>{{ s.join_code }}</code> <button class="btn xs" @click="copy(s.join_code)">Salin</button> <button class="btn xs" @click="regen(s)">Ganti</button></div>
        <div class="row">
          <router-link :to="'/sekolah/' + s.id" class="btn primary sm">Kelola guru</router-link>
          <button class="btn sm" @click="edit = { ...s }">Ubah data</button>
        </div>
      </div>
    </div>

    <section v-if="stats?.audit?.length">
      <h2>Jejak aktivitas terbaru</h2>
      <table class="tbl">
        <thead><tr><th>Waktu</th><th>Pelaku</th><th>Aksi</th><th>Objek</th></tr></thead>
        <tbody><tr v-for="(a, i) in stats.audit" :key="i"><td class="small">{{ new Date(a.at).toLocaleString('id-ID') }}</td><td>{{ a.actor }}</td><td>{{ ACT[a.action] || a.action.replace(/_/g, ' ') }}</td><td class="small muted">{{ a.object }}</td></tr></tbody>
      </table>
    </section>

    <div v-if="edit" class="modal" @click.self="edit = null">
      <div class="modal-box">
        <h3>{{ edit.id ? 'Ubah sekolah' : 'Sekolah baru' }}</h3>
        <label class="field"><span>Nama sekolah</span><input v-model="edit.name" /></label>
        <div class="grid2">
          <label class="field"><span>NPSN</span><input v-model="edit.npsn" /></label>
          <label class="field"><span>Jenjang</span><select v-model="edit.jenjang"><option>SD</option><option>SMP</option><option>SMA</option><option>SMK</option></select></label>
          <label class="field"><span>Kota/Kabupaten</span><input v-model="edit.city" /></label>
          <label v-if="isAdmin()" class="field"><span>Kuota AI harian sekolah</span><input v-model.number="edit.ai_daily_quota" type="number" min="0" /></label>
        </div>
        <label class="field"><span>Alamat</span><input v-model="edit.address" /></label>
        <label v-if="isAdmin()" class="field"><span>Status</span><select v-model="edit.status"><option value="aktif">Aktif</option><option value="nonaktif">Nonaktif</option></select></label>
        <div class="row end"><button class="btn" @click="edit = null">Batal</button><button class="btn primary" @click="save">Simpan</button></div>
      </div>
    </div>
  </div>
</template>
