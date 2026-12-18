<script setup lang="ts">
import { onMounted, ref, watch } from 'vue';
import { get, put } from '@/api';
import { errMsg, toast } from '../ui';
import { fmtDate } from '@/renderer/util';

const users = ref<any[]>([]);
const q = ref('');
let t: number | undefined;
async function load() { try { users.value = (await get('admin/users?q=' + encodeURIComponent(q.value))).users; } catch (e) { toast(errMsg(e), 'err'); } }
onMounted(load);
watch(q, () => { clearTimeout(t); t = window.setTimeout(load, 300); });
async function set(u: any, data: any) { try { await put('admin/users/' + u.id, data); toast('Tersimpan.'); } catch (e) { toast(errMsg(e), 'err'); } load(); }
</script>

<template>
  <div>
    <div class="row between wrap"><h1>Pengguna platform</h1><input v-model="q" class="search" placeholder="🔍 Cari nama atau email" /></div>
    <p class="muted">Atur status akun, admin platform, dan kurator Marketplace. Peran di sekolah diatur di menu Sekolah & Guru.</p>
    <table class="tbl">
      <thead><tr><th>Nama</th><th>Email</th><th>Sekolah (peran)</th><th>Admin</th><th>Kurator</th><th>Status</th><th>Terakhir masuk</th></tr></thead>
      <tbody>
        <tr v-for="u in users" :key="u.id" :class="{ dim: u.status !== 'aktif' }">
          <td><b>{{ u.name }}</b></td>
          <td class="small">{{ u.email }}</td>
          <td class="small">{{ u.schools.join(', ') || '-' }}</td>
          <td><input type="checkbox" :checked="u.is_platform_admin" @change="set(u, { is_platform_admin: ($event.target as HTMLInputElement).checked })" /></td>
          <td><input type="checkbox" :checked="u.is_curator" @change="set(u, { is_curator: ($event.target as HTMLInputElement).checked })" /></td>
          <td><select :value="u.status" @change="set(u, { status: ($event.target as HTMLSelectElement).value })"><option value="aktif">Aktif</option><option value="nonaktif">Nonaktif</option></select></td>
          <td class="small muted">{{ u.last_login_at ? fmtDate(u.last_login_at) : '-' }}</td>
        </tr>
      </tbody>
    </table>
  </div>
</template>
