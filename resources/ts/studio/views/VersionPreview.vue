<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import type { PageData } from '@/types';
import { get } from '@/api';
import PlayerShell from '@/renderer/PlayerShell.vue';
import { resolveStudio } from '../assets';
import { errMsg, toast } from '../ui';

const route = useRoute();
const router = useRouter();
const data = ref<{ version: any; snapshot: any } | null>(null);
const touches = ref(false);
onMounted(async () => {
  try { data.value = await get('versions/' + route.params.id); } catch (e) { toast(errMsg(e), 'err'); }
});
function close() {
  const pid = data.value?.snapshot?.project?.id;
  if (pid) router.push('/proyek/' + pid); else router.back();
}
</script>

<template>
  <div class="vpreview">
    <div v-if="!data" class="center-fill muted">Memuat versi…</div>
    <template v-else>
      <div class="vp-bar">
        <button class="btn ghost-light sm" @click="close">← Kembali</button>
        <b>{{ data.snapshot.project.title }}</b>
        <span class="badge">Versi {{ data.version.label }} · terkunci</span>
        <span class="spacer" />
        <label class="inline light"><input v-model="touches" type="checkbox" /> Tampilkan sentuhan</label>
      </div>
      <PlayerShell :title="data.snapshot.project.title" :pages="(data.snapshot.pages as PageData[])" :resolve="resolveStudio" :show-touches="touches" closable @close="close" />
    </template>
  </div>
</template>
