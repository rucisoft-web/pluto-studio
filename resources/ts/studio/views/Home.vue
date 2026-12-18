<script setup lang="ts">
import { onMounted, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import type { ProjectSummary } from '@/types';
import { get, post } from '@/api';
import { session } from '../session';
import { errMsg, toast } from '../ui';
import { fmtDate } from '@/renderer/util';

const router = useRouter();
const data = ref<any>(null);
const q = ref('');
const arsip = ref(false);
let t: number | undefined;
async function load() {
  try { data.value = await get(`dashboard?q=${encodeURIComponent(q.value)}&arsip=${arsip.value ? 1 : 0}`); } catch (e) { toast(errMsg(e), 'err'); }
}
onMounted(load);
watch(q, () => { clearTimeout(t); t = window.setTimeout(load, 300); });
watch(arsip, load);
async function dup(p: ProjectSummary) { try { const r = await post(`projects/${p.id}/duplicate`); toast('Proyek diduplikasi.'); router.push('/proyek/' + r.project.id); } catch (e) { toast(errMsg(e), 'err'); } }
const SUBJ_ICON: Record<string, string> = { Matematika: '➗', 'Bahasa Indonesia': '📖', IPAS: '🔬', 'Pendidikan Pancasila': '🇮🇩', 'Seni Budaya': '🎨', PJOK: '⚽', 'Bahasa Inggris': '🔤' };
const STEPS = [
  { n: '1. Rencana', d: 'Tujuan & sumber', c: '#0A6CC2' }, { n: '2. Rancang', d: 'Layar & interaksi', c: '#0089C9' },
  { n: '3. Tinjau', d: 'Guru & pratinjau', c: '#FDB913' }, { n: '4. Validasi', d: 'Offline & IFP', c: '#B3475F' }, { n: '5. Ekspor', d: 'Paket .pluto', c: '#445E8C' },
];
</script>

<template>
  <div class="home">
    <section class="hero-card">
      <div>
        <h1>Selamat datang, {{ session.me?.user.name }} 👋</h1>
        <p>Susun bahan ajar interaktif untuk IFP kelas Anda. Materi tersimpan bertahap, bisa diuji, lalu diekspor menjadi Pluto Media yang berjalan tanpa internet.</p>
        <div class="row wrap">
          <router-link v-if="data?.can_create" to="/baru" class="btn primary lg">＋ Buat Materi Baru</router-link>
          <router-link to="/panduan" class="btn lg">📘 Lihat panduan</router-link>
        </div>
        <div v-if="data && !data.can_create" class="notice warn">Akun Anda belum aktif di sekolah mana pun. Minta admin sekolah menyetujui pendaftaran Anda.</div>
      </div>
      <div class="flow">
        <div v-for="s in STEPS" :key="s.n" class="flow-step" :style="{ background: s.c }"><b>{{ s.n }}</b><span>{{ s.d }}</span></div>
      </div>
    </section>

    <div v-if="data?.review_queue || data?.curation_queue" class="row wrap">
      <router-link v-if="data.review_queue" to="/tinjauan" class="notice warn link-card">📝 {{ data.review_queue }} materi menunggu tinjauan Anda →</router-link>
      <router-link v-if="data.curation_queue" to="/kurasi" class="notice link-card">🛒 {{ data.curation_queue }} pengajuan Marketplace menunggu kurasi →</router-link>
    </div>

    <section>
      <div class="row between wrap">
        <h2>{{ arsip ? 'Arsip materi' : 'Materi saya' }}</h2>
        <div class="row">
          <input v-model="q" class="search" placeholder="🔍 Cari judul, topik, mapel…" />
          <label class="inline"><input v-model="arsip" type="checkbox" /> Arsip</label>
        </div>
      </div>
      <div class="cards">
        <div v-for="p in data?.projects || []" :key="p.id" class="pcard" @click="router.push('/proyek/' + p.id)">
          <div class="pcard-top" :data-subject="p.subject"><span class="subj">{{ SUBJ_ICON[p.subject] || '📚' }}</span><span class="badge" :class="'st-' + p.status">{{ p.status_label }}</span></div>
          <h3>{{ p.title }}</h3>
          <div class="muted">{{ p.subject }} · Kelas {{ p.grade }} · {{ p.page_count }} layar</div>
          <div class="muted small">{{ p.topic }}</div>
          <div class="pcard-foot">
            <span class="small muted">{{ p.owner }} · {{ fmtDate(p.updated_at) }}</span>
            <span class="row" @click.stop>
              <router-link :to="'/proyek/' + p.id + '/editor'" class="btn sm primary">Buka editor</router-link>
              <button class="btn sm" title="Duplikat" @click="dup(p)">⧉</button>
            </span>
          </div>
        </div>
        <router-link v-if="data?.can_create && !arsip" to="/baru" class="pcard new">＋<span>Buat materi baru</span></router-link>
      </div>
      <p v-if="data && !data.projects.length && (q || arsip)" class="muted">Tidak ada materi yang cocok.</p>
    </section>

    <section v-if="data?.school_projects?.length">
      <h2>Materi rekan di sekolah</h2>
      <div class="cards">
        <div v-for="p in data.school_projects" :key="p.id" class="pcard" @click="router.push('/proyek/' + p.id)">
          <div class="pcard-top"><span class="subj">{{ SUBJ_ICON[p.subject] || '📚' }}</span><span class="badge" :class="'st-' + p.status">{{ p.status_label }}</span></div>
          <h3>{{ p.title }}</h3>
          <div class="muted">{{ p.subject }} · Kelas {{ p.grade }} · {{ p.owner }}</div>
        </div>
      </div>
    </section>
  </div>
</template>
