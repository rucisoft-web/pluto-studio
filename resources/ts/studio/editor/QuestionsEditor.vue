<script setup lang="ts">
import type { Question } from '@/types';

const props = defineProps<{ questions: Question[] }>();
const emit = defineEmits(['change']);
const ch = () => emit('change');

function add(kind: Question['kind']) {
  props.questions.push(kind === 'pilihan' ? { kind, prompt: '', options: ['', '', ''], answer: 0, explanation: '' } : kind === 'benar_salah' ? { kind, prompt: '', options: ['Benar', 'Salah'], answer: true, explanation: '' } : { kind, prompt: '', options: [], answer: [''], explanation: '' });
  ch();
}
function move(i: number, d: number) { const j = i + d; if (j < 0 || j >= props.questions.length) return; const q = props.questions.splice(i, 1)[0]; props.questions.splice(j, 0, q); ch(); }
const KIND: Record<string, string> = { pilihan: 'Pilihan ganda', benar_salah: 'Benar/Salah', isian: 'Jawaban singkat' };
</script>

<template>
  <div class="qed">
    <div v-for="(q, i) in questions" :key="i" class="qed-item">
      <div class="row between"><b>Soal {{ i + 1 }} · {{ KIND[q.kind] }}</b>
        <span><button class="link" @click="move(i, -1)">▲</button><button class="link" @click="move(i, 1)">▼</button><button class="link danger" @click="questions.splice(i, 1); ch()">Hapus</button></span>
      </div>
      <textarea v-model="q.prompt" rows="2" placeholder="Tulis pertanyaan" @input="ch" />
      <template v-if="q.kind === 'pilihan'">
        <div v-for="(_o, oi) in q.options" :key="oi" class="qed-opt">
          <input type="radio" :checked="q.answer === oi" :name="'ans' + i + '-' + _o" title="Tandai sebagai jawaban benar" @change="q.answer = oi; ch()" />
          <input v-model="q.options[oi]" :placeholder="'Pilihan ' + 'ABCDEFGH'[oi]" @input="ch" />
          <button class="link danger" :disabled="q.options.length <= 2" @click="q.options.splice(oi, 1); if (q.answer >= q.options.length) q.answer = 0; ch()">✕</button>
        </div>
        <button v-if="q.options.length < 6" class="link" @click="q.options.push(''); ch()">+ pilihan</button>
        <div class="hint">Lingkaran yang dipilih = kunci jawaban.</div>
      </template>
      <div v-else-if="q.kind === 'benar_salah'" class="row">
        <label class="inline"><input type="radio" :checked="q.answer === true" @change="q.answer = true; ch()" /> Benar</label>
        <label class="inline"><input type="radio" :checked="q.answer === false" @change="q.answer = false; ch()" /> Salah</label>
      </div>
      <label v-else>Jawaban yang diterima (pisahkan dengan ;)
        <input :value="(Array.isArray(q.answer) ? q.answer : [q.answer]).join('; ')" @input="q.answer = ($event.target as HTMLInputElement).value.split(';').map((s) => s.trim()).filter(Boolean); ch()" />
      </label>
      <textarea v-model="q.explanation" rows="2" placeholder="Pembahasan (ditampilkan setelah menjawab)" @input="ch" />
    </div>
    <div class="row wrap">
      <button class="btn sm" @click="add('pilihan')">+ Pilihan ganda</button>
      <button class="btn sm" @click="add('benar_salah')">+ Benar/Salah</button>
      <button class="btn sm" @click="add('isian')">+ Jawaban singkat</button>
    </div>
  </div>
</template>
