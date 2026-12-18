<script setup lang="ts">
import { reactive, ref, computed } from 'vue';
import { post } from '@/api';
import { toast, errMsg, promptBox } from '../ui';
import { tgl } from '../fmt';

const p = defineProps<{ c: any; sessionId: string; canEdit: boolean }>();
const emit = defineEmits<{ done: [any] }>();
const manual = ref(false);
const busy = ref(false);
const skip = ['base_revision', 'revision', 'by', 'at'];
const fields = computed(() => Object.keys({ ...(p.c.server_value || {}), ...(p.c.device_value || {}) }).filter((k) => !skip.includes(k)));
const val = reactive<Record<string, any>>(Object.fromEntries(fields.value.map((k) => [k, p.c.device_value?.[k] ?? p.c.server_value?.[k] ?? ''])));
const names: Record<string, string> = { status: 'Status', note: 'Catatan', correct: 'Benar', total: 'Jumlah', body: 'Isi', rubric_level_id: 'Level rubrik', level: 'Level', needs_repeat: 'Perlu diulang', kind: 'Jenis', description: 'Uraian' };
const fmt = (v: any) => (v === null || v === undefined || v === '' ? '–' : typeof v === 'boolean' ? (v ? 'Ya' : 'Tidak') : String(v));
async function choose(choice: string) {
  let reason: string | null = '';
  if (choice === 'manual') {
    reason = await promptBox('Alasan nilai manual', 'Jelaskan mengapa Anda menetapkan nilai gabungan ini.');
    if (!reason) return;
  }
  busy.value = true;
  try {
    const r = await post('sessions/' + p.sessionId + '/resolve-conflict', { conflict_id: p.c.id, choice, value: choice === 'manual' ? { ...val } : null, reason });
    toast('Konflik diselesaikan.');
    emit('done', r);
  } catch (e) { toast(errMsg(e), 'err'); } finally { busy.value = false; }
}
</script>
<template>
  <div class="card" style="border-color: #F5C9A6">
    <div class="row between wrap">
      <b>{{ c.label }}</b>
      <span class="badge" :class="'s-' + c.status">{{ c.status === 'terbuka' ? 'Perlu keputusan' : 'Selesai: ' + c.resolution }}</span>
    </div>
    <div v-if="c.session" class="small muted">Sesi {{ tgl(c.session.started_at, true) }} · {{ c.session.classroom }}</div>
    <div class="diff gap-top">
      <div>
        <h5>Nilai di server (sudah diubah)</h5>
        <div v-for="k in fields" :key="k" class="small"><span class="muted">{{ names[k] || k }}:</span> <b>{{ fmt(c.server_value?.[k]) }}</b></div>
        <div class="hint">{{ c.server_source }}</div>
      </div>
      <div>
        <h5>Nilai dari IFP (dikirim belakangan)</h5>
        <div v-for="k in fields" :key="k" class="small"><span class="muted">{{ names[k] || k }}:</span> <b>{{ fmt(c.device_value?.[k]) }}</b></div>
        <div class="hint">{{ c.device_source }}</div>
      </div>
    </div>
    <template v-if="c.status === 'terbuka' && canEdit">
      <div v-if="manual" class="form sub">
        <div class="grid2">
          <label v-for="k in fields" :key="k" class="field"><span>{{ names[k] || k }}</span>
            <select v-if="k === 'status'" v-model="val[k]"><option value="hadir">Hadir</option><option value="izin">Izin</option><option value="sakit">Sakit</option><option value="alpa">Alpa</option></select>
            <input v-else v-model="val[k]" />
          </label>
        </div>
      </div>
      <div class="row wrap gap-top">
        <button class="btn sm" :disabled="busy" @click="choose('server')">Pakai nilai server</button>
        <button class="btn sm" :disabled="busy" @click="choose('perangkat')">Pakai nilai IFP</button>
        <button v-if="!manual" class="btn sm ghost" @click="manual = true">Tetapkan manual…</button>
        <button v-else class="btn sm primary" :disabled="busy" @click="choose('manual')">Simpan nilai manual</button>
      </div>
      <p class="hint">Kedua nilai tetap tersimpan di riwayat. Tidak ada data yang dihapus diam-diam.</p>
    </template>
    <div v-else-if="c.status !== 'terbuka'" class="small gap-top">Diselesaikan oleh {{ c.resolved_by }} pada {{ tgl(c.resolved_at, true) }}<span v-if="c.reason"> · alasan: {{ c.reason }}</span></div>
    <div v-else class="hint gap-top">Hanya guru pemilik sesi atau guru yang berwenang yang dapat menyelesaikan konflik ini.</div>
  </div>
</template>
