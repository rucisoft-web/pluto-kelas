<script setup lang="ts">
import { ref } from 'vue';
import { pair } from './store';
const code = ref('');
const err = ref('');
const busy = ref(false);
async function go() {
  err.value = ''; busy.value = true;
  try { await pair(code.value); } catch (e: any) { err.value = e.message; } finally { busy.value = false; }
}
</script>
<template>
  <div class="k-center">
    <div class="k-panel">
      <div class="k-row"><img src="/pluto-icon.svg" width="56" height="56" alt="" /><div><h1>Pluto Kelas IFP</h1><div class="k-muted">Pasangkan layar interaktif ini dengan sekolah</div></div></div>
      <ol class="k-small k-muted" style="margin: 18px 0; line-height: 1.6">
        <li>Operator membuka dashboard Pluto Kelas › <b>Perangkat IFP</b> › Daftarkan IFP.</li>
        <li>Masukkan kode pemasangan yang muncul (berlaku 2 hari, sekali pakai).</li>
        <li>Setelah terpasang, setiap guru masuk sekali saat online dan membuat PIN lokal.</li>
      </ol>
      <label class="k-field">Kode pemasangan<input v-model="code" class="k-input" style="text-transform: uppercase; letter-spacing: .2em; font-weight: 800; text-align: center" placeholder="ABCD-1234" maxlength="12" @keyup.enter="go" /></label>
      <div v-if="err" class="k-notice err">{{ err }}</div>
      <button class="k-btn primary xl" style="width: 100%" :disabled="busy || code.length < 6" @click="go">{{ busy ? 'Memasangkan…' : 'Pasangkan IFP' }}</button>
      <p class="k-small k-muted">Pemasangan memerlukan internet. Setelah itu IFP dapat dipakai tanpa internet.</p>
    </div>
  </div>
</template>
