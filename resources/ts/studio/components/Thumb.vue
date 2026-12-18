<script setup lang="ts">
import { reactive } from 'vue';
import type { PageData } from '@/types';
import Stage from '@/renderer/Stage.vue';
import PageView from '@/renderer/PageView.vue';
import { provideRender } from '@/renderer/context';
import { resolveStudio } from '../assets';

const props = withDefaults(defineProps<{ page: PageData; resolve?: (r: string | null | undefined) => string | null }>(), { resolve: undefined });
provideRender({ mode: 'thumb', resolve: props.resolve || resolveStudio, state: reactive({ teacher: false, toggled: {}, revealAll: 0, resetAll: 0 }), nav: () => {}, notify: () => {}, record: () => {} });
</script>

<template>
  <div class="thumb"><Stage><PageView :page="page" /></Stage></div>
</template>
