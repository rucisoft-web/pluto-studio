<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import type { Asset } from '@/types';
import { RIGHTS } from '@/types';
import { del, put } from '@/api';
import { assetStore, loadAssets, uploadAsset } from '../assets';
import { confirmBox, errMsg, toast } from '../ui';
import { fmtDur, fmtSize } from '@/renderer/util';

const props = withDefaults(defineProps<{ projectId: number; kind?: string | null; pickMode?: boolean; readonly?: boolean }>(), { kind: null, pickMode: false, readonly: false });
const emit = defineEmits<{ pick: [a: Asset] }>();
const filter = ref<string>(props.kind || '');
const q = ref('');
const busy = ref(0);
const editing = ref<Asset | null>(null);
const fileInput = ref<HTMLInputElement | null>(null);

onMounted(() => loadAssets(props.projectId).catch((e) => toast(errMsg(e), 'err')));
const list = computed(() => assetStore.list.filter((a) => (!filter.value || a.kind === filter.value) && (!q.value || (a.name + ' ' + (a.alt_text || '')).toLowerCase().includes(q.value.toLowerCase()))));
const accept = computed(() => ({ image: 'image/png,image/jpeg,image/webp,image/gif', audio: 'audio/*', video: 'video/mp4,video/webm', document: '.pdf,.docx,.txt' } as Record<string, string>)[filter.value] || 'image/*,audio/*,video/mp4,video/webm,.pdf,.docx,.txt');

async function onFiles(files: FileList | null) {
  if (!files) return;
  for (const f of Array.from(files)) {
    busy.value = 1;
    try {
      const r = await uploadAsset(props.projectId, f, {}, (p) => (busy.value = Math.max(1, p)));
      toast('Berhasil mengunggah ' + f.name);
      if (r.warning) toast(r.warning, 'info');
      if (r.asset.rights === 'belum_jelas') editing.value = r.asset;
    } catch (e) { toast(errMsg(e), 'err'); }
  }
  busy.value = 0;
  if (fileInput.value) fileInput.value.value = '';
}
async function saveMeta() {
  const a = editing.value; if (!a) return;
  try {
    const r = await put<{ asset: Asset }>(`assets/${a.id}`, { alt_text: a.alt_text, rights: a.rights, attribution: a.attribution, original_name: a.name });
    Object.assign(assetStore.list.find((x) => x.id === a.id)!, r.asset);
    editing.value = null;
    toast('Keterangan aset disimpan.');
  } catch (e) { toast(errMsg(e), 'err'); }
}
async function remove(a: Asset) {
  if (!(await confirmBox('Hapus aset?', `"${a.name}" akan dihapus dari pustaka.`, 'Hapus', true))) return;
  try { await del(`assets/${a.id}`); assetStore.list = assetStore.list.filter((x) => x.id !== a.id); toast('Aset dihapus.'); } catch (e) { toast(errMsg(e), 'err'); }
}
const ICON: Record<string, string> = { image: '🖼️', audio: '🎵', video: '🎬', document: '📄' };
</script>

<template>
  <div class="assetlib">
    <div class="assetlib-bar">
      <select v-if="!kind" v-model="filter" aria-label="Jenis">
        <option value="">Semua</option><option value="image">Gambar</option><option value="audio">Audio</option><option value="video">Video</option><option value="document">Dokumen</option>
      </select>
      <input v-model="q" placeholder="Cari aset…" />
      <button v-if="!readonly" class="btn primary sm" :disabled="busy > 0" @click="fileInput?.click()">{{ busy ? 'Mengunggah ' + busy + '%' : '⬆ Unggah' }}</button>
      <input ref="fileInput" type="file" multiple hidden :accept="accept" @change="onFiles(($event.target as HTMLInputElement).files)" />
    </div>
    <div class="assetlib-grid">
      <div v-for="a in list" :key="a.id" class="asset-card" :class="{ pick: pickMode }" @click="pickMode && a.kind !== 'document' && emit('pick', a)">
        <div class="asset-thumb">
          <img v-if="a.kind === 'image'" :src="a.thumb_url || a.url" :alt="a.alt_text || ''" loading="lazy" />
          <span v-else>{{ ICON[a.kind] }}</span>
          <span v-if="a.rights === 'belum_jelas'" class="asset-warn" title="Hak penggunaan belum jelas">⚠</span>
        </div>
        <div class="asset-name" :title="a.name">{{ a.name }}</div>
        <div class="asset-meta">{{ fmtSize(a.size) }}<template v-if="a.duration_seconds"> · {{ fmtDur(a.duration_seconds) }}</template><template v-if="a.used"> · dipakai {{ a.used }}×</template></div>
        <div v-if="!readonly" class="asset-act" @click.stop>
          <button class="link" @click="editing = { ...a }">Keterangan</button>
          <button v-if="!a.used" class="link danger" @click="remove(a)">Hapus</button>
        </div>
      </div>
      <div v-if="!list.length" class="muted pad">Belum ada aset. Unggah gambar, audio, video, atau dokumen sumber (PDF/DOCX) di sini.</div>
    </div>

    <div v-if="editing" class="modal" @click.self="editing = null">
      <div class="modal-box">
        <h3>Keterangan aset</h3>
        <label>Nama<input v-model="editing.name" /></label>
        <label v-if="editing.kind === 'image'">Teks alternatif (deskripsi gambar untuk aksesibilitas)<input v-model="editing.alt_text" placeholder="mis. Pizza dipotong menjadi 4 bagian sama besar" /></label>
        <label>Hak penggunaan
          <select v-model="editing.rights"><option v-for="(v, k) in RIGHTS" :key="k" :value="k">{{ v }}</option></select>
        </label>
        <label>Atribusi / sumber<textarea v-model="editing.attribution" rows="2" placeholder="mis. Foto oleh …, lisensi CC BY 4.0" /></label>
        <p class="hint">Aset dengan hak "Belum jelas" akan menahan ekspor Pluto Media.</p>
        <div class="row end"><button class="btn" @click="editing = null">Batal</button><button class="btn primary" @click="saveMeta">Simpan</button></div>
      </div>
    </div>
  </div>
</template>
