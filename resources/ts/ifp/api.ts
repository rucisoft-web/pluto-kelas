/** Klien API v1 untuk IFP: Bearer token guru + X-Device-Id. Respons berbentuk { data, meta, errors }. */
export class V1Error extends Error {
  status: number; code: string; body: any;
  constructor(status: number, code: string, message: string, body: any) { super(message); this.status = status; this.code = code; this.body = body; }
}
export interface V1Ctx { token?: string; deviceId?: string }

export async function v1<T = any>(method: string, path: string, body: any, ctx: V1Ctx = {}, timeoutMs = 30000): Promise<{ data: T; meta: any; status: number }> {
  const ctrl = new AbortController();
  const t = setTimeout(() => ctrl.abort(), timeoutMs);
  const headers: Record<string, string> = { Accept: 'application/json' };
  if (body !== undefined) headers['Content-Type'] = 'application/json';
  if (ctx.token) headers.Authorization = 'Bearer ' + ctx.token;
  if (ctx.deviceId) headers['X-Device-Id'] = ctx.deviceId;
  let res: Response;
  try {
    res = await fetch('/api/v1/' + path.replace(/^\//, ''), { method, headers, body: body !== undefined ? JSON.stringify(body) : undefined, signal: ctrl.signal, cache: 'no-store' });
  } catch {
    throw new V1Error(0, 'OFFLINE', 'Tidak dapat terhubung ke server. Data tetap aman di IFP.', null);
  } finally { clearTimeout(t); }
  let j: any = null;
  try { j = await res.json(); } catch { j = null; }
  if (!res.ok) {
    const e = j?.errors?.[0];
    throw new V1Error(res.status, e?.code || 'HTTP_' + res.status, e?.message || j?.message || 'Server menolak permintaan (' + res.status + ').', j);
  }
  return { data: j?.data as T, meta: j?.meta || {}, status: res.status };
}

/** Unduh berkas biner dengan progres. */
export async function download(url: string, ctx: V1Ctx, onProgress?: (p: number) => void): Promise<{ blob: Blob; sha: string | null }> {
  const res = await fetch(url, { headers: { Authorization: 'Bearer ' + ctx.token, 'X-Device-Id': ctx.deviceId || '' }, cache: 'no-store' });
  if (!res.ok) {
    let msg = 'Gagal mengunduh (' + res.status + ').';
    try { msg = (await res.json()).errors?.[0]?.message || msg; } catch { /* biner */ }
    throw new V1Error(res.status, 'UNDUH_GAGAL', msg, null);
  }
  const total = Number(res.headers.get('Content-Length') || 0);
  const sha = res.headers.get('X-Content-SHA256');
  if (!res.body || !total || !onProgress) return { blob: await res.blob(), sha };
  const reader = res.body.getReader();
  const chunks: BlobPart[] = [];
  let got = 0;
  for (;;) {
    const { done, value } = await reader.read();
    if (done) break;
    chunks.push(value as BlobPart); got += value!.length;
    onProgress(Math.round((got / total) * 100));
  }
  return { blob: new Blob(chunks, { type: 'application/zip' }), sha };
}
