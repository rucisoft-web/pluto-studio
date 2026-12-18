<script setup lang="ts">
import { ref } from 'vue';
import { post, put } from '@/api';
import { ROLE, session, loadMe } from '../session';
import { errMsg, toast } from '../ui';

const f = ref({ name: session.me?.user.name || '', current_password: '', password: '', password_confirmation: '' });
async function save() {
  try {
    await put('me', f.value);
    await loadMe();
    f.value.current_password = f.value.password = f.value.password_confirmation = '';
    toast('Profil tersimpan.');
  } catch (e) { toast(errMsg(e), 'err'); }
}
const mkToken = ref('');
const mk = () => session.me?.user.marketplace;
async function connect(disconnect = false) {
  try {
    const r = await post('me/marketplace', disconnect ? { disconnect: true } : { token: mkToken.value });
    session.me!.user = r.user; mkToken.value = '';
    toast(disconnect ? 'Akun Marketplace diputus.' : 'Terhubung ke Pluto Marketplace sebagai ' + r.user.marketplace?.creator + '.');
  } catch (e) { toast(errMsg(e), 'err'); }
}
</script>

<template>
  <div class="narrow">
    <h1>Profil saya</h1>
    <div class="panel">
      <label class="field"><span>Nama</span><input v-model="f.name" /></label>
      <label class="field"><span>Email</span><input :value="session.me?.user.email" disabled /></label>
      <h3>Sekolah</h3>
      <ul class="plain">
        <li v-for="m in session.me?.user.memberships" :key="m.school_id">🏫 {{ m.school }} · {{ ROLE[m.role] || m.role }} <span v-if="m.status !== 'aktif'" class="pill warn">{{ m.status }}</span></li>
        <li v-if="!session.me?.user.memberships.length" class="muted">Belum terdaftar di sekolah mana pun.</li>
      </ul>
      <h3>Ganti kata sandi</h3>
      <label class="field"><span>Kata sandi lama</span><input v-model="f.current_password" type="password" autocomplete="current-password" /></label>
      <div class="grid2">
        <label class="field"><span>Kata sandi baru (min. 8 karakter)</span><input v-model="f.password" type="password" autocomplete="new-password" /></label>
        <label class="field"><span>Ulangi kata sandi baru</span><input v-model="f.password_confirmation" type="password" autocomplete="new-password" /></label>
      </div>
      <div class="row end"><button class="btn primary" @click="save">Simpan</button></div>
    </div>
    <div class="panel gap-top" id="marketplace">
      <h3 style="margin-top:0">🛒 Pluto Marketplace</h3>
      <template v-if="mk()?.url">
        <p class="small">Hubungkan Studio dengan akun guru kreator Anda di <a :href="mk()!.url!" target="_blank" rel="noopener">{{ mk()!.url }}</a> agar tombol <b>Kirim ke Marketplace</b> dapat mengirim berkas .pluto langsung ke <b>Karya saya</b> di Marketplace.</p>
        <div v-if="mk()?.connected" class="notice ok">✅ Terhubung sebagai <b>{{ mk()!.creator }}</b></div>
        <ol class="small"><li>Buka Marketplace › Akun › <b>Profil kreator &amp; Studio</b>, tekan <b>Buat token</b>, salin token.</li><li>Tempel token di bawah, lalu tekan <b>Hubungkan</b>. Studio menguji token ke Marketplace sebelum menyimpannya (terenkripsi).</li></ol>
        <label class="field"><span>Token Studio (diawali plmk_)</span><input v-model="mkToken" placeholder="plmk_…" autocomplete="off" /></label>
        <div class="row end"><button v-if="mk()?.connected" class="btn danger" @click="connect(true)">Putuskan</button><button class="btn primary" :disabled="!mkToken" @click="connect()">{{ mk()?.connected ? 'Ganti token' : 'Hubungkan' }}</button></div>
      </template>
      <p v-else class="muted small">Alamat Pluto Marketplace belum diatur di server (PLUTO_MARKETPLACE_URL). Pengajuan memakai alur kurasi internal Studio.</p>
    </div>
  </div>
</template>
