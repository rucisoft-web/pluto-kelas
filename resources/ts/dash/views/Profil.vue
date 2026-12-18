<script setup lang="ts">
import { reactive } from 'vue';
import { put } from '@/api';
import { me } from '../session';
import { toast, errMsg } from '../ui';

const u = me();
const f = reactive({ current: '', password: '', password_confirmation: '' });
async function save() {
  try { await put('me/password', f); toast('Kata sandi diganti.'); f.current = f.password = f.password_confirmation = ''; } catch (e) { toast(errMsg(e), 'err'); }
}
</script>
<template>
  <h1>Profil</h1>
  <div class="grid2">
    <div class="card">
      <dl class="kv"><dt>Nama</dt><dd>{{ u.name }}</dd><dt>Email</dt><dd>{{ u.email }}</dd><dt>Peran</dt><dd>{{ u.role_label }}</dd><dt>NIP</dt><dd>{{ u.nip || '–' }}</dd><dt>Sekolah</dt><dd>{{ u.school?.name || 'Platform' }}</dd></dl>
      <p class="hint">Di IFP, Anda masuk dengan email dan kata sandi ini saat online, lalu membuat PIN lokal untuk membuka sesi tanpa internet.</p>
    </div>
    <div class="card form">
      <h3 style="margin-top: 0">Ganti kata sandi</h3>
      <label class="field"><span>Kata sandi lama</span><input v-model="f.current" type="password" autocomplete="current-password" /></label>
      <label class="field"><span>Kata sandi baru (min. 8 karakter)</span><input v-model="f.password" type="password" autocomplete="new-password" /></label>
      <label class="field"><span>Ulangi kata sandi baru</span><input v-model="f.password_confirmation" type="password" autocomplete="new-password" /></label>
      <button class="btn primary" @click="save">Simpan</button>
    </div>
  </div>
</template>
