<script setup lang="ts">
import { onMounted, reactive, ref, computed, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { get, post, put } from '@/api';
import { me, sp } from '../session';
import { qs, localInput, size } from '../fmt';
import { toast, errMsg } from '../ui';

const route = useRoute();
const router = useRouter();
const u = me();
const editId = route.params.id as string | undefined;
const f = reactive<any>({ classroom_id: (route.query.classroom_id as string) || '', subject_offering_id: '', media_version_id: '', title: '', target: '', scheduled_at: '', duration_minutes: 70, objectives: [] as any[], activities: [] as any[], cross_grade_confirmed: false, status: 'siap', teacher_id: '' });
const classes = ref<any[]>([]);
const cls = ref<any>(null);
const media = ref<any[]>([]);
const version = ref<any>(null);
const staff = ref<any[]>([]);
const q = ref('');
const busy = ref(false);
const error = ref('');

onMounted(async () => {
  const d = new Date(); d.setDate(d.getDate() + 1); d.setHours(7, 30, 0, 0);
  f.scheduled_at = localInput(d.toISOString());
  classes.value = (await get('classrooms' + qs(sp()))).filter((c: any) => c.status === 'aktif');
  media.value = await get('media' + qs(sp()));
  if (u.is_operator) get('staff').then((r) => (staff.value = r.filter((x: any) => x.role === 'guru' && x.status === 'aktif')));
  if (editId) {
    const p = await get('plans/' + editId);
    Object.assign(f, { classroom_id: p.classroom.id, subject_offering_id: p.subject_offering_id || '', media_version_id: p.media?.version_id || '', title: p.title, target: p.target, scheduled_at: localInput(p.scheduled_at), duration_minutes: p.duration_minutes, cross_grade_confirmed: p.cross_grade_confirmed, status: p.status === 'draf' ? 'draf' : 'siap', teacher_id: p.teacher.id });
    await loadClass();
    if (f.media_version_id) await loadVersion(false);
    f.objectives = p.objectives.map((o: any) => ({ ref: o.ref, code: o.code, text: o.text, source: o.source }));
    f.activities = p.activities;
  } else if (f.classroom_id) await loadClass();
  if (route.query.media_version_id) { f.media_version_id = Number(route.query.media_version_id); await loadVersion(true); }
});
async function loadClass() {
  cls.value = f.classroom_id ? await get('classrooms/' + f.classroom_id) : null;
  if (cls.value && !cls.value.subjects.some((s: any) => s.subject_offering_id === f.subject_offering_id)) f.subject_offering_id = '';
}
watch(() => f.classroom_id, (v, o) => { if (o !== undefined && v !== o) loadClass(); });
const subj = computed(() => cls.value?.subjects.find((s: any) => s.subject_offering_id === f.subject_offering_id)?.subject || '');
function fit(v: any): string {
  if (!cls.value) return '';
  const cov = v.coverage || [];
  if (cov.some((x: any) => x.jenjang === cls.value.level && Number(x.grade) === Number(cls.value.grade))) return 'cocok';
  if (cov.some((x: any) => x.jenjang === cls.value.level)) return 'lintas_kelas';
  return 'tidak';
}
const fitText: Record<string, string> = { cocok: 'Sesuai kelas', lintas_kelas: 'Lintas kelas', tidak: 'Jenjang berbeda' };
const mediaRows = computed(() => media.value.filter((m) => m.right?.status === 'aktif' || u.is_admin)
  .map((m) => { const v = m.versions[m.versions.length - 1] || m.versions[0]; return { ...m, v, fit: fit(v) }; })
  .filter((m) => !q.value || (m.title + ' ' + m.subject + ' ' + m.topic).toLowerCase().includes(q.value.toLowerCase()))
  .sort((a, b) => ['cocok', 'lintas_kelas', 'tidak'].indexOf(a.fit) - ['cocok', 'lintas_kelas', 'tidak'].indexOf(b.fit) || (subj.value && a.subject === subj.value ? -1 : 0)));
const versionsOf = computed(() => media.value.find((m) => m.versions.some((v: any) => v.id === Number(f.media_version_id)))?.versions || []);
async function pick(vid: number) { f.media_version_id = vid; await loadVersion(true); }
async function loadVersion(reset: boolean) {
  if (!f.media_version_id) { version.value = null; return; }
  version.value = await get('media/versions/' + f.media_version_id);
  if (reset) {
    if (!f.title || !editId) f.title = version.value.title;
    f.objectives = version.value.objectives.map((o: any) => ({ ref: o.ref, code: o.code, text: o.text, source: 'media' }));
    f.activities = allActs.value.map(toAct);
    f.duration_minutes = version.value.duration_minutes || f.duration_minutes;
    f.cross_grade_confirmed = false;
  }
}
const allActs = computed(() => (version.value?.pages || []).flatMap((p: any) => (p.activities || []).map((a: any) => ({ ...a, page: p }))));
const toAct = (a: any) => ({ page_uid: a.page.uid, page_no: a.page.no, page_title: a.page.title, key: a.key, label: a.label, instruction: a.instruction, objective_ids: a.objective_ids });
const isOn = (a: any) => f.activities.some((x: any) => x.key === a.key);
function toggle(a: any) { f.activities = isOn(a) ? f.activities.filter((x: any) => x.key !== a.key) : [...f.activities, toAct(a)].sort((x: any, y: any) => x.page_no - y.page_no); }
const curFit = computed(() => (version.value ? fit(version.value) : ''));
function addObj() { f.objectives.push({ ref: 'g' + Date.now().toString(36), code: 'TP-G' + (f.objectives.filter((o: any) => o.source === 'guru').length + 1), text: '', source: 'guru' }); }
async function save(status?: string) {
  if (status) f.status = status;
  busy.value = true; error.value = '';
  const body = { ...f, teacher_id: f.teacher_id || undefined, media_version_id: f.media_version_id || null, subject_offering_id: f.subject_offering_id || null };
  try {
    const p = editId ? await put('plans/' + editId, body) : await post('plans' + qs(sp()), body);
    toast('Rencana sesi disimpan.');
    router.push('/rencana/' + p.id);
  } catch (e) { error.value = errMsg(e); window.scrollTo({ top: 0, behavior: 'smooth' }); } finally { busy.value = false; }
}
</script>

<template>
  <div class="crumbs"><RouterLink to="/rencana">Rencana sesi</RouterLink> › {{ editId ? 'Ubah' : 'Baru' }}</div>
  <h1>{{ editId ? 'Ubah rencana sesi' : 'Rencana sesi baru' }}</h1>
  <div v-if="error" class="notice err">{{ error }}</div>
  <div class="card form" style="max-width: none">
    <h3 style="margin-top: 0">1. Kelas dan mata pelajaran</h3>
    <div class="grid3">
      <label class="field"><span>Kelas</span>
        <select v-model="f.classroom_id"><option value="">Pilih kelas…</option><option v-for="c in classes" :key="c.id" :value="c.id">{{ c.name }} · {{ c.level }} {{ c.grade }}{{ c.program ? ' · ' + c.program.code : '' }}</option></select>
      </label>
      <label class="field"><span>Mata pelajaran</span>
        <select v-model="f.subject_offering_id" :disabled="!cls"><option value="">Pilih mapel…</option><option v-for="s in cls?.subjects || []" :key="s.subject_offering_id" :value="s.subject_offering_id">{{ s.subject }}{{ s.program ? ' (' + s.program + ')' : '' }}</option></select>
      </label>
      <label v-if="u.is_operator && staff.length" class="field"><span>Guru</span>
        <select v-model="f.teacher_id"><option value="">Pilih guru…</option><option v-for="t in staff" :key="t.id" :value="t.id">{{ t.name }}</option></select>
      </label>
    </div>
    <p v-if="cls && !cls.subjects.length" class="hint">Kelas ini belum memiliki mapel aktif. Operator dapat mengaturnya di menu Kelas.</p>
    <p class="hint">Hanya kelas dan mapel yang sesuai penugasan Anda yang dapat disimpan. Guru pengganti hanya dalam periode penugasannya.</p>
  </div>

  <div class="card form" style="max-width: none">
    <h3 style="margin-top: 0">2. Pluto Media</h3>
    <div v-if="version" class="version ok">
      <div class="grow"><b>{{ version.title }}</b> <span class="badge">v{{ version.version }}</span>
        <div class="small muted">{{ version.page_count }} layar · {{ version.activity_count }} aktivitas · {{ size(version.size) }} · cakupan {{ version.coverage.map((c: any) => c.jenjang + ' ' + c.grade).join(', ') }}</div>
      </div>
      <select v-if="versionsOf.length > 1" v-model="f.media_version_id" style="width: auto" @change="loadVersion(true)"><option v-for="v in versionsOf" :key="v.id" :value="v.id">v{{ v.version }}</option></select>
      <span class="badge" :class="'fit-' + curFit">{{ fitText[curFit] }}</span>
      <button class="btn sm" @click="f.media_version_id = ''; version = null">Ganti</button>
    </div>
    <div v-if="version && curFit === 'lintas_kelas'" class="notice warn">
      Media ini disusun untuk kelas lain pada jenjang yang sama. <label class="inline"><input v-model="f.cross_grade_confirmed" type="checkbox" /> Saya sengaja memakai materi lintas kelas</label>
    </div>
    <div v-if="version && curFit === 'tidak'" class="notice err">Cakupan media tidak mencakup jenjang kelas ini. Rencana tidak dapat disimpan dengan media ini.</div>
    <template v-if="!version">
      <div class="row"><input v-model="q" class="search" placeholder="Cari judul, mapel, atau topik…" /><span class="small muted">{{ mediaRows.length }} media dengan hak pakai sekolah</span></div>
      <div class="cards gap-top" style="max-height: 460px; overflow: auto">
        <div v-for="m in mediaRows" :key="m.id" class="pcard" :class="{ dim: m.fit === 'tidak' }" @click="m.fit !== 'tidak' && pick(m.v.id)">
          <div class="pcard-top"><span class="badge">{{ m.jenjang }} {{ m.grade }}</span><span v-if="cls" class="badge" :class="'fit-' + m.fit">{{ fitText[m.fit] }}</span></div>
          <h3>{{ m.title }}</h3>
          <div class="small muted">{{ m.subject }} · {{ m.topic }}</div>
          <div class="pcard-foot small"><span>v{{ m.v.version }} · {{ m.v.page_count }} layar</span><span>{{ m.v.activity_count }} aktivitas</span></div>
        </div>
      </div>
      <p class="hint">Media baru dari Pluto Studio atau Pluto Marketplace diunggah dulu ke <RouterLink to="/media">Pustaka Media</RouterLink>. Sesi tanpa media tetap bisa direncanakan (mis. sesi praktik).</p>
    </template>
  </div>

  <div class="card form" style="max-width: none">
    <h3 style="margin-top: 0">3. Jadwal dan target</h3>
    <div class="grid3">
      <label class="field"><span>Judul sesi</span><input v-model="f.title" maxlength="250" /></label>
      <label class="field"><span>Jadwal</span><input v-model="f.scheduled_at" type="datetime-local" /></label>
      <label class="field"><span>Durasi (menit)</span><input v-model.number="f.duration_minutes" type="number" min="5" max="600" /></label>
    </div>
    <label class="field"><span>Target kelas</span><textarea v-model="f.target" rows="2" placeholder="Mis. Kelas mampu menentukan pembilang dan penyebut dari gambar." /></label>
  </div>

  <div class="card form" style="max-width: none">
    <h3 style="margin-top: 0">4. Tujuan pembelajaran</h3>
    <p class="hint">Tujuan diambil dari metadata Pluto Media. Anda boleh menghapus atau menambah tujuan sendiri.</p>
    <div v-for="(o, i) in f.objectives" :key="o.ref" class="row" style="margin-bottom: 6px">
      <input v-model="o.code" style="width: 110px" />
      <input v-model="o.text" class="grow" placeholder="Rumusan tujuan" />
      <span class="badge">{{ o.source === 'media' ? 'Media' : 'Guru' }}</span>
      <button class="btn xs danger" @click="f.objectives.splice(i, 1)">✕</button>
    </div>
    <button class="btn sm" @click="addObj">＋ Tujuan sendiri</button>
  </div>

  <div v-if="allActs.length" class="card form" style="max-width: none">
    <h3 style="margin-top: 0">5. Aktivitas yang dipakai ({{ f.activities.length }}/{{ allActs.length }})</h3>
    <label v-for="a in allActs" :key="a.key" class="chk" :class="{ off: !isOn(a) }">
      <input type="checkbox" :checked="isOn(a)" @change="toggle(a)" />
      <span class="badge">Layar {{ a.page.no }}</span> <b>{{ a.label }}</b> <span class="small muted">{{ a.instruction }}</span>
    </label>
  </div>

  <div class="row end">
    <RouterLink to="/rencana" class="btn">Batal</RouterLink>
    <button class="btn" :disabled="busy" @click="save('draf')">Simpan sebagai draf</button>
    <button class="btn primary" :disabled="busy" @click="save('siap')">Simpan · siap dipakai di IFP</button>
  </div>
</template>
