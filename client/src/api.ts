// Cliente da API do nosso servidor. O browser nunca fala com a Open-Meteo.

export type AlertType = 'geada' | 'chuva_forte' | 'seca';

export interface Alert {
  type: AlertType;
  start: string;
  end: string;
  value: number | null;
  days: number;
  message: string;
}

export interface Day {
  date: string;
  min: number | null;
  max: number | null;
  precipitation: number | null;
}

export interface Forecast {
  location: { latitude: number | null; longitude: number | null; timezone: string | null; elevation: number | null };
  days: Day[];
  alerts: Alert[];
  meta: {
    source: 'cache' | 'open-meteo' | 'import';
    stale: boolean;
    fetchedAt: string | null; // null quando os dados vêm de um ficheiro importado
    expiresAt: string | null;
    message: string | null;
    upstreamError: string | null;
  };
}

export interface Coords {
  latitude: number;
  longitude: number;
}

export type Result<T> = { ok: true; data: T } | { ok: false; status: number; message: string };

/** Erro lido do corpo JSON, ou uma explicação quando nem isso há (servidor em baixo, proxy, etc.). */
async function request<T>(url: string, init?: RequestInit): Promise<Result<T>> {
  let res: Response;
  try {
    res = await fetch(url, { ...init, headers: { Accept: 'application/json', ...init?.headers } });
  } catch {
    return { ok: false, status: 0, message: 'Não foi possível contactar o servidor da app. Verifique a ligação à Internet.' };
  }

  if (res.status === 204) {
    return { ok: true, data: undefined as T };
  }

  let body: unknown = null;
  try {
    body = await res.json();
  } catch {
    // corpo vazio ou não-JSON
  }

  if (res.ok && body !== null) {
    return { ok: true, data: body as T };
  }

  const message =
    body && typeof body === 'object' && 'message' in body && typeof body.message === 'string'
      ? body.message
      : `O servidor respondeu com um erro (HTTP ${res.status}).`;
  return { ok: false, status: res.status, message };
}

export interface Favorite extends Coords {
  id: number;
  name: string;
}

export async function listFavorites(): Promise<Result<Favorite[]>> {
  const res = await request<{ favorites: Favorite[] }>('/api/favorites');
  return res.ok ? { ok: true, data: res.data.favorites } : res;
}

export function saveFavorite(name: string, { latitude, longitude }: Coords): Promise<Result<Favorite>> {
  return request<Favorite>('/api/favorites', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ name, latitude, longitude }),
  });
}

export function deleteFavorite(id: number): Promise<Result<void>> {
  return request<void>(`/api/favorites/${id}`, { method: 'DELETE' });
}

/** Envia uma resposta da Open-Meteo (ex.: exemplo.json) para o servidor aplicar as regras. */
export function importForecast(payload: unknown): Promise<Result<Forecast>> {
  return request<Forecast>('/api/alerts', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(payload),
  });
}

export function getForecast({ latitude, longitude }: Coords): Promise<Result<Forecast>> {
  const q = new URLSearchParams({ lat: String(latitude), lon: String(longitude) });
  return request<Forecast>(`/api/forecast?${q}`);
}
