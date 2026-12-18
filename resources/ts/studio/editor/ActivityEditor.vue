<script setup lang="ts">
import type { Comp } from '@/types';
import AssetField from '../components/AssetField.vue';
import QuestionsEditor from './QuestionsEditor.vue';
import { uid } from '@/renderer/util';

const props = defineProps<{ comp: Comp; projectId: number }>();
const emit = defineEmits(['change']);
const p = props.comp.props;
const ch = () => emit('change');
const COLORS = ['#1769C2', '#14A39A', '#E2A021', '#B3475F', '#6A4FB3'];
</script>

<template>
  <div class="actedit">
    <label>Petunjuk untuk siswa<textarea v-model="p.instruction" rows="2" @input="ch" /></label>
    <label>Petunjuk bantuan (opsional)<input v-model="p.hint" placeholder="Muncul saat tombol Petunjuk disentuh" @input="ch" /></label>

    <!-- Kuis & kolaborasi -->
    <template v-if="p.template === 'quiz' || p.template === 'collab'">
      <label v-if="p.template === 'quiz'" class="inline"><input v-model="p.shuffle" type="checkbox" @change="ch" /> Acak urutan pilihan</label>
      <label v-if="p.template === 'collab'">Nama tim (pisahkan dengan koma)<input :value="(p.teams || []).join(', ')" @input="p.teams = ($event.target as HTMLInputElement).value.split(',').map((s) => s.trim()).filter(Boolean); ch()" /></label>
      <QuestionsEditor :questions="p.questions" @change="ch" />
    </template>

    <!-- Seret-lepas -->
    <template v-else-if="p.template === 'dragdrop'">
      <h5>Kotak target</h5>
      <div v-for="(t, i) in p.targets" :key="t.id" class="row">
        <input v-model="t.label" @input="ch" /><input v-model="t.color" type="color" @input="ch" />
        <button class="link danger" @click="p.targets.splice(i, 1); ch()">✕</button>
      </div>
      <button class="link" @click="p.targets.push({ id: uid('t'), label: 'Kelompok ' + (p.targets.length + 1), color: COLORS[p.targets.length % 5] }); ch()">+ target</button>
      <h5>Objek yang diseret</h5>
      <div v-for="(it, i) in p.items" :key="it.id" class="dd-edit">
        <input v-model="it.label" placeholder="Label" @input="ch" />
        <select v-model="it.target" @change="ch"><option v-for="t in p.targets" :key="t.id" :value="t.id">→ {{ t.label }}</option></select>
        <button class="link danger" @click="p.items.splice(i, 1); ch()">✕</button>
        <AssetField v-model="it.image" kind="image" :project-id="projectId" label="Gambar (opsional)" @update:model-value="ch" />
      </div>
      <button class="link" @click="p.items.push({ id: uid('i'), label: 'Objek ' + (p.items.length + 1), target: p.targets[0]?.id }); ch()">+ objek</button>
    </template>

    <!-- Pasangkan -->
    <template v-else-if="p.template === 'match'">
      <div v-for="(pr, i) in p.pairs" :key="i" class="row">
        <input v-model="pr.left" placeholder="Kiri" @input="ch" /><span>↔</span><input v-model="pr.right" placeholder="Kanan" @input="ch" />
        <button class="link danger" @click="p.pairs.splice(i, 1); ch()">✕</button>
      </div>
      <button class="link" @click="p.pairs.push({ left: '', right: '' }); ch()">+ pasangan</button>
      <label class="inline"><input v-model="p.shuffle" type="checkbox" @change="ch" /> Acak kartu kiri</label>
      <label>Batas waktu (detik, 0 = tanpa batas)<input v-model.number="p.timeLimit" type="number" min="0" @input="ch" /></label>
    </template>

    <!-- Urutkan -->
    <template v-else-if="p.template === 'sequence'">
      <p class="hint">Tulis kartu dalam urutan yang BENAR; siswa melihatnya teracak.</p>
      <div v-for="(_it, i) in p.items" :key="i" class="row">
        <b>{{ Number(i) + 1 }}.</b><input v-model="p.items[i]" @input="ch" />
        <button class="link danger" @click="p.items.splice(i, 1); ch()">✕</button>
      </div>
      <button class="link" @click="p.items.push(''); ch()">+ kartu</button>
    </template>

    <!-- Label gambar -->
    <template v-else-if="p.template === 'label'">
      <AssetField v-model="p.image" kind="image" :project-id="projectId" label="Gambar/peta" @update:model-value="ch" />
      <label>Teks alternatif gambar<input v-model="p.alt" @input="ch" /></label>
      <h5>Titik label (posisi dalam % gambar)</h5>
      <div v-for="(pt, i) in p.points" :key="pt.id" class="row">
        <b>{{ Number(i) + 1 }}</b>
        <input v-model.number="pt.x" type="number" min="0" max="100" title="X %" class="num" @input="ch" />
        <input v-model.number="pt.y" type="number" min="0" max="100" title="Y %" class="num" @input="ch" />
        <input v-model="pt.answer" placeholder="Label benar" @input="ch" />
        <button class="link danger" @click="p.points.splice(i, 1); ch()">✕</button>
      </div>
      <button class="link" @click="p.points.push({ id: uid('p'), x: 50, y: 50, answer: '' }); ch()">+ titik</button>
      <label>Label pengecoh (pisahkan dengan koma)<input :value="(p.distractors || []).join(', ')" @input="p.distractors = ($event.target as HTMLInputElement).value.split(',').map((s) => s.trim()).filter(Boolean); ch()" /></label>
    </template>

    <!-- Pecahan -->
    <template v-else-if="p.template === 'fraction'">
      <label>Bentuk<select v-model="p.mode" @change="ch"><option value="circle">Lingkaran</option><option value="bar">Batang</option></select></label>
      <div class="row">
        <label>Jumlah bagian<input v-model.number="p.parts" type="number" min="1" max="24" @input="ch" /></label>
        <label>Target diwarnai<input v-model.number="p.target" type="number" min="0" :max="p.parts" @input="ch" /></label>
      </div>
      <label>Warna arsiran<input v-model="p.color" type="color" @input="ch" /></label>
      <label class="inline"><input v-model="p.showTarget" type="checkbox" @change="ch" /> Tampilkan target ke siswa</label>
    </template>

    <!-- Simulasi -->
    <template v-else-if="p.template === 'simulation'">
      <h5>Variabel (penggeser)</h5>
      <div v-for="(v, i) in p.variables" :key="i" class="sim-edit">
        <div class="row"><input v-model="v.name" placeholder="nama (mis. p)" class="num" @input="ch" /><input v-model="v.label" placeholder="Label" @input="ch" /><input v-model="v.unit" placeholder="satuan" class="num" @input="ch" /></div>
        <div class="row">
          <label>Min<input v-model.number="v.min" type="number" @input="ch" /></label><label>Maks<input v-model.number="v.max" type="number" @input="ch" /></label>
          <label>Langkah<input v-model.number="v.step" type="number" @input="ch" /></label><label>Awal<input v-model.number="v.value" type="number" @input="ch" /></label>
          <button class="link danger" @click="p.variables.splice(i, 1); ch()">✕</button>
        </div>
      </div>
      <button class="link" @click="p.variables.push({ name: 'x' + p.variables.length, label: 'Variabel', min: 0, max: 10, step: 1, value: 1, unit: '' }); ch()">+ variabel</button>
      <label>Rumus (pakai nama variabel, + − × ÷ ^ dan kurung)<input v-model="p.formula" placeholder="p * l" @input="ch" /></label>
      <div class="row"><label>Label hasil<input v-model="p.outputLabel" @input="ch" /></label><label>Satuan<input v-model="p.outputUnit" class="num" @input="ch" /></label></div>
      <label>Pertanyaan refleksi<textarea v-model="p.reflection" rows="2" @input="ch" /></label>
    </template>

    <h5>Umpan balik</h5>
    <label>Jika benar<input v-model="p.feedbackOk" placeholder="Hebat! Jawabanmu benar semua." @input="ch" /></label>
    <label>Jika belum tepat<input v-model="p.feedbackNo" placeholder="Belum tepat, coba lagi." @input="ch" /></label>
    <label class="inline"><input v-model="p.speakFeedback" type="checkbox" @change="ch" /> Bacakan umpan balik</label>
    <label>Warna latar aktivitas<input v-model="p.bg" type="color" @input="ch" /></label>
  </div>
</template>
