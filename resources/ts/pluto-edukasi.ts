// Tautan ke situs induk Pluto Edukasi (diatur lewat PLUTO_EDUKASI_URL di .env).
export const PLUTO_EDUKASI_URL: string =
  (document.querySelector('meta[name=pluto-edukasi-url]') as HTMLMetaElement | null)?.content || 'https://pluto-edukasi.com';
