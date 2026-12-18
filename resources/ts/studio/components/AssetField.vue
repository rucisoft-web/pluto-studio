<script setup lang="ts">
import { computed, ref } from 'vue';
import type { Asset } from '@/types';
import AssetLibrary from './AssetLibrary.vue';
import { assetById } from '../assets';

const props = defineProps<{ modelValue: string | null | undefined; kind: 'image' | 'audio' | 'video'; projectId: number; label?: string }>();
const emit = defineEmits<{ 'update:modelValue': [v: string | null] }>();
const open = ref(false);
const a = computed(() => assetById(props.modelValue));
function pick(x: Asset) { emit('update:modelValue', 'asset:' + x.id); open.value = false; }
</script>

<template>
  <div class="assetfield">
    <span class="lbl">{{ label || 'Berkas' }}</span>
    <div class="assetfield-row">
      <img v-if="a && a.kind === 'image'" :src="a.thumb_url || a.url" alt="" />
      <span class="nm">{{ a ? a.name : (modelValue ? 'Aset tidak ditemukan' : 'Belum dipilih') }}</span>
      <button class="btn sm" @click="open = true">Pilih…</button>
      <button v-if="modelValue" class="btn sm ghost" title="Kosongkan" @click="emit('update:modelValue', null)">✕</button>
    </div>
    <div v-if="open" class="modal" @click.self="open = false">
      <div class="modal-box wide">
        <div class="row between"><h3>Pilih {{ kind === 'image' ? 'gambar' : kind }}</h3><button class="btn ghost" @click="open = false">✕</button></div>
        <AssetLibrary :project-id="projectId" :kind="kind" pick-mode @pick="pick" />
      </div>
    </div>
  </div>
</template>
