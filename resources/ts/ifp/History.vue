<script setup lang="ts">
import { computed } from 'vue';
import { st } from './store';
import { fmtDate, fmtTime } from './util';
const mine = computed(() => st.sessions.filter((s) => !st.current || s.teacher_id === st.current.id));
const syncLabel: Record<string, string> = { tersimpan_lokal: 'Tersimpan lokal', mengirim: 'Mengirim', tersinkron: 'Tersinkron', gagal: 'Gagal', konflik: 'Konflik' };
const stLabel: Record<string, string> = { berlangsung: 'Berlangsung', dijeda: 'Dijeda', selesai_lokal: 'Selesai lokal', menunggu_sinkron: 'Menunggu sinkron', tersinkron: 'Tersinkron', dibatalkan: 'Dibatalkan' };
const att = (s: any) => { const v = Object.values(s.attendance) as any[]; return v.length ? v.filter((a) => a.status === 'hadir').length + '/' + v.length + ' hadir' : 'tanpa roster'; };
</script>
<template>
  <div class="k-screen">
    <div class="k-top"><button class="k-btn ghost sm" @click="st.screen = 'home'">← Kembali</button><div class="brand">Riwayat sesi di IFP ini</div></div>
    <div class="k-body">
      <p class="k-muted k-small">Riwayat lengkap, koreksi, dan laporan tersedia di dashboard web setelah sesi tersinkron.</p>
      <table class="k-table">
        <tr><th>Waktu</th><th>Kelas</th><th>Sesi</th><th>Presensi</th><th>Aktivitas</th><th>Status</th><th>Sinkron</th></tr>
        <tr v-for="s in mine" :key="s.id">
          <td>{{ fmtDate(s.started_at) }}<div class="k-muted k-small">{{ fmtTime(s.started_at) }}–{{ fmtTime(s.ended_at) }}</div></td>
          <td>{{ s.classroom_name }}</td><td><b>{{ s.title }}</b><div class="k-muted k-small">{{ s.subject }}</div></td>
          <td class="k-small">{{ att(s) }}</td><td class="k-small">{{ Object.keys(s.results).length }} tercatat</td>
          <td><span class="k-badge" :class="'b-' + s.status">{{ stLabel[s.status] }}</span></td>
          <td><span class="k-badge" :class="'b-' + s.sync_state">{{ syncLabel[s.sync_state] }}</span></td>
        </tr>
      </table>
      <div v-if="!mine.length" class="k-notice">Belum ada sesi.</div>
    </div>
  </div>
</template>
