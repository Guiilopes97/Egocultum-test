// As datas da Open-Meteo ("2026-12-01") já estão no fuso do local pedido:
// formatamos em UTC ao meio-dia para o fuso do browser não mudar o dia.
const dayFmt = new Intl.DateTimeFormat('pt-PT', { weekday: 'short', day: 'numeric', month: 'short', timeZone: 'UTC' });
const shortFmt = new Intl.DateTimeFormat('pt-PT', { day: 'numeric', month: 'short', timeZone: 'UTC' });
const timeFmt = new Intl.DateTimeFormat('pt-PT', { dateStyle: 'short', timeStyle: 'short' });

const asDate = (iso: string) => new Date(`${iso}T12:00:00Z`);

export const formatDay = (iso: string) => dayFmt.format(asDate(iso));
export const formatShortDay = (iso: string) => shortFmt.format(asDate(iso));
export const formatTimestamp = (iso: string) => timeFmt.format(new Date(iso));

export function formatNumber(value: number | null, unit: string, digits = 1): string {
  if (value === null || !Number.isFinite(value)) return '—';
  return `${value.toLocaleString('pt-PT', { minimumFractionDigits: digits, maximumFractionDigits: digits })} ${unit}`;
}

export const formatCoords = (lat: number, lon: number) =>
  `${lat.toLocaleString('pt-PT', { maximumFractionDigits: 4 })}, ${lon.toLocaleString('pt-PT', { maximumFractionDigits: 4 })}`;

/** Aceita "38,71" ou "38.71"; devolve null se não for um número dentro do limite. */
export function parseCoordinate(input: string, limit: number): number | null {
  const normalized = input.trim().replace(',', '.');
  if (normalized === '' || !/^[-+]?\d+(\.\d+)?$/.test(normalized)) return null;
  const n = Number(normalized);
  return Number.isFinite(n) && Math.abs(n) <= limit ? n : null;
}
