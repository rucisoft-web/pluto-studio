<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { get, post } from '@/api';
import { errMsg, toast } from '../ui';
import { fmtDate } from '@/renderer/util';

const list = ref<any[]>([]);
const loading = ref(true);
const tab = ref<'menunggu' | 'selesai'>('menunggu');
const deciding = ref<any>(null);
const note = ref('');
const status = ref<'disetujui' | 'perlu_revisi'>('disetujui');
const busy = ref(false);
async function load() {
  loading.value = true;
  try { list.value = (await get('reviews')).reviews; } catch (e) { toast(errMsg(e), 'err'); }
  loading.value = false;
}
onMounted(load);
const shown = computed(() => list.value.filter((r) => (tab.value === 'menunggu' ? r.status === 'menunggu' : r.status !== 'menunggu')));
function open(r: any, s: 'disetujui' | 'perlu_revisi') { deciding.value = r; status.value = s; note.value = ''; }
async function decide() {
  if (status.value === 'perlu_revisi' && !note.value.trim()) return toast('Tuliskan catatan perbaikan untuk guru.', 'err');
  busy.value = true;
  try {
    await post(`reviews/${deciding.value.id}/decide`, { status: status.value, note: note.value || null });
    toast(status.value === 'disetujui' ? 'Versi disetujui. Guru dapat mengekspor Pluto Media.' : 'Catatan perbaikan dikirim ke guru.');
    deciding.value = null;
    load();
  } catch (e) { toast(errMsg(e), 'err'); }
  busy.value = false;
}
const LABEL: Record<string, string> = { menunggu: 'Menunggu', disetujui: 'Disetujui', perlu_revisi: 'Perlu revisi' };
</script>

<template>
  <div>
    <h1>Tinjauan materi</h1>
    <p class="muted">Periksa materi rekan guru sebelum diekspor. Buka pratinjau, coba semua aktivitas seperti di IFP, lalu setujui atau beri catatan perbaikan.</p>
    <div class="tabs">
      <button :class="{ on: tab === 'menunggu' }" @click="tab = 'menunggu'">Menunggu ({{ list.filter((r) => r.status === 'menunggu').length }})</button>
      <button :class="{ on: tab === 'selesai' }" @click="tab = 'selesai'">Sudah diputuskan</button>
    </div>
    <p v-if="loading" class="muted">Memuat…</p>
    <p v-else-if="!shown.length" class="empty">{{ tab === 'menunggu' ? 'Tidak ada materi yang menunggu tinjauan. 🎉' : 'Belum ada riwayat tinjauan.' }}</p>
    <div v-for="r in shown" :key="r.id" class="list-row">
      <div class="grow">
        <div class="row wrap"><b>{{ r.project?.title }}</b><span class="badge" :class="'rv-' + r.status">{{ LABEL[r.status] }}</span></div>
        <div class="muted small">{{ r.project?.subject }} · Kelas {{ r.project?.grade }} · {{ r.project?.school }} · Versi {{ r.version?.label }} · diajukan {{ r.requested_by }} {{ fmtDate(r.created_at) }}</div>
        <div v-if="r.note" class="small quote">“{{ r.note }}”</div>
        <div v-if="r.reviewer" class="small muted">Diputuskan oleh {{ r.reviewer }} · {{ fmtDate(r.decided_at) }}</div>
      </div>
      <div class="row wrap">
        <router-link :to="'/versi/' + r.version?.id" class="btn">▶ Pratinjau</router-link>
        <router-link :to="'/proyek/' + r.project?.id" class="btn">Detail</router-link>
        <template v-if="r.status === 'menunggu'">
          <button class="btn primary" @click="open(r, 'disetujui')">✔ Setujui</button>
          <button class="btn warn" @click="open(r, 'perlu_revisi')">✎ Perlu revisi</button>
        </template>
      </div>
    </div>

    <div v-if="deciding" class="modal" @click.self="deciding = null">
      <div class="modal-box">
        <h3>{{ status === 'disetujui' ? 'Setujui versi ini?' : 'Minta perbaikan' }}</h3>
        <p class="muted">{{ deciding.project?.title }} · Versi {{ deciding.version?.label }}</p>
        <label class="field"><span>{{ status === 'disetujui' ? 'Catatan (opsional)' : 'Apa yang perlu diperbaiki? (wajib)' }}</span>
          <textarea v-model="note" rows="5" placeholder="Contoh: Layar 3 teksnya terlalu kecil untuk siswa di baris belakang." />
        </label>
        <div class="row end"><button class="btn" @click="deciding = null">Batal</button><button class="btn" :class="status === 'disetujui' ? 'primary' : 'warn'" :disabled="busy" @click="decide">Kirim keputusan</button></div>
      </div>
    </div>
  </div>
</template>
