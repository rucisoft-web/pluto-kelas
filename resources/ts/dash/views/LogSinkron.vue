<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { get } from '@/api';
import { sp } from '../session';
import { qs, tgl } from '../fmt';

const rows = ref<any[]>([]);
const open = ref<number | null>(null);
onMounted(async () => { rows.value = await get('sync-batches' + qs(sp())); });
</script>
<template>
  <div class="page-head"><div><h1>Log sinkronisasi</h1><p>Setiap batch dari IFP dicatat dengan kunci idempotensi. Pengiriman ulang batch yang sama tidak membuat data ganda.</p></div></div>
  <table class="tbl">
    <tr><th>Diterima</th><th>Perangkat</th><th>Guru</th><th>Sesi</th><th>Event</th><th>Diterima</th><th>Ditolak</th><th>Konflik</th><th>Selisih jam</th><th></th></tr>
    <template v-for="b in rows" :key="b.id">
      <tr>
        <td class="small nowrap">{{ tgl(b.received_at, true) }}</td><td>{{ b.device }}</td><td class="small">{{ b.user }}</td><td>{{ b.sessions }}</td><td>{{ b.events }}</td>
        <td><span class="pill ok">{{ b.accepted }}</span></td><td><span :class="b.rejected ? 'pill err' : 'pill'">{{ b.rejected }}</span></td><td><span :class="b.conflicts ? 'pill warn' : 'pill'">{{ b.conflicts }}</span></td>
        <td class="small">{{ b.clock_offset ? Math.round(b.clock_offset / 60) + ' mnt' : '–' }}</td>
        <td><button v-if="b.rejected" class="btn xs" @click="open = open === b.id ? null : b.id">Alasan</button></td>
      </tr>
      <tr v-if="open === b.id"><td colspan="10" style="background: #FFF9F5">
        <div class="mono small">Kunci batch {{ b.key }}</div>
        <div v-for="s in b.session_rejections" :key="s.local_session_id" class="notice err small"><b>{{ s.code }}</b> · sesi {{ s.local_session_id.slice(0, 8) }}… · {{ s.reason }}</div>
        <div class="small muted">{{ b.rejections.length }} event ditolak. Data tetap aman di IFP dengan status "Gagal" sampai penyebabnya diperbaiki (mis. penugasan atau hak media), lalu dapat dikirim ulang.</div>
      </td></tr>
    </template>
  </table>
</template>
