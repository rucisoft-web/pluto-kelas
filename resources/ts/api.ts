export class ApiError extends Error {
  status: number;
  data: any;
  constructor(status: number, message: string, data: any) {
    super(message);
    this.status = status;
    this.data = data;
  }
}

function xsrf(): string {
  const m = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/);
  return m ? decodeURIComponent(m[1]) : '';
}

function messageFrom(data: any, status: number): string {
  if (data?.errors) {
    const first = Object.values(data.errors)[0] as string[];
    if (first?.length) return first[0];
  }
  if (data?.message) return data.message;
  if (status === 419) return 'Sesi kedaluwarsa. Muat ulang halaman lalu masuk kembali.';
  if (status === 401) return 'Sesi Anda berakhir. Silakan masuk kembali.';
  if (status === 413) return 'Berkas terlalu besar untuk server.';
  return 'Terjadi kesalahan (' + status + ').';
}

export async function api<T = any>(method: string, url: string, body?: any, extra: Record<string, string> = {}): Promise<T> {
  const headers: Record<string, string> = { ...extra, Accept: 'application/json', 'X-XSRF-TOKEN': xsrf(), 'X-Requested-With': 'XMLHttpRequest' };
  let payload: BodyInit | undefined;
  if (body instanceof FormData) payload = body;
  else if (body !== undefined) {
    headers['Content-Type'] = 'application/json';
    payload = JSON.stringify(body);
  }
  const res = await fetch('/api/' + url.replace(/^\//, ''), { method, headers, body: payload, credentials: 'same-origin' });
  let data: any = null;
  const text = await res.text();
  try { data = text ? JSON.parse(text) : null; } catch { data = { message: text.slice(0, 200) }; }
  if (res.status === 401) {
    window.location.href = '/masuk';
  }
  if (!res.ok) throw new ApiError(res.status, messageFrom(data, res.status), data);
  return data as T;
}

export const get = <T = any>(u: string) => api<T>('GET', u);
export const post = <T = any>(u: string, b?: any, h?: Record<string, string>) => api<T>('POST', u, b ?? {}, h);
export const patch = <T = any>(u: string, b?: any) => api<T>('PATCH', u, b ?? {});
export const put = <T = any>(u: string, b?: any) => api<T>('PUT', u, b ?? {});
export const del = <T = any>(u: string) => api<T>('DELETE', u);

/** Unggah dengan progres (XHR). */
export function upload(url: string, form: FormData, onProgress?: (p: number) => void): Promise<any> {
  return new Promise((resolve, reject) => {
    const xhr = new XMLHttpRequest();
    xhr.open('POST', '/api/' + url);
    xhr.setRequestHeader('Accept', 'application/json');
    xhr.setRequestHeader('X-XSRF-TOKEN', xsrf());
    xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
    xhr.upload.onprogress = (e) => { if (e.lengthComputable && onProgress) onProgress(Math.round((e.loaded / e.total) * 100)); };
    xhr.onload = () => {
      let data: any = null;
      try { data = JSON.parse(xhr.responseText); } catch { data = { message: xhr.responseText.slice(0, 200) }; }
      if (xhr.status >= 200 && xhr.status < 300) resolve(data);
      else reject(new ApiError(xhr.status, messageFrom(data, xhr.status), data));
    };
    xhr.onerror = () => reject(new ApiError(0, 'Koneksi terputus saat mengunggah.', null));
    xhr.send(form);
  });
}
