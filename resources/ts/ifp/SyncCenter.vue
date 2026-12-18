<script setup lang="ts">
import { computed, ref } from 'vue';
import { st, syncNow, retryRejected, resolveConflict, refreshConflicts, pendingCount, toast, type LocalSession } from './store';
import { fmtDate, since } from './util';

const list = computed(() => st.sessions.filter((s) => s.events.some((e) => !e.ack) || ['gagal', 'konflik', 'mengirim'].includes(s.sync_state)));
const done = computed(() => st.sessions.filter((s) => s.sync_state === 'tersinkron').slice(0, 15));
const syncLabel: Record<string, string> = { tersimpan_lokal: 'Tersimpan lokal', mengirim: 'Mengirim', tersinkron: 'Tersinkron', gagal: 'Gagal', konflik: 'Konflik' };
const sel = ref<{ s: LocalSession; c: any } | null>(null);
const reason = ref('');
async function resolve(choice: string) {
  if (!sel.value) return;
  try {
    const v = choice === 'manual' ? { ...sel.value.c.device_value } : null;
    await resolveConflict(sel.value.s, sel.value.c, choice, v, reason.value || (choice === 'server' ? 'Memakai nilai server' : 'Memakai nilai dari IFP'));
    toast('Konflik diselesaikan.'); sel.value = null; reason.value = '';
  } catch (e: any) { toast(e.message, 'err'); }
}
const fmtV = (v: any) => (v ? Object.entries(v).filter(([k]) => !['base_revision', 'revision', 'by', 'at'].includes(k)).map(([k, x]) => k + ': ' + (x ?? '–')).join(', ') : '–');
</script>
<template>
  <div class="k-screen">
    <div class="k-top"><button class="k-btn ghost sm" @click="st.screen = st.current ? 'home' : 'lock'">← Kembali</button><div class="brand">Pusat sinkronisasi</div><span class="sp" />
      <span class="k-badge" :class="st.online ? 'b-tersinkron' : 'b-tersimpan_lokal'">{{ st.online ? '● Online' : '○ Offline' }}</span></div>
    <div class="k-body">
      <div class="k-card">
        <div class="k-row between">
          <div><b style="font-size: 22px">{{ pendingCount() }} sesi menunggu dikirim</b><div class="k-muted k-small">Sinkron terakhir {{ since(st.lastSyncAt) }}. Data baru dihapus dari antrean setelah server mengonfirmasi (ack) setiap event.</div></div>
          <button class="k-btn primary" :disabled="st.syncing || !st.online" @click="syncNow(true)">{{ st.syncing ? 'Mengirim…' : '🔄 Kirim sekarang' }}</button>
        </div>
        <div v-if="st.syncMsg" class="k-notice" style="margin-top: 12px">{{ st.syncMsg }}</div>
        <div v-if="st.clock?.warning" class="k-notice warn">Jam IFP berbeda {{ Math.round(Math.abs(st.clock.offset) / 60) }} menit dari server. Sesi diberi penanda agar ditinjau.</div>
      </div>
      <div v-for="s in list" :key="s.id" class="k-card">
        <div class="k-row between">
          <div><b>{{ s.classroom_name }} · {{ s.title }}</b><div class="k-muted k-small">{{ fmtDate(s.started_at, true) }} · {{ s.teacher_name }} · {{ s.events.filter((e) => !e.ack).length }} event belum terkirim dari {{ s.events.length }}</div></div>
          <span class="k-badge" :class="'b-' + s.sync_state">{{ syncLabel[s.sync_state] }}</span>
        </div>
        <div v-if="s.last_error" class="k-notice err" style="margin-top: 10px">{{ s.last_error }}<span v-if="s.rejected_code" class="k-small"> ({{ s.rejected_code }})</span></div>
        <div v-if="s.status === 'berlangsung' || s.status === 'dijeda'" class="k-small k-muted">Sesi masih berjalan; dikirim setelah diakhiri.</div>
        <div class="k-row" style="margin-top: 8px">
          <button v-if="s.sync_state === 'gagal' && s.events.some((e) => e.ack === 'ditolak')" class="k-btn sm" @click="retryRejected(s)">Kirim ulang yang ditolak</button>
          <button v-if="s.sync_state === 'konflik'" class="k-btn sm" :disabled="!st.online" @click="refreshConflicts(s)">Muat ulang konflik</button>
        </div>
        <div v-for="c in (s.conflicts || []).filter((x) => x.status === 'terbuka')" :key="c.id" class="k-res" style="margin-top: 8px; border-color: #F5C9A6">
          <b>Konflik: {{ c.label }}</b>
          <div class="k-small">Server: {{ fmtV(c.server_value) }} <span class="k-muted">({{ c.server_source }})</span></div>
          <div class="k-small">IFP: {{ fmtV(c.device_value) }} <span class="k-muted">({{ c.device_source }})</span></div>
          <button class="k-btn sm" style="margin-top: 6px" :disabled="!st.online" @click="sel = { s, c }">Selesaikan…</button>
        </div>
      </div>
      <div v-if="!list.length" class="k-notice ok">Tidak ada data yang menunggu. Semua sesi sudah tersinkron.</div>
      <div v-if="done.length" class="k-card"><h2>Tersinkron terakhir</h2>
        <div v-for="s in done" :key="s.id" class="k-small" style="padding: 4px 0">✓ {{ fmtDate(s.started_at, true) }} · {{ s.classroom_name }} · {{ s.title }} <span class="k-muted">({{ since(s.synced_at) }})</span></div>
      </div>
    </div>
    <div v-if="sel" class="k-modal" @click.self="sel = null">
      <div class="box">
        <h2>{{ sel.c.label }}</h2>
        <p class="k-small"><b>Nilai server:</b> {{ fmtV(sel.c.server_value) }}<br /><span class="k-muted">{{ sel.c.server_source }}</span></p>
        <p class="k-small"><b>Nilai IFP:</b> {{ fmtV(sel.c.device_value) }}<br /><span class="k-muted">{{ sel.c.device_source }}</span></p>
        <label class="k-field">Alasan (opsional)<input v-model="reason" class="k-input" /></label>
        <div class="k-row"><button class="k-btn" @click="resolve('server')">Pakai nilai server</button><button class="k-btn primary" @click="resolve('perangkat')">Pakai nilai IFP</button></div>
        <p class="k-small k-muted">Kedua nilai tetap tersimpan di riwayat server.</p>
      </div>
    </div>
  </div>
</template>
