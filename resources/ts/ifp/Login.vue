<script setup lang="ts">
import { ref } from 'vue';
import { st, login } from './store';
const email = ref('');
const pass = ref('');
const pin = ref('');
const pin2 = ref('');
const err = ref('');
const busy = ref(false);
async function go() {
  err.value = '';
  if (pin.value !== pin2.value) { err.value = 'Ulangi PIN tidak sama.'; return; }
  busy.value = true;
  try { await login(email.value, pass.value, pin.value); } catch (e: any) { err.value = e.message; } finally { busy.value = false; }
}
</script>
<template>
  <div class="k-center">
    <div class="k-panel">
      <h1>Masuk guru</h1>
      <div class="k-muted k-small">{{ st.device?.device_name }} · {{ st.device?.school.name }}</div>
      <div v-if="!st.online" class="k-notice warn" style="margin-top: 14px">IFP sedang offline. Masuk pertama kali memerlukan internet.</div>
      <label class="k-field" style="margin-top: 16px">Email<input v-model="email" class="k-input" type="email" autocomplete="username" /></label>
      <label class="k-field">Kata sandi<input v-model="pass" class="k-input" type="password" autocomplete="current-password" /></label>
      <div class="k-row" style="align-items: flex-start">
        <label class="k-field" style="flex: 1">PIN lokal (4–8 angka)<input v-model="pin" class="k-input" type="password" inputmode="numeric" maxlength="8" /></label>
        <label class="k-field" style="flex: 1">Ulangi PIN<input v-model="pin2" class="k-input" type="password" inputmode="numeric" maxlength="8" @keyup.enter="go" /></label>
      </div>
      <p class="k-small k-muted">PIN hanya tersimpan (ter-hash) di IFP ini untuk membuka sesi tanpa internet dan mode guru. Izin offline berlaku {{ 14 }} hari sejak masuk.</p>
      <div v-if="err" class="k-notice err">{{ err }}</div>
      <div class="k-row">
        <button v-if="st.teachers.length" class="k-btn" @click="st.screen = 'lock'">Kembali</button>
        <button class="k-btn primary" style="flex: 1" :disabled="busy || !email || !pass || pin.length < 4" @click="go">{{ busy ? 'Memeriksa…' : 'Masuk & unduh data kelas' }}</button>
      </div>
    </div>
  </div>
</template>
