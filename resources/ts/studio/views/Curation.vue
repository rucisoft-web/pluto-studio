<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { get, post } from '@/api';
import { errMsg, toast } from '../ui';
import { fmtDate } from '@/renderer/util';

const list = ref<any[]>([]);
const deciding = ref<any>(null);
const status = ref<'terbit' | 'ditolak'>('terbit');
const note = ref('');
async function load() { try { list.value = (await get('curation')).requests; } catch (e) { toast(errMsg(e), 'err'); } }
onMounted(load);
async function decide() {
  if (status.value === 'ditolak' && !note.value.trim()) return toast('Tuliskan alasan penolakan.', 'err');
  try { await post(`publish-requests/${deciding.value.id}/decide`, { status: status.value, note: note.value || null }); toast('Keputusan kurasi tersimpan.'); deciding.value = null; load(); } catch (e) { toast(errMsg(e), 'err'); }
}
const LABEL: Record<string, string> = { diajukan: 'Diajukan', terbit: 'Terbit', ditolak: 'Ditolak', ditarik: 'Ditarik' };
</script>

<template>
  <div>
    <h1>Kurasi Marketplace</h1>
    <p class="muted">Periksa kualitas, hak cipta, dan kesesuaian kurikulum sebelum Pluto Media terbit di Marketplace.</p>
    <p v-if="!list.length" class="empty">Belum ada pengajuan.</p>
    <div v-for="x in list" :key="x.id" class="list-row">
      <div class="grow">
        <div class="row wrap"><b>{{ x.project?.title }}</b><span class="badge" :class="'pub-' + x.status">{{ LABEL[x.status] || x.status }}</span></div>
        <div class="muted small">{{ x.project?.subject }} · Kelas {{ x.project?.grade }} · {{ x.project?.owner }} · {{ x.project?.school }} · Versi {{ x.version?.label }} · {{ fmtDate(x.created_at) }}</div>
        <div class="small">Harga usulan: {{ x.price ? 'Rp ' + x.price.toLocaleString('id-ID') : 'Gratis' }}</div>
        <div v-if="x.listing_note" class="small quote">“{{ x.listing_note }}”</div>
        <div v-if="x.curator_note" class="small muted">Catatan kurator: {{ x.curator_note }}</div>
      </div>
      <div class="row wrap">
        <router-link v-if="x.version" :to="'/versi/' + x.version.id" class="btn">▶ Pratinjau</router-link>
        <template v-if="x.status === 'diajukan'">
          <button class="btn primary" @click="deciding = x; status = 'terbit'; note = ''">Terbitkan</button>
          <button class="btn danger" @click="deciding = x; status = 'ditolak'; note = ''">Tolak</button>
        </template>
      </div>
    </div>
    <div v-if="deciding" class="modal" @click.self="deciding = null">
      <div class="modal-box">
        <h3>{{ status === 'terbit' ? 'Terbitkan ke Marketplace?' : 'Tolak pengajuan' }}</h3>
        <label class="field"><span>Catatan {{ status === 'ditolak' ? '(wajib)' : '(opsional)' }}</span><textarea v-model="note" rows="4" /></label>
        <div class="row end"><button class="btn" @click="deciding = null">Batal</button><button class="btn" :class="status === 'terbit' ? 'primary' : 'danger'" @click="decide">Simpan</button></div>
      </div>
    </div>
  </div>
</template>
