<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { get } from '@/api';
import { sp } from '../session';
import { qs, tgl } from '../fmt';

const rows = ref<any[]>([]);
const action = ref('');
async function load() { rows.value = await get('audit' + qs(sp({ action: action.value }))); }
onMounted(load);
const short = (d: any) => (d ? JSON.stringify(d).slice(0, 160) : '');
</script>
<template>
  <div class="page-head"><div><h1>Jejak audit</h1><p>Login, perubahan data, koreksi sesi, unduhan media, ekspor laporan, pemasangan perangkat, dan penyelesaian konflik.</p></div></div>
  <div class="filters"><label>Cari tindakan<input v-model="action" placeholder="mis. koreksi, login, ekspor" @keyup.enter="load" /></label><button class="btn sm primary" @click="load">Cari</button><span class="small muted">300 entri terbaru</span></div>
  <table class="tbl">
    <tr><th>Waktu</th><th>Tindakan</th><th>Oleh</th><th>Objek</th><th>Data</th><th>IP</th></tr>
    <tr v-for="a in rows" :key="a.id"><td class="small nowrap">{{ tgl(a.at, true) }}</td><td><code>{{ a.action }}</code></td><td class="small">{{ a.actor || 'Sistem' }}</td><td class="small mono">{{ a.subject }}</td><td class="small mono" style="max-width: 380px; word-break: break-all">{{ short(a.data) }}</td><td class="small">{{ a.ip }}</td></tr>
  </table>
</template>
