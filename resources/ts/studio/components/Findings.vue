<script setup lang="ts">
import type { Finding } from '@/types';
defineProps<{ result: { findings: Finding[]; counts: Record<string, number>; can_export: boolean; package_size_estimate: number; page_count: number; asset_count: number } }>();
const emit = defineEmits<{ go: [f: Finding] }>();
const ICON: Record<string, string> = { error: '⛔', peringatan: '⚠️', info: 'ℹ️' };
</script>

<template>
  <div class="findings">
    <div class="find-sum">
      <span class="pill err">⛔ {{ result.counts.error }} error</span>
      <span class="pill warn">⚠️ {{ result.counts.peringatan }} peringatan</span>
      <span class="pill info">ℹ️ {{ result.counts.info }} saran</span>
      <span class="muted">{{ result.page_count }} layar · {{ result.asset_count }} aset · ± {{ (result.package_size_estimate / 1048576).toFixed(1) }} MB</span>
    </div>
    <div v-if="result.can_export && !result.counts.peringatan" class="notice ok">✔ Siap diekspor. Tidak ada masalah yang menahan ekspor.</div>
    <div v-else-if="result.can_export" class="notice warn">Bisa diekspor setelah Anda mengonfirmasi peringatan.</div>
    <div v-else class="notice err">Ekspor ditahan sampai semua error diperbaiki.</div>
    <div v-for="(f, i) in result.findings" :key="i" class="finding" :class="f.level" @click="emit('go', f)">
      <span>{{ ICON[f.level] }}</span>
      <div><div>{{ f.message }}</div><small v-if="f.page_title" class="muted">{{ f.page_title }}</small></div>
    </div>
  </div>
</template>
