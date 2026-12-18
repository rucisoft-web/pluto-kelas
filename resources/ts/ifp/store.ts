/**
 * Status & aksi aplikasi IFP Pluto Kelas (offline-first).
 * Semua tindakan kelas dicatat sebagai event append-only di IndexedDB terlebih dahulu,
 * lalu dikirim ke server dalam batch idempoten saat online. Event baru dianggap tersinkron setelah ack server.
 */
import { reactive } from 'vue';
import * as db from './db';
import { v1, download, V1Error } from './api';
import { uuid, nowIso, today, tz, hashPin } from './util';
import { listMedia, importPackage, getMedia, deleteMedia, mediaKey, KELAS_VERSION, type StoredMedia } from '../pluto/package';

export const SCHEMA = '1.0';
export const APP_VERSION = KELAS_VERSION;
const MAX_EVENTS = 450;
const BACKOFF = [5, 15, 60, 300, 900];

export interface Device { device_id: string; device_secret: string; device_name: string; location: string | null; school: { id: number; name: string; code: string; timezone: string }; paired_at: string }
export interface Teacher {
  id: number; name: string; email: string; token: string; expires_at: string; pin_hash: string; pin_salt: string;
  failed: number; locked_until?: string | null; cache?: any; cached_at?: string | null; needs_login?: boolean; added_at: string;
}
export interface Ev { event_id: string; sequence_no: number; type: string; occurred_at: string; payload: any; ack?: string; ack_code?: string; ack_reason?: string }
export interface LocalSession {
  id: string; teacher_id: number; teacher_name: string; classroom_id: string; classroom_name: string; level: string; grade: number;
  lesson_plan_id: string | null; subject_offering_id: number | null; subject: string | null; title: string;
  media_id: string | null; media_version: string | null; media_key: string | null; media_title: string | null;
  status: 'berlangsung' | 'dijeda' | 'selesai_lokal' | 'menunggu_sinkron' | 'tersinkron' | 'dibatalkan';
  sync_state: 'tersimpan_lokal' | 'mengirim' | 'tersinkron' | 'gagal' | 'konflik';
  started_at: string; ended_at: string | null; paused_at: string | null; paused_seconds: number; device_tz: string; cancel_reason?: string;
  page_index: number; roster: { student_id: string; internal_code: string; display_name: string }[];
  attendance: Record<string, { status: string; note: string | null }>; attendance_finalized: boolean;
  results: Record<string, any>; results_finalized: boolean; observations: Record<string, { code: string; text: string; level: string; note?: string }>;
  notes: { note_id: string; kind: string; body: string; visibility: string }[]; follow_ups: any[];
  objectives: { ref: string; code: string; text: string }[]; activities: any[];
  seq: number; events: Ev[]; revisions?: any; conflicts?: any[]; last_error?: string | null; rejected_code?: string | null;
  server_revision?: number; synced_at?: string | null; updated_at: string;
}

export const st = reactive({
  ready: false,
  device: null as Device | null,
  teachers: [] as Teacher[],
  current: null as Teacher | null,
  teacherMode: false,
  screen: 'loading' as 'loading' | 'pair' | 'lock' | 'login' | 'home' | 'session' | 'sync' | 'storage' | 'history',
  sessions: [] as LocalSession[],
  media: [] as any[],
  online: navigator.onLine,
  syncing: false,
  lastSyncAt: null as string | null,
  syncMsg: '',
  nextRetryAt: 0,
  clock: null as null | { offset: number; warning: boolean },
  storage: null as null | { usage: number; quota: number; persisted: boolean },
  busy: '',
  toast: '' as string,
  toastKind: 'ok' as 'ok' | 'err',
  activeId: null as string | null,
});

let toastT: any;
export function toast(m: string, kind: 'ok' | 'err' = 'ok') { st.toast = m; st.toastKind = kind; clearTimeout(toastT); toastT = setTimeout(() => (st.toast = ''), kind === 'err' ? 7000 : 3500); }
const ctx = (t?: Teacher | null) => ({ token: t?.token, deviceId: st.device?.device_id });

// ── Inisialisasi ─────────────────────────────────────────────────────
export async function init() {
  st.device = (await db.kvGet<Device>('device')) || null;
  st.teachers = await db.all<Teacher>('teachers');
  await reloadSessions();
  await reloadMedia();
  st.lastSyncAt = (await db.kvGet<string>('last_sync_at')) || null;
  st.clock = (await db.kvGet('clock')) || null;
  window.addEventListener('online', () => { st.online = true; scheduleSync(1); });
  window.addEventListener('offline', () => (st.online = false));
  await estimateStorage();
  await cleanupAnnotations();
  st.screen = st.device ? 'lock' : 'pair';
  st.ready = true;
  scheduleSync(3);
  setInterval(() => scheduleSync(0), 60000);
}
export async function reloadSessions() {
  st.sessions = (await db.all<LocalSession>('sessions')).sort((a, b) => b.started_at.localeCompare(a.started_at));
}
export async function reloadMedia() {
  st.media = (await listMedia()).map(({ files: _f, manifest, ...m }: any) => ({ ...m, objectives: manifest?.objectives || [], jenjang: manifest?.jenjang, coverage: manifest?.coverage }));
}
export async function estimateStorage() {
  try {
    const e = await navigator.storage?.estimate?.();
    const persisted = (await navigator.storage?.persisted?.()) || false;
    st.storage = { usage: e?.usage || 0, quota: e?.quota || 0, persisted };
  } catch { st.storage = null; }
}

// ── Pemasangan perangkat & guru ─────────────────────────────────────
export async function pair(code: string) {
  const r = await v1('POST', 'devices/pair', { pairing_code: code.trim().toUpperCase(), app_version: APP_VERSION });
  const d: Device = { ...r.data, paired_at: nowIso() };
  await db.kvSet('device', d);
  st.device = d;
  try { await navigator.storage?.persist?.(); } catch { /* opsional */ }
  st.screen = 'login';
}
export async function login(email: string, password: string, pin: string) {
  if (!/^\d{4,8}$/.test(pin)) throw new Error('PIN harus 4–8 angka.');
  const r = await v1('POST', 'auth/login', { device_id: st.device!.device_id, device_secret: st.device!.device_secret, email, password });
  const ph = await hashPin(pin);
  const old = st.teachers.find((t) => t.id === r.data.user.id);
  const t: Teacher = { ...(old || {}), id: r.data.user.id, name: r.data.user.name, email: r.data.user.email, token: r.data.token, expires_at: r.data.expires_at,
    pin_hash: ph.hash, pin_salt: ph.salt, failed: 0, locked_until: null, needs_login: false, added_at: old?.added_at || nowIso(), cache: old?.cache, cached_at: old?.cached_at };
  await saveTeacher(t);
  st.current = t;
  await refreshCache(t).catch((e) => toast('Masuk berhasil, tetapi data offline belum terunduh: ' + e.message, 'err'));
  st.screen = 'home';
  scheduleSync(1);
}
async function saveTeacher(t: Teacher) {
  await db.putOne('teachers', t);
  st.teachers = await db.all<Teacher>('teachers');
  if (st.current?.id === t.id) st.current = st.teachers.find((x) => x.id === t.id) || null;
}
export async function unlock(id: number, pin: string): Promise<string | null> {
  const t = st.teachers.find((x) => x.id === id);
  if (!t) return 'Guru tidak ditemukan.';
  if (t.locked_until && new Date(t.locked_until) > new Date()) return 'Terlalu banyak percobaan. Coba lagi pukul ' + new Date(t.locked_until).toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' }) + '.';
  const h = await hashPin(pin, t.pin_salt);
  if (h.hash !== t.pin_hash) {
    t.failed = (t.failed || 0) + 1;
    if (t.failed >= 5) { t.locked_until = new Date(Date.now() + 5 * 60000).toISOString(); t.failed = 0; }
    await saveTeacher(t);
    return t.locked_until ? 'PIN salah 5 kali. IFP dikunci 5 menit untuk guru ini.' : 'PIN salah (' + t.failed + '/5).';
  }
  t.failed = 0; t.locked_until = null;
  await saveTeacher(t);
  st.current = t;
  st.screen = 'home';
  if (st.online && permitValid(t)) refreshCache(t).catch(() => {});
  return null;
}
export async function verifyPin(pin: string): Promise<boolean> {
  const t = st.current;
  if (!t) return false;
  return (await hashPin(pin, t.pin_salt)).hash === t.pin_hash;
}
export function lock() { st.current = null; st.teacherMode = false; st.screen = 'lock'; }
export const permitValid = (t?: Teacher | null) => !!t && !t.needs_login && new Date(t.expires_at) > new Date();
export function pendingFor(teacherId: number) { return st.sessions.filter((s) => s.teacher_id === teacherId && s.events.some((e) => !e.ack)).length; }
export async function logout(t: Teacher, force = false) {
  const pend = pendingFor(t.id);
  if (pend && !force) throw new Error(pend + ' sesi milik guru ini belum tersinkron. Sinkronkan dulu sebelum keluar, atau pilih "Keluar tetapi simpan data".');
  if (st.online && permitValid(t)) await v1('POST', 'auth/logout', {}, ctx(t)).catch(() => {});
  if (pend) { t.token = ''; t.needs_login = true; await saveTeacher(t); }
  else { await db.delOne('teachers', t.id); st.teachers = await db.all('teachers'); }
  lock();
}

// ── Cache offline berizin ───────────────────────────────────────────
export async function refreshCache(t: Teacher, withMedia = true) {
  st.busy = 'Mengunduh rencana, roster, dan rubrik…';
  try {
    const r = await v1('GET', 'offline-package', undefined, ctx(t), 60000);
    t.cache = r.data; t.cached_at = nowIso();
    await saveTeacher(t);
    if (withMedia) await downloadPlannedMedia(t);
  } catch (e) {
    if (e instanceof V1Error && e.status === 401) { t.needs_login = true; await saveTeacher(t); }
    throw e;
  } finally { st.busy = ''; }
}
export function mediaInfo(t: Teacher | null, mediaId: string, version: string) {
  return (t?.cache?.media || []).find((m: any) => m.media_id === mediaId && m.version === version);
}
export const hasMedia = (mediaId?: string | null, version?: string | null) => !!mediaId && !!version && st.media.some((m: any) => m.key === mediaKey(mediaId, version));
export async function downloadPlannedMedia(t: Teacher) {
  const need = new Map<string, any>();
  for (const p of t.cache?.lesson_plans || []) {
    if (p.media && p.status === 'siap' && !hasMedia(p.media.media_id, p.media.version)) {
      const m = mediaInfo(t, p.media.media_id, p.media.version);
      if (m) need.set(m.version_id, m);
    }
  }
  let i = 0;
  for (const m of need.values()) {
    i++;
    await downloadMedia(t, m, (p) => (st.busy = `Mengunduh Pluto Media ${i}/${need.size}: ${m.title} (${p}%)`));
  }
}
export async function downloadMedia(t: Teacher, m: any, onP?: (p: number) => void) {
  const { blob } = await download(m.download_url.replace(/^https?:\/\/[^/]+/, ''), ctx(t), onP);
  const res = await importPackage(blob, m.title + '.pluto');
  if (m.sha256 && res.media.sha256 && res.media.sha256 !== m.sha256) {
    await deleteMedia(res.media.key);
    throw new Error('Hash paket "' + m.title + '" tidak cocok dengan server. Unduhan dibatalkan.');
  }
  await reloadMedia(); await estimateStorage();
  return res.media;
}
export async function importFromFile(f: File) {
  st.busy = 'Memeriksa paket ' + f.name + '…';
  try {
    const r = await importPackage(f, f.name, (msg, p) => (st.busy = msg + (p ? ` (${p}%)` : '')));
    await reloadMedia(); await estimateStorage();
    return r;
  } finally { st.busy = ''; }
}

// ── Kesiapan offline (KL-PL-02) ─────────────────────────────────────
export function assignmentFor(t: Teacher | null, classroomId: string, subjectOfferingId: number | null, date = today()) {
  return (t?.cache?.assignments || []).find((a: any) => a.classroom_id === classroomId && (!a.subject_offering_id || !subjectOfferingId || a.subject_offering_id === subjectOfferingId)
    && a.starts_on <= date && (!a.ends_on || a.ends_on >= date));
}
export function classroom(t: Teacher | null, id: string) { return (t?.cache?.classrooms || []).find((c: any) => c.id === id); }
export function readiness(t: Teacher | null, plan: any) {
  const c = classroom(t, plan.classroom.id);
  const asg = assignmentFor(t, plan.classroom.id, plan.subject_offering_id, (plan.scheduled_at || nowIso()).slice(0, 10));
  const items = [
    { ok: permitValid(t), label: permitValid(t) ? 'Izin offline guru berlaku s.d. ' + new Date(t!.expires_at).toLocaleDateString('id-ID') : 'Izin offline berakhir — masuk ulang saat online' },
    { ok: !!asg, label: asg ? (asg.role === 'pengganti' ? `Penugasan pengganti s.d. ${asg.ends_on}` : 'Penugasan kelas berlaku') : 'Tidak ada penugasan yang berlaku pada tanggal sesi' },
    { ok: !plan.media || hasMedia(plan.media.media_id, plan.media.version), label: !plan.media ? 'Sesi tanpa Pluto Media' : hasMedia(plan.media.media_id, plan.media.version) ? `Media "${plan.media.title}" v${plan.media.version} tersimpan & terverifikasi` : `Media "${plan.media.title}" v${plan.media.version} belum terunduh` },
    { ok: !!c && (!c.roster_enabled || (c.roster || []).length > 0), label: !c ? 'Data kelas belum ada di cache' : c.roster_enabled ? `Roster ${c.roster.length} siswa tersimpan` : 'Kelas tanpa roster/presensi' },
    { ok: (t?.cache?.rubric_levels || []).length > 0, label: (t?.cache?.rubric_levels || []).length ? 'Rubrik observasi tersedia' : 'Rubrik observasi belum ada' },
    { ok: !st.storage || !st.storage.quota || st.storage.usage / st.storage.quota < 0.95, label: 'Ruang penyimpanan cukup' },
  ];
  return { ok: items.every((i) => i.ok), items };
}

// ── Sesi lokal ──────────────────────────────────────────────────────
export const activeSession = () => st.sessions.find((s) => s.status === 'berlangsung' || s.status === 'dijeda') || null;
export async function saveSession(s: LocalSession) {
  s.updated_at = nowIso();
  await db.putOne('sessions', s);
  const i = st.sessions.findIndex((x) => x.id === s.id);
  if (i >= 0) st.sessions[i] = { ...s }; else st.sessions.unshift({ ...s });
}
export function addEvent(s: LocalSession, type: string, payload: any = {}) {
  s.seq += 1;
  s.events.push({ event_id: uuid(), sequence_no: s.seq, type, occurred_at: nowIso(), payload });
  if (s.sync_state === 'tersinkron') s.sync_state = 'tersimpan_lokal';
  if (s.status === 'tersinkron') s.status = 'menunggu_sinkron';
}
export async function startSession(opts: { plan?: any; classroom_id: string; subject_offering_id: number | null; media?: { media_id: string; version: string; title: string } | null; title?: string }) {
  const t = st.current!;
  if (!permitValid(t)) throw new Error('Izin offline Anda berakhir. Masuk ulang dengan kata sandi saat online.');
  const act = activeSession();
  if (act) throw new Error('Masih ada sesi berjalan (' + act.classroom_name + '). Akhiri atau lanjutkan sesi itu terlebih dahulu.');
  const c = classroom(t, opts.classroom_id);
  if (!c) throw new Error('Kelas tidak ada dalam data offline Anda.');
  if (!assignmentFor(t, opts.classroom_id, opts.subject_offering_id)) throw new Error('Anda tidak memiliki penugasan yang berlaku untuk kelas/mapel ini hari ini.');
  const media = opts.plan?.media || opts.media || null;
  if (media && !hasMedia(media.media_id, media.version)) throw new Error('Pluto Media belum tersimpan di IFP. Unduh atau impor dari flashdisk terlebih dahulu.');
  const subj = c.subjects.find((x: any) => x.subject_offering_id === opts.subject_offering_id);
  let objectives = (opts.plan?.objectives || []).map((o: any) => ({ ref: String(o.ref ?? 'g' + o.id), code: o.code, text: o.text }));
  if (!objectives.length && media) {
    const m = st.media.find((x: any) => x.key === mediaKey(media.media_id, media.version));
    objectives = (m?.objectives || []).map((o: any) => ({ ref: String(o.id), code: o.code, text: o.text }));
  }
  const s: LocalSession = {
    id: uuid(), teacher_id: t.id, teacher_name: t.name, classroom_id: c.id, classroom_name: c.name, level: c.level, grade: c.grade,
    lesson_plan_id: opts.plan?.id || null, subject_offering_id: opts.subject_offering_id, subject: subj?.subject || opts.plan?.subject || null,
    title: opts.plan?.title || opts.title || (media ? media.title : 'Sesi ' + c.name),
    media_id: media?.media_id || null, media_version: media?.version || null, media_key: media ? mediaKey(media.media_id, media.version) : null, media_title: media?.title || null,
    status: 'berlangsung', sync_state: 'tersimpan_lokal', started_at: nowIso(), ended_at: null, paused_at: null, paused_seconds: 0, device_tz: tz(),
    page_index: 0, roster: c.roster_enabled ? (c.roster || []).map((r: any) => ({ ...r })) : [], attendance: {}, attendance_finalized: false,
    results: {}, results_finalized: false, observations: {}, notes: [], follow_ups: [], objectives, activities: opts.plan?.activities || [],
    seq: 0, events: [], updated_at: nowIso(),
  };
  for (const r of s.roster) s.attendance[r.student_id] = { status: 'belum', note: null };
  addEvent(s, 'session_started', { mode: 'kelas', plan_title: s.title });
  await saveSession(s);
  st.activeId = s.id;
  st.screen = 'session';
  return s;
}
export async function pauseSession(s: LocalSession) {
  if (s.status !== 'berlangsung') return;
  s.status = 'dijeda'; s.paused_at = nowIso(); addEvent(s, 'session_paused'); await saveSession(s);
}
export async function resumeSession(s: LocalSession) {
  if (s.status !== 'dijeda') return;
  if (s.paused_at) s.paused_seconds += Math.round((Date.now() - new Date(s.paused_at).getTime()) / 1000);
  s.status = 'berlangsung'; s.paused_at = null; addEvent(s, 'session_resumed'); await saveSession(s);
}
export async function endSession(s: LocalSession) {
  if (s.status === 'dijeda') await resumeSession(s);
  if (s.roster.length && !s.attendance_finalized) { s.attendance_finalized = true; addEvent(s, 'attendance_finalized'); }
  if (!s.results_finalized) { s.results_finalized = true; addEvent(s, 'results_finalized'); }
  s.ended_at = nowIso(); addEvent(s, 'session_ended'); s.status = 'menunggu_sinkron';
  await saveSession(s);
  st.teacherMode = false; st.activeId = null;
  scheduleSync(1);
}
export async function cancelSession(s: LocalSession, reason: string) {
  if (reason.trim().length < 5) throw new Error('Alasan pembatalan minimal 5 karakter.');
  s.cancel_reason = reason; s.ended_at = nowIso(); s.status = 'dibatalkan';
  addEvent(s, 'session_cancelled', { reason });
  await saveSession(s);
  st.teacherMode = false; st.activeId = null;
  scheduleSync(1);
}
const baseRev = (s: LocalSession, kind: string, key: string) => Number(s.revisions?.[kind]?.[key] || 0);
export async function setAttendance(s: LocalSession, studentId: string, status: string, note: string | null = null, reason?: string) {
  s.attendance[studentId] = { status, note };
  addEvent(s, 'attendance_set', { student_id: studentId, status, note, base_revision: baseRev(s, 'attendance', studentId), ...(reason ? { reason } : {}) });
  await saveSession(s);
}
export async function finalizeAttendance(s: LocalSession) {
  for (const r of s.roster) if (s.attendance[r.student_id]?.status === 'belum') await setAttendance(s, r.student_id, 'hadir');
  s.attendance_finalized = true; addEvent(s, 'attendance_finalized'); await saveSession(s);
}
export async function recordActivity(s: LocalSession, comp: string, result: any, page: any, actMeta?: any) {
  const prev = s.results[comp];
  const title = (actMeta?.label || result.template || 'Aktivitas') + ': ' + (actMeta?.instruction || page?.title || '').slice(0, 60);
  const objectiveIds = actMeta?.objective_ids || (page?.objective_ids || []).map(String);
  if (!prev) {
    // percobaan pertama dicatat otomatis (tingkat kelas); percobaan berikutnya hanya menambah jumlah percobaan lokal
    s.results[comp] = { activity_key: comp, title, page_title: page?.title, page_uid: page?.uid, template: result.template, objective_ids: objectiveIds, attempts: result.attempts || 1, correct: result.correct ?? null, total: result.total ?? null, completed: true, needs_repeat: false, difficulty_note: '', source: 'otomatis' };
    addEvent(s, 'activity_completed', { activity_id: comp, template: result.template, title, page_uid: page?.uid, page_title: page?.title, objective_ids: objectiveIds, completed: true, correct: result.correct, total: result.total, attempts: result.attempts || 1 });
  } else {
    prev.attempts = result.attempts || prev.attempts + 1;
  }
  await saveSession(s);
}
export async function setResult(s: LocalSession, key: string, patch: any, reason?: string) {
  const r = s.results[key] = { ...(s.results[key] || {}), ...patch, source: 'guru' };
  if (r.correct !== null && r.total !== null && Number(r.correct) > Number(r.total)) throw new Error('Jumlah benar tidak boleh melebihi jumlah respons.');
  addEvent(s, 'result_recorded', { activity_key: key, activity_title: r.title, page_title: r.page_title, template: r.template, objective_refs: r.objective_ids, attempts: r.attempts, completed: r.completed,
    correct: r.correct === '' ? null : r.correct, total: r.total === '' ? null : r.total, difficulty_note: r.difficulty_note, needs_repeat: !!r.needs_repeat, verified: true, base_revision: baseRev(s, 'results', key), ...(reason ? { reason } : {}) });
  await saveSession(s);
}
export async function setObservation(s: LocalSession, o: { ref: string; code: string; text: string }, level: string, note = '') {
  s.observations[o.ref] = { code: o.code, text: o.text, level, note };
  addEvent(s, 'observation_set', { objective_ref: o.ref, objective_code: o.code, objective_text: o.text, rubric_level_code: level, note, base_revision: baseRev(s, 'observations', o.ref) });
  await saveSession(s);
}
export async function saveNote(s: LocalSession, n: { note_id?: string; kind: string; body: string; visibility: string }) {
  const id = n.note_id || uuid();
  const i = s.notes.findIndex((x) => x.note_id === id);
  const rec = { note_id: id, kind: n.kind, body: n.body, visibility: n.visibility };
  if (i >= 0) s.notes[i] = rec; else s.notes.push(rec);
  addEvent(s, 'note_saved', { ...rec, base_revision: baseRev(s, 'notes', id) });
  await saveSession(s);
}
export async function saveFollowUp(s: LocalSession, f: any) {
  const id = f.follow_up_id || uuid();
  const obj = s.objectives.find((o) => o.ref === f.objective_ref);
  const rec = { follow_up_id: id, action: f.action, objective_ref: f.objective_ref || null, objective_text: obj?.text || null, description: f.description, due_on: f.due_on || null, status: f.status || 'terbuka' };
  const i = s.follow_ups.findIndex((x) => x.follow_up_id === id);
  if (i >= 0) s.follow_ups[i] = rec; else s.follow_ups.push(rec);
  addEvent(s, 'follow_up_saved', rec);
  await saveSession(s);
}
export async function savePage(s: LocalSession, i: number, page: any) {
  s.page_index = i;
  addEvent(s, 'page_viewed', { page_uid: page?.uid, page_no: i + 1, page_title: page?.title });
  await saveSession(s);
}

// ── Anotasi (lokal) ─────────────────────────────────────────────────
export async function saveAnnotation(s: LocalSession, pageUid: string, blob: Blob) {
  const maxKb = st.current?.cache?.annotation?.max_kb || 800;
  if (blob.size > maxKb * 1024) throw new Error(`Anotasi terlalu besar (${Math.round(blob.size / 1024)} KB, batas ${maxKb} KB).`);
  const id = uuid();
  await db.putOne('annotations', { id, session_id: s.id, page_uid: pageUid, blob, created_at: nowIso() });
  addEvent(s, 'annotation_saved', { annotation_id: id, page_uid: pageUid, size_kb: Math.round(blob.size / 1024), stored: 'lokal' });
  await saveSession(s);
}
async function cleanupAnnotations() {
  const days = 30;
  const limit = Date.now() - days * 86400000;
  for (const a of await db.all<any>('annotations')) if (new Date(a.created_at).getTime() < limit) await db.delOne('annotations', a.id);
}

// ── Sinkronisasi ────────────────────────────────────────────────────
let attempt = 0;
let timer: any = null;
export function scheduleSync(sec: number) {
  clearTimeout(timer);
  timer = setTimeout(() => { syncNow().catch(() => {}); }, sec * 1000);
}
const sendable = (s: LocalSession) => s.status !== 'berlangsung' && s.status !== 'dijeda' && s.events.some((e) => !e.ack);
export function pendingCount() { return st.sessions.filter((s) => s.events.some((e) => !e.ack)).length; }

export async function syncNow(manual = false): Promise<void> {
  if (st.syncing || !st.device) return;
  if (!st.online && !manual) return;
  if (!manual && Date.now() < st.nextRetryAt) return;
  st.syncing = true;
  try {
    let batch = await db.kvGet<any>('outbox_batch');
    for (let guard = 0; guard < 20; guard++) {
      if (!batch) batch = await buildBatch();
      if (!batch) break;
      const t = st.teachers.find((x) => x.id === batch.teacher_id);
      if (!t || !t.token) {
        await failBatch(batch, 'Guru ' + (t?.name || '') + ' perlu masuk ulang di IFP untuk mengirim sesi ini.');
        await db.kvDel('outbox_batch'); batch = null; break;
      }
      await db.kvSet('outbox_batch', batch);
      for (const id of batch.session_ids) { const s = st.sessions.find((x) => x.id === id); if (s) { s.sync_state = 'mengirim'; await saveSession(s); } }
      st.syncMsg = 'Mengirim ' + batch.payload.sessions.length + ' sesi…';
      try {
        const r = await v1('POST', 'class-sessions/sync', { ...batch.payload, pending_after: Math.max(0, pendingCount() - batch.session_ids.length), storage: st.storage ? { usage: st.storage.usage, quota: st.storage.quota } : null }, ctx(t), 90000);
        await applyResponse(batch, r.data, r.meta);
        await db.kvDel('outbox_batch');
        batch = null;
      } catch (e: any) {
        if (e instanceof V1Error && e.status === 401) {
          t.needs_login = true; await saveTeacher(t);
          await failBatch(batch, e.message);
          await db.kvDel('outbox_batch'); batch = null;
          continue;
        }
        if (e instanceof V1Error && e.status === 422) {
          await failBatch(batch, e.message);
          await db.kvDel('outbox_batch'); batch = null;
          continue;
        }
        // offline / 5xx / 409: simpan batch dengan kunci yang sama, coba lagi dengan jeda bertahap
        for (const id of batch.session_ids) { const s = st.sessions.find((x) => x.id === id); if (s) { s.sync_state = 'gagal'; s.last_error = e.message; await saveSession(s); } }
        const wait = BACKOFF[Math.min(attempt, BACKOFF.length - 1)];
        attempt++;
        st.nextRetryAt = Date.now() + wait * 1000;
        st.syncMsg = e.message + ' Mencoba lagi dalam ' + (wait < 60 ? wait + ' detik' : Math.round(wait / 60) + ' menit') + '.';
        scheduleSync(wait);
        return;
      }
    }
    attempt = 0; st.nextRetryAt = 0;
    st.lastSyncAt = nowIso(); await db.kvSet('last_sync_at', st.lastSyncAt);
    st.syncMsg = pendingCount() ? '' : 'Semua sesi tersinkron.';
  } finally {
    st.syncing = false;
    await reloadSessions();
  }
}
async function failBatch(batch: any, msg: string) {
  for (const id of batch.session_ids) {
    const s = st.sessions.find((x) => x.id === id);
    if (s) { s.sync_state = 'gagal'; s.last_error = msg; await saveSession(s); }
  }
  st.syncMsg = msg;
}
async function buildBatch() {
  const pend = st.sessions.filter(sendable).sort((a, b) => a.started_at.localeCompare(b.started_at));
  const ready = pend.filter((s) => s.sync_state !== 'gagal' || !s.rejected_code);
  if (!ready.length) return null;
  const teacherId = ready.find((s) => st.teachers.find((t) => t.id === s.teacher_id && t.token && !t.needs_login))?.teacher_id ?? ready[0].teacher_id;
  const t = st.teachers.find((x) => x.id === teacherId);
  if (!t || !t.token || t.needs_login) {
    for (const s of ready.filter((x) => x.teacher_id === teacherId)) { s.sync_state = 'gagal'; s.last_error = 'Guru ' + s.teacher_name + ' perlu masuk ulang (kata sandi) untuk mengirim sesi ini.'; await saveSession(s); }
    return null;
  }
  const sessions: any[] = [];
  const ids: string[] = [];
  let count = 0;
  for (const s of ready.filter((x) => x.teacher_id === teacherId)) {
    const evs = s.events.filter((e) => !e.ack).slice(0, MAX_EVENTS - count);
    if (!evs.length) break;
    count += evs.length;
    ids.push(s.id);
    sessions.push({
      local_session_id: s.id, lesson_plan_id: s.lesson_plan_id, classroom_id: s.classroom_id, subject_offering_id: s.subject_offering_id,
      media_id: s.media_id, media_version: s.media_version, status: s.status === 'tersinkron' ? 'menunggu_sinkron' : s.status,
      started_at: s.started_at, ended_at: s.ended_at, paused_seconds: s.paused_seconds, device_tz: s.device_tz,
      snapshot: { media_title: s.media_title, plan_title: s.title }, roster_snapshot: s.roster,
      events: evs.map(({ ack: _a, ack_code: _c, ack_reason: _r, ...e }) => e),
    });
    if (count >= MAX_EVENTS) break;
  }
  if (!sessions.length) return null;
  return {
    teacher_id: teacherId, session_ids: ids,
    payload: { schema_version: SCHEMA, device_id: st.device!.device_id, idempotency_key: uuid(), app_version: APP_VERSION, sent_at: nowIso(), sessions },
  };
}
async function applyResponse(batch: any, data: any, meta: any) {
  const acks = new Map<string, any>((data?.acks || []).map((a: any) => [a.event_id, a]));
  const sessInfo = new Map<string, any>((data?.sessions || []).map((x: any) => [x.local_session_id, x]));
  const conflicts = data?.conflicts || [];
  if (meta?.clock_offset_seconds !== undefined && meta.clock_offset_seconds !== null) {
    st.clock = { offset: meta.clock_offset_seconds, warning: !!meta.clock_warning };
    await db.kvSet('clock', st.clock);
  }
  for (const id of batch.session_ids) {
    const s = st.sessions.find((x) => x.id === id);
    if (!s) continue;
    for (const e of s.events) {
      const a = acks.get(e.event_id);
      if (a) { e.ack = a.status; e.ack_code = a.code; e.ack_reason = a.reason; }
    }
    const info = sessInfo.get(id);
    if (info?.revisions) s.revisions = info.revisions;
    if (info?.server_revision) s.server_revision = info.server_revision;
    const myConf = conflicts.filter((c: any) => c.local_session_id === id);
    if (myConf.length) s.conflicts = [...(s.conflicts || []).filter((c: any) => !myConf.some((m: any) => m.id === c.id)), ...myConf];
    if (info?.rejected) {
      s.sync_state = 'gagal'; s.rejected_code = info.code; s.last_error = info.reason;
    } else if (s.events.some((e) => e.ack === 'ditolak')) {
      s.sync_state = 'gagal'; s.last_error = s.events.find((e) => e.ack === 'ditolak')?.ack_reason || 'Sebagian event ditolak server.';
    } else if ((info?.open_conflicts || 0) > 0) {
      s.sync_state = 'konflik'; s.last_error = null;
    } else if (!s.events.some((e) => !e.ack)) {
      s.sync_state = 'tersinkron'; s.last_error = null; s.synced_at = nowIso();
      if (s.status === 'menunggu_sinkron' || s.status === 'selesai_lokal') s.status = 'tersinkron';
    } else s.sync_state = 'tersimpan_lokal';
    await saveSession(s);
  }
}
/** Kirim ulang event yang ditolak setelah penyebabnya diperbaiki (mis. operator menambah penugasan/hak media). Kunci batch baru dipakai. */
export async function retryRejected(s: LocalSession) {
  for (const e of s.events) if (e.ack === 'ditolak') { delete e.ack; delete e.ack_code; delete e.ack_reason; }
  s.rejected_code = null; s.sync_state = 'tersimpan_lokal'; s.last_error = null;
  await saveSession(s);
  await syncNow(true);
}
export async function resolveConflict(s: LocalSession, c: any, choice: string, value: any, reason: string) {
  const t = st.teachers.find((x) => x.id === s.teacher_id);
  if (!t?.token) throw new Error('Guru pemilik sesi perlu masuk ulang.');
  const r = await v1('POST', 'class-sessions/' + s.id + '/resolve-conflict', { conflict_id: c.id, choice, value, reason }, ctx(t));
  s.conflicts = (s.conflicts || []).map((x) => (x.id === c.id ? r.data : x));
  if (r.meta?.revisions) s.revisions = r.meta.revisions;
  if (choice !== 'perangkat' && c.entity === 'attendance' && s.attendance[c.entity_key]) {
    const v = choice === 'server' ? c.server_value : value;
    s.attendance[c.entity_key] = { status: v.status, note: v.note ?? null };
  }
  s.sync_state = (s.conflicts || []).some((x) => x.status === 'terbuka') ? 'konflik' : 'tersinkron';
  if (s.sync_state === 'tersinkron' && s.status !== 'dibatalkan') s.status = 'tersinkron';
  await saveSession(s);
}
export async function refreshConflicts(s: LocalSession) {
  const t = st.teachers.find((x) => x.id === s.teacher_id);
  if (!t?.token) return;
  const r = await v1('GET', 'class-sessions/' + s.id, undefined, ctx(t));
  s.conflicts = r.data.conflicts; s.revisions = r.data.revisions;
  if (!s.conflicts!.some((c: any) => c.status === 'terbuka') && s.sync_state === 'konflik') { s.sync_state = 'tersinkron'; if (s.status !== 'dibatalkan') s.status = 'tersinkron'; }
  await saveSession(s);
}

// ── Penyimpanan & pemulihan ─────────────────────────────────────────
export async function exportRecovery(): Promise<Blob> {
  const data = { app: 'pluto-kelas-ifp', version: APP_VERSION, exported_at: nowIso(), device: st.device ? { device_id: st.device.device_id, device_name: st.device.device_name, school: st.device.school } : null,
    sessions: st.sessions.filter((s) => s.events.some((e) => !e.ack)) };
  return new Blob([JSON.stringify(data, null, 1)], { type: 'application/json' });
}
export async function removeSyncedSessions(olderThanDays = 30) {
  const limit = Date.now() - olderThanDays * 86400000;
  let n = 0;
  for (const s of st.sessions) if (s.sync_state === 'tersinkron' && !s.events.some((e) => !e.ack) && new Date(s.started_at).getTime() < limit) { await db.delOne('sessions', s.id); n++; }
  await reloadSessions(); await estimateStorage();
  return n;
}
export async function removeMedia(key: string) {
  const used = st.sessions.some((s) => s.media_key === key && (s.status === 'berlangsung' || s.status === 'dijeda'));
  if (used) throw new Error('Media sedang dipakai sesi berjalan.');
  await deleteMedia(key); await reloadMedia(); await estimateStorage();
}
export { getMedia };
