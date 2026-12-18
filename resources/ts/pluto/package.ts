/**
 * Verifikasi & pemuatan paket .pluto (diadaptasi dari Pluto Player).
 * Dipakai dashboard (pratinjau) dan aplikasi IFP (penyimpanan offline per media_id + versi).
 * Paket hanya disimpan setelah SELURUH pemeriksaan lolos, sehingga versi lama tetap aman bila impor gagal.
 */
import JSZip from 'jszip';

export const PLAYER_VERSION = '1.0';
export const KELAS_VERSION = '1.0.0';
const SUPPORTED_SCHEMA_MAJOR = 1;
const MAX_PACKAGE_BYTES = 1024 * 1024 * 1024;
const ALLOWED_EXT = ['json', 'png', 'jpg', 'jpeg', 'webp', 'gif', 'mp3', 'wav', 'ogg', 'm4a', 'aac', 'mp4', 'webm', 'ogv'];
const MIME: Record<string, string> = {
  json: 'application/json', png: 'image/png', jpg: 'image/jpeg', jpeg: 'image/jpeg', webp: 'image/webp', gif: 'image/gif',
  mp3: 'audio/mpeg', wav: 'audio/wav', ogg: 'audio/ogg', m4a: 'audio/mp4', aac: 'audio/aac', mp4: 'video/mp4', webm: 'video/webm', ogv: 'video/ogg',
};

export interface StoredMedia {
  key: string;
  media_id: string;
  sha256?: string;
  version: string;
  title: string;
  subject: string;
  grade: number;
  topic: string;
  author: string;
  school: string;
  page_count: number;
  size: number;
  imported_at: string;
  last_opened_at?: string;
  manifest: any;
  files: Record<string, Blob>;
}

function db(): Promise<IDBDatabase> {
  return new Promise((resolve, reject) => {
    const r = indexedDB.open('pluto-kelas-media', 1);
    r.onupgradeneeded = () => r.result.createObjectStore('media', { keyPath: 'key' });
    r.onsuccess = () => resolve(r.result);
    r.onerror = () => reject(r.error);
  });
}
async function tx<T>(mode: IDBTransactionMode, fn: (s: IDBObjectStore) => IDBRequest<T>): Promise<T> {
  const d = await db();
  return new Promise((resolve, reject) => {
    const t = d.transaction('media', mode);
    const req = fn(t.objectStore('media'));
    t.oncomplete = () => resolve(req.result);
    t.onerror = () => reject(t.error);
    t.onabort = () => reject(t.error || new Error('Penyimpanan dibatalkan (ruang penyimpanan penuh?)'));
  });
}
export const listMedia = () => tx<StoredMedia[]>('readonly', (s) => s.getAll());
export const mediaKey = (id: string, version: string) => id + '@' + version;
export const getMedia = (key: string) => tx<StoredMedia | undefined>('readonly', (s) => s.get(key));
export const putMedia = (m: StoredMedia) => tx('readwrite', (s) => s.put(m));
export const deleteMedia = (key: string) => tx('readwrite', (s) => s.delete(key));

async function sha256(buf: ArrayBuffer): Promise<string> {
  const h = await crypto.subtle.digest('SHA-256', buf);
  return Array.from(new Uint8Array(h)).map((b) => b.toString(16).padStart(2, '0')).join('');
}

export function safePath(p: string): boolean {
  if (!p || p.length > 300) return false;
  if (p.startsWith('/') || p.includes('\\') || /^[a-z]:/i.test(p)) return false;
  if (p.split('/').some((seg) => seg === '..' || seg === '.')) return false;
  return /^[A-Za-z0-9._\-/]+$/.test(p);
}
const ext = (p: string) => (p.split('.').pop() || '').toLowerCase();

export type Progress = (msg: string, pct?: number) => void;

/** Verifikasi tanpa menyimpan. Melempar Error berbahasa Indonesia bila paket tidak valid. */
export async function verifyPackage(file: Blob, name: string, onProgress: Progress = () => {}): Promise<StoredMedia> {
  if (file.size > MAX_PACKAGE_BYTES) throw new Error('Paket melebihi batas 1 GB.');
  if (name && !/\.pluto$/i.test(name)) throw new Error('Berkas harus berekstensi .pluto');
  onProgress('Membuka paket…', 5);
  let zip: JSZip;
  try { zip = await JSZip.loadAsync(file); } catch { throw new Error('Berkas rusak atau bukan paket Pluto Media.'); }

  const entries = Object.values(zip.files).filter((f) => !f.dir);
  for (const f of entries) {
    if (!safePath(f.name)) throw new Error('Paket berisi jalur berkas yang tidak aman: ' + f.name);
    if (!ALLOWED_EXT.includes(ext(f.name))) throw new Error('Paket berisi jenis berkas yang tidak diizinkan: ' + f.name);
  }
  const mf = zip.file('manifest.json');
  if (!mf) throw new Error('manifest.json tidak ditemukan.');
  let manifest: any;
  try { manifest = JSON.parse(await mf.async('string')); } catch { throw new Error('manifest.json tidak dapat dibaca.'); }
  if (manifest.format !== 'pluto-media') throw new Error('Bukan paket Pluto Media.');
  const major = parseInt(String(manifest.schema_version || '0'), 10);
  if (major !== SUPPORTED_SCHEMA_MAJOR) throw new Error(`Versi skema ${manifest.schema_version} belum didukung Player ${PLAYER_VERSION}. Perbarui aplikasi Pluto Kelas.`);
  if (manifest.minimum_player_version && parseFloat(manifest.minimum_player_version) > parseFloat(PLAYER_VERSION)) {
    throw new Error(`Paket membutuhkan Pluto Player versi ${manifest.minimum_player_version} atau lebih baru (perbarui Pluto Kelas).`);
  }
  if (!Array.isArray(manifest.pages) || !manifest.pages.length) throw new Error('Paket tidak memiliki halaman.');

  const expected = new Map<string, string>();
  for (const c of manifest.content_hashes || []) expected.set(c.path, c.sha256);
  for (const a of manifest.assets || []) expected.set(a.path, a.sha256);
  for (const p of [...manifest.pages, ...(manifest.activities || [])]) if (!expected.has(p)) throw new Error('Hash tidak tersedia untuk ' + p);

  const files: Record<string, Blob> = {};
  let i = 0;
  let total = 0;
  for (const [path, hash] of expected) {
    i++;
    if (!safePath(path)) throw new Error('Jalur tidak aman di manifest: ' + path);
    const f = zip.file(path);
    if (!f) throw new Error('Berkas hilang dari paket: ' + path);
    onProgress('Memeriksa keutuhan ' + path.split('/').pop(), 10 + Math.round((i / expected.size) * 80));
    const buf = await f.async('arraybuffer');
    if ((await sha256(buf)) !== hash) throw new Error('Berkas rusak atau telah diubah: ' + path);
    files[path] = new Blob([buf], { type: MIME[ext(path)] || 'application/octet-stream' });
    total += buf.byteLength;
  }

  const media: StoredMedia = {
    key: mediaKey(manifest.media_id, manifest.package_version), sha256: await sha256(await file.arrayBuffer()),
    media_id: manifest.media_id, version: manifest.package_version, title: manifest.title, subject: manifest.subject, grade: manifest.grade,
    topic: manifest.topic, author: manifest.author, school: manifest.school, page_count: manifest.pages.length, size: total,
    imported_at: new Date().toISOString(), manifest, files,
  };
  return media;
}

/** Impor ke penyimpanan perangkat (IFP). */
export async function importPackage(file: Blob, name: string, onProgress: Progress = () => {}): Promise<{ media: StoredMedia; existed: boolean }> {
  const media = await verifyPackage(file, name, onProgress);
  const old = await getMedia(media.key).catch(() => undefined);
  onProgress('Menyimpan ke perangkat…', 95);
  await putMedia(media);
  onProgress('Selesai', 100);
  return { media, existed: !!old };
}

/** Bangun daftar halaman siap putar: baca JSON halaman & gabungkan parameter aktivitas dari berkas terpisah. */
export async function loadPages(m: StoredMedia): Promise<any[]> {
  const readJson = async (p: string) => JSON.parse(await m.files[p].text());
  const pages = [];
  for (const p of m.manifest.pages) {
    const pg = await readJson(p);
    for (const c of pg.components || []) {
      if (c.type === 'activity' && c.props?.ref && m.files[c.props.ref]) {
        const a = await readJson(c.props.ref);
        c.props = { ...(a.params || {}), template: a.template || c.props.template };
      }
    }
    pages.push(pg);
  }
  return pages;
}

const urls = new Map<string, string>();
export function makeResolver(m: StoredMedia) {
  for (const u of urls.values()) URL.revokeObjectURL(u);
  urls.clear();
  return (ref: string | null | undefined): string | null => {
    if (!ref || !m.files[ref]) return null;
    let u = urls.get(ref);
    if (!u) { u = URL.createObjectURL(m.files[ref]); urls.set(ref, u); }
    return u;
  };
}
