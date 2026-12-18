<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { get, post } from '@/api';
import { me, sp } from '../session';
import { hari, jam, size, localInput, qs } from '../fmt';
import { toast, errMsg, promptBox } from '../ui';
import St from '../components/St.vue';
import SessRow from '../components/SessRow.vue';
import Modal from '../components/Modal.vue';

const route = useRoute();
const router = useRouter();
const u = me();
const p = ref<any>(null);
const err = ref('');
const dup = ref<any>(null);
const classes = ref<any[]>([]);
async function load() { try { p.value = await get('plans/' + route.params.id); } catch (e: any) { err.value = e.message; } }
onMounted(load);
const stText: Record<string, string> = { draf: 'Draf', siap: 'Siap', dipakai: 'Sudah dipakai', batal: 'Dibatalkan' };
async function cancel() {
  const reason = await promptBox('Batalkan rencana', 'Rencana tidak lagi diunduh IFP. Tulis alasan.', 'Mis. jadwal bentrok dengan kegiatan sekolah', 'Batalkan rencana');
  if (!reason) return;
  try { await post('plans/' + p.value.id + '/cancel', { reason }); toast('Rencana dibatalkan.'); load(); } catch (e) { toast(errMsg(e), 'err'); }
}
async function openDup() {
  classes.value = (await get('classrooms' + qs(sp()))).filter((c: any) => c.status === 'aktif' && c.id !== p.value.classroom.id);
  dup.value = { classroom_ids: [], scheduled_at: localInput(p.value.scheduled_at) };
}
async function doDup() {
  try {
    const r = await post('plans/' + p.value.id + '/duplicate', dup.value);
    toast(r.length + ' rencana dibuat.');
    dup.value = null;
    router.push('/rencana');
  } catch (e) { toast(errMsg(e), 'err'); }
}
</script>
<template>
  <div v-if="err" class="notice err">{{ err }}</div>
  <template v-if="p">
    <div class="crumbs"><RouterLink to="/rencana">Rencana sesi</RouterLink> › {{ p.classroom.name }}</div>
    <div class="proj-head">
      <div>
        <h1 style="margin: 0">{{ p.title }}</h1>
        <div class="muted">{{ hari(p.scheduled_at) }}, {{ jam(p.scheduled_at) }} · {{ p.duration_minutes }} menit · {{ p.classroom.name }} · {{ p.subject || 'Mapel belum dipilih' }} · {{ p.teacher.name }}</div>
        <div class="row gap-top"><St :v="p.status" :text="stText[p.status]" /><span v-if="p.cross_grade_confirmed" class="badge fit-lintas_kelas">Materi lintas kelas</span><span v-if="p.copied_from_id" class="badge">Salinan</span></div>
      </div>
      <div class="row wrap">
        <RouterLink v-if="p.can_edit" :to="'/rencana/' + p.id + '/ubah'" class="btn sm">✏️ Ubah</RouterLink>
        <button v-if="u.is_teacher || u.is_operator" class="btn sm" @click="openDup">⧉ Salin ke kelas lain</button>
        <button v-if="p.can_edit && p.status !== 'batal'" class="btn sm danger" @click="cancel">Batalkan</button>
      </div>
    </div>
    <div v-if="p.follow_up_of_session_id" class="notice">Rencana ini adalah tindak lanjut dari <RouterLink :to="'/sesi/' + p.follow_up_of_session_id">sesi sebelumnya</RouterLink>.</div>
    <div class="grid2 gap-top">
      <div class="card">
        <h3 style="margin-top: 0">Kesiapan offline</h3>
        <ul class="ready"><li v-for="r in p.readiness" :key="r.key" :class="{ no: !r.ok }"><span class="mk">{{ r.ok ? '✓' : '!' }}</span><span>{{ r.label }}</span></li></ul>
        <p class="hint">IFP memeriksa ulang kesiapan di perangkat (media terunduh, hash cocok, roster tersimpan) sebelum sesi dimulai.</p>
        <h3>Target</h3><p>{{ p.target || '–' }}</p>
        <h3>Tujuan pembelajaran</h3>
        <div v-for="o in p.objectives" :key="o.id" class="obj"><code>{{ o.code || o.ref }}</code> {{ o.text }} <span class="small muted">· {{ o.source === 'media' ? 'dari media' : 'ditambahkan guru' }}</span></div>
      </div>
      <div class="card">
        <h3 style="margin-top: 0">Pluto Media</h3>
        <div v-if="p.media" class="version">
          <div class="grow"><b>{{ p.media.title }}</b> v{{ p.media.version }}<div class="small muted">{{ size(p.media.size) }}<span v-if="p.media.latest_version !== p.media.version"> · versi terbaru di pustaka: v{{ p.media.latest_version }} (rencana tetap memakai v{{ p.media.version }})</span></div></div>
          <RouterLink :to="'/media/' + p.media.version_id" class="btn xs">Lihat</RouterLink>
        </div>
        <div v-else class="muted">Sesi tanpa Pluto Media.</div>
        <h3>Urutan layar dan aktivitas</h3>
        <div v-for="pg in p.pages" :key="pg.uid" class="small" style="padding: 3px 0">
          <b>{{ pg.no }}. {{ pg.title }}</b> <span class="muted">· {{ pg.kind }}<span v-if="pg.minutes"> · {{ pg.minutes }} mnt</span></span>
          <div v-for="a in pg.activities" :key="a.key" style="padding-left: 18px" :class="{ dim: !p.activities.some((x: any) => x.key === a.key) }">🧩 {{ a.label }}: {{ a.instruction }}</div>
        </div>
      </div>
    </div>
    <div v-if="p.sessions.length" class="card"><h3 style="margin-top: 0">Sesi dari rencana ini</h3><SessRow v-for="s in p.sessions" :key="s.id" :s="s" /></div>
    <Modal v-if="dup" title="Salin rencana ke kelas lain" @close="dup = null">
      <p class="small muted">Tujuan, media, dan aktivitas disalin. Kecocokan mapel dan cakupan media diperiksa ulang untuk setiap kelas.</p>
      <label class="field"><span>Jadwal</span><input v-model="dup.scheduled_at" type="datetime-local" /></label>
      <div class="field"><span>Kelas tujuan</span>
        <label v-for="c in classes" :key="c.id" class="chk"><input v-model="dup.classroom_ids" type="checkbox" :value="c.id" /> {{ c.name }} <span class="small muted">{{ c.level }} {{ c.grade }}</span></label>
      </div>
      <div class="row end"><button class="btn" @click="dup = null">Batal</button><button class="btn primary" :disabled="!dup.classroom_ids.length" @click="doDup">Salin</button></div>
    </Modal>
  </template>
</template>
