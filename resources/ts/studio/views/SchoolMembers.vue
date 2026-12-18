<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import { get, post, put } from '@/api';
import { ROLE, session } from '../session';
import { confirmBox, errMsg, toast } from '../ui';
import { fmtDate } from '@/renderer/util';

const route = useRoute();
const school = ref<any>(null);
const members = ref<any[]>([]);
const adding = ref<any>(null);
const secret = ref<{ name: string; pw: string } | null>(null);
async function load() {
  try { const r = await get(`admin/schools/${route.params.id}/members`); school.value = r.school; members.value = r.members; } catch (e) { toast(errMsg(e), 'err'); }
}
onMounted(load);
async function add() {
  try {
    const r = await post(`admin/schools/${route.params.id}/members`, adding.value);
    if (r.temporary_password) secret.value = { name: adding.value.name, pw: r.temporary_password };
    toast('Guru ditambahkan.'); adding.value = null; load();
  } catch (e) { toast(errMsg(e), 'err'); }
}
async function update(m: any, data: any) {
  try { await put(`admin/schools/${route.params.id}/members/${m.id}`, data); toast('Tersimpan.'); load(); } catch (e) { toast(errMsg(e), 'err'); load(); }
}
async function reset(m: any) {
  if (!(await confirmBox('Atur ulang kata sandi?', `Kata sandi baru sementara akan dibuat untuk ${m.name}.`, 'Atur ulang'))) return;
  try { const r = await post(`admin/schools/${route.params.id}/members/${m.id}/reset`); secret.value = { name: m.name, pw: r.temporary_password }; } catch (e) { toast(errMsg(e), 'err'); }
}
const STATUS: Record<string, string> = { aktif: 'Aktif', menunggu: 'Menunggu persetujuan', nonaktif: 'Nonaktif' };
</script>

<template>
  <div v-if="school">
    <router-link to="/sekolah" class="back">← Semua sekolah</router-link>
    <div class="row between wrap">
      <h1>🏫 {{ school.name }}</h1>
      <button class="btn primary" @click="adding = { name: '', email: '', role: 'guru', password: '' }">＋ Tambah guru</button>
    </div>
    <p class="muted">Kode bergabung sekolah: <code>{{ school.join_code }}</code>. Bagikan kode ini kepada guru agar mereka dapat mendaftar sendiri.</p>
    <div class="notice">
      <b>Peran:</b> <i>Guru</i> menyusun materi. <i>Penelaah</i> meninjau dan menyetujui materi rekan. <i>Admin sekolah</i> mengelola guru dan juga dapat meninjau.
    </div>
    <table class="tbl">
      <thead><tr><th>Nama</th><th>Email</th><th>Peran</th><th>Status</th><th>Materi</th><th>Terakhir masuk</th><th /></tr></thead>
      <tbody>
        <tr v-for="m in members" :key="m.id" :class="{ dim: m.status === 'nonaktif' }">
          <td><b>{{ m.name }}</b><span v-if="m.user_id === session.me?.user.id" class="pill info">Anda</span></td>
          <td class="small">{{ m.email }}</td>
          <td><select :value="m.role" @change="update(m, { role: ($event.target as HTMLSelectElement).value })"><option v-for="(l, k) in ROLE" :key="k" :value="k">{{ l }}</option></select></td>
          <td>
            <span class="badge" :class="'ms-' + m.status">{{ STATUS[m.status] }}</span>
            <button v-if="m.status === 'menunggu'" class="btn xs primary" @click="update(m, { status: 'aktif' })">Setujui</button>
          </td>
          <td>{{ m.projects }}</td>
          <td class="small muted">{{ m.last_login_at ? fmtDate(m.last_login_at) : 'belum pernah' }}</td>
          <td class="row">
            <button v-if="m.status === 'aktif'" class="btn xs" @click="update(m, { status: 'nonaktif' })">Nonaktifkan</button>
            <button v-else-if="m.status === 'nonaktif'" class="btn xs" @click="update(m, { status: 'aktif' })">Aktifkan</button>
            <button class="btn xs" @click="reset(m)">Reset sandi</button>
          </td>
        </tr>
      </tbody>
    </table>

    <div v-if="adding" class="modal" @click.self="adding = null">
      <div class="modal-box">
        <h3>Tambah guru</h3>
        <label class="field"><span>Nama lengkap</span><input v-model="adding.name" /></label>
        <label class="field"><span>Email</span><input v-model="adding.email" type="email" /></label>
        <label class="field"><span>Peran</span><select v-model="adding.role"><option v-for="(l, k) in ROLE" :key="k" :value="k">{{ l }}</option></select></label>
        <label class="field"><span>Kata sandi awal (kosongkan agar dibuat otomatis)</span><input v-model="adding.password" type="text" /></label>
        <p class="small muted">Jika email sudah terdaftar, guru tersebut langsung ditambahkan ke sekolah ini tanpa mengubah kata sandinya.</p>
        <div class="row end"><button class="btn" @click="adding = null">Batal</button><button class="btn primary" @click="add">Tambah</button></div>
      </div>
    </div>
    <div v-if="secret" class="modal">
      <div class="modal-box">
        <h3>Kata sandi sementara</h3>
        <p>Berikan kata sandi ini kepada <b>{{ secret.name }}</b>. Kata sandi hanya ditampilkan sekali. Minta guru menggantinya di menu Profil.</p>
        <div class="secret">{{ secret.pw }}</div>
        <div class="row end"><button class="btn primary" @click="secret = null">Sudah dicatat</button></div>
      </div>
    </div>
  </div>
</template>
