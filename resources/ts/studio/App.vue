<script setup lang="ts">
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import { session, isReviewer, isSchoolAdmin } from './session';
import { ui } from './ui';
import { PLUTO_EDUKASI_URL } from '@/pluto-edukasi';

const route = useRoute();
const full = computed(() => !!route.meta.full);
const me = computed(() => session.me?.user);
function csrf() { const m = document.querySelector('meta[name=csrf-token]') as HTMLMetaElement | null; return m?.content || ''; }
function answer(v: boolean) { ui.confirm?.resolve(v); ui.confirm = null; }
</script>

<template>
  <div class="app" :class="{ full }">
    <header v-if="!full" class="topnav">
      <router-link to="/" class="brand"><img src="/pluto-icon.svg" alt="" width="28" height="28" /> PLUTO STUDIO</router-link>
      <nav>
        <router-link to="/" exact-active-class="on">Beranda</router-link>
        <router-link v-if="isReviewer()" to="/tinjauan" active-class="on">Tinjauan</router-link>
        <router-link v-if="me?.is_curator || me?.is_platform_admin" to="/kurasi" active-class="on">Kurasi</router-link>
        <router-link v-if="isSchoolAdmin()" to="/sekolah" active-class="on">Sekolah & Guru</router-link>
        <router-link v-if="me?.is_platform_admin" to="/pengguna" active-class="on">Pengguna</router-link>
        <router-link to="/panduan" active-class="on">📘 Panduan</router-link>
      </nav>
      <div class="spacer" />
      <a href="/player" target="_blank" class="navlink">Pluto Player ↗</a>
      <router-link to="/profil" class="who">👤 {{ me?.name }}</router-link>
      <form method="post" action="/keluar"><input type="hidden" name="_token" :value="csrf()" /><button class="btn ghost-light sm">Keluar</button></form>
    </header>
    <main :class="{ page: !full }"><router-view /></main>
    <footer v-if="!full" class="foot">Pluto Studio · Ekosistem <a :href="PLUTO_EDUKASI_URL" target="_blank" rel="noopener">Pluto Edukasi</a> (Perangkat LUnak Tutorial Online) · <a href="/">Tentang</a> · powered by rucisoft.id</footer>

    <div class="toasts">
      <div v-for="t in ui.toasts" :key="t.id" class="toast" :class="t.kind" role="status">{{ t.text }}</div>
    </div>
    <div v-if="ui.confirm" class="modal">
      <div class="modal-box">
        <h3>{{ ui.confirm.title }}</h3>
        <p>{{ ui.confirm.text }}</p>
        <div class="row end"><button class="btn" @click="answer(false)">Batal</button><button class="btn" :class="ui.confirm.danger ? 'danger' : 'primary'" @click="answer(true)">{{ ui.confirm.ok }}</button></div>
      </div>
    </div>
  </div>
</template>
