<script setup lang="ts">
import { st, exportRecovery, removeSyncedSessions, removeMedia, estimateStorage, toast, pendingCount } from './store';
import { fmtSize, fmtDate } from './util';
import { onMounted } from 'vue';
onMounted(estimateStorage);
async function exp() {
  const b = await exportRecovery();
  const a = document.createElement('a');
  a.href = URL.createObjectURL(b);
  a.download = 'pluto-kelas-pemulihan-' + new Date().toISOString().slice(0, 16).replace(/[:T]/g, '') + '.json';
  a.click();
  toast('Berkas pemulihan diunduh. Simpan di flashdisk dan serahkan ke operator bila IFP rusak.');
}
async function clean() { const n = await removeSyncedSessions(30); toast(n + ' sesi tersinkron lama dihapus dari IFP.'); }
async function rm(key: string, title: string) {
  if (!confirm('Hapus ' + title + ' dari IFP? Media dapat diunduh ulang saat online.')) return;
  try { await removeMedia(key); toast('Media dihapus dari IFP.'); } catch (e: any) { toast(e.message, 'err'); }
}
async function persist() { try { const ok = await navigator.storage?.persist?.(); toast(ok ? 'Penyimpanan dipertahankan browser.' : 'Browser menolak; data tetap tersimpan tetapi bisa dihapus saat ruang penuh.', ok ? 'ok' : 'err'); estimateStorage(); } catch { /* */ } }
</script>
<template>
  <div class="k-screen">
    <div class="k-top"><button class="k-btn ghost sm" @click="st.screen = 'home'">← Kembali</button><div class="brand">Penyimpanan &amp; pemulihan</div></div>
    <div class="k-body">
      <div class="k-card">
        <h2>Ruang penyimpanan IFP</h2>
        <template v-if="st.storage && st.storage.quota">
          <div class="k-bar"><div :style="{ width: Math.min(100, (st.storage.usage / st.storage.quota) * 100) + '%' }" /></div>
          <p>{{ fmtSize(st.storage.usage) }} dipakai dari {{ fmtSize(st.storage.quota) }} · {{ st.storage.persisted ? 'penyimpanan dipertahankan' : 'belum dipertahankan' }}</p>
          <button v-if="!st.storage.persisted" class="k-btn sm" @click="persist">Minta penyimpanan permanen</button>
        </template>
        <p v-else class="k-muted">Browser tidak melaporkan kapasitas.</p>
      </div>
      <div class="k-card">
        <h2>Pemulihan data</h2>
        <p class="k-small">Ada <b>{{ pendingCount() }}</b> sesi yang belum tersinkron. Bila IFP akan diganti atau rusak, ekspor berkas pemulihan (JSON, tanpa media) dan serahkan ke operator.</p>
        <div class="k-row"><button class="k-btn" @click="exp">⬇ Ekspor berkas pemulihan</button><button class="k-btn" @click="clean">🧹 Hapus sesi tersinkron &gt; 30 hari</button></div>
        <p class="k-small k-muted">Sesi yang belum tersinkron tidak pernah dihapus otomatis. Anotasi papan tulis lokal dihapus otomatis setelah 30 hari.</p>
      </div>
      <div class="k-card">
        <h2>Pluto Media tersimpan</h2>
        <table class="k-table">
          <tr><th>Media</th><th>Versi</th><th>Ukuran</th><th>Diimpor</th><th></th></tr>
          <tr v-for="m in st.media" :key="m.key"><td><b>{{ m.title }}</b><div class="k-muted k-small">{{ m.subject }} · kelas {{ m.grade }}</div></td><td>{{ m.version }}</td><td>{{ fmtSize(m.size) }}</td><td class="k-small">{{ fmtDate(m.imported_at) }}</td><td><button class="k-btn sm danger" @click="rm(m.key, m.title)">Hapus</button></td></tr>
        </table>
      </div>
      <div class="k-card k-small k-muted">IFP: {{ st.device?.device_name }} · ID {{ st.device?.device_id }} · {{ st.device?.school.name }} · dipasang {{ fmtDate(st.device?.paired_at) }}</div>
    </div>
  </div>
</template>
