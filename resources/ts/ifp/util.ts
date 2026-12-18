export const uuid = (): string => (crypto.randomUUID ? crypto.randomUUID() : 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (c) => {
  const r = (crypto.getRandomValues(new Uint8Array(1))[0] & 15);
  return (c === 'x' ? r : (r & 3) | 8).toString(16);
}));
export const nowIso = () => {
  const d = new Date();
  const off = -d.getTimezoneOffset();
  const z = (n: number) => String(Math.floor(Math.abs(n))).padStart(2, '0');
  return d.getFullYear() + '-' + z(d.getMonth() + 1) + '-' + z(d.getDate()) + 'T' + z(d.getHours()) + ':' + z(d.getMinutes()) + ':' + z(d.getSeconds()) + (off >= 0 ? '+' : '-') + z(off / 60) + ':' + z(off % 60);
};
export const today = () => nowIso().slice(0, 10);
export const tz = () => Intl.DateTimeFormat().resolvedOptions().timeZone || 'Asia/Jakarta';

/** PIN lokal: PBKDF2-SHA256 dengan garam acak; PIN tidak pernah dikirim ke server. */
export async function hashPin(pin: string, salt?: string): Promise<{ hash: string; salt: string }> {
  const s = salt || Array.from(crypto.getRandomValues(new Uint8Array(16))).map((b) => b.toString(16).padStart(2, '0')).join('');
  const key = await crypto.subtle.importKey('raw', new TextEncoder().encode(pin), 'PBKDF2', false, ['deriveBits']);
  const bits = await crypto.subtle.deriveBits({ name: 'PBKDF2', salt: new TextEncoder().encode(s), iterations: 120000, hash: 'SHA-256' }, key, 256);
  return { hash: Array.from(new Uint8Array(bits)).map((b) => b.toString(16).padStart(2, '0')).join(''), salt: s };
}
export async function sha256Hex(buf: ArrayBuffer): Promise<string> {
  const h = await crypto.subtle.digest('SHA-256', buf);
  return Array.from(new Uint8Array(h)).map((b) => b.toString(16).padStart(2, '0')).join('');
}
export function fmtTime(s?: string | null) { return s ? new Date(s).toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' }) : ''; }
export function fmtDate(s?: string | null, time = false) {
  if (!s) return '-';
  const d = new Date(s);
  return d.toLocaleDateString('id-ID', { weekday: 'short', day: 'numeric', month: 'short' }) + (time ? ' ' + fmtTime(s) : '');
}
export function fmtSize(b?: number) {
  const n = Number(b || 0);
  if (n > 1073741824) return (n / 1073741824).toFixed(1).replace('.', ',') + ' GB';
  if (n > 1048576) return (n / 1048576).toFixed(1).replace('.', ',') + ' MB';
  return Math.round(n / 1024) + ' KB';
}
export function since(s?: string | null) {
  if (!s) return 'belum pernah';
  const m = Math.round((Date.now() - new Date(s).getTime()) / 60000);
  if (m < 1) return 'baru saja';
  if (m < 60) return m + ' menit lalu';
  if (m < 1440) return Math.round(m / 60) + ' jam lalu';
  return Math.round(m / 1440) + ' hari lalu';
}
