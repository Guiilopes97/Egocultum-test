import type { Coords } from './api';

export type GeoFailure = 'unsupported' | 'denied' | 'unavailable' | 'timeout';

export const geoFailureMessage: Record<GeoFailure, string> = {
  unsupported: 'Este browser não permite obter a localização.',
  denied: 'Não autorizou o acesso à localização.',
  unavailable: 'O browser não conseguiu determinar a localização.',
  timeout: 'A localização demorou demasiado a chegar.',
};

/** Pede a posição ao browser. Nunca rejeita: devolve as coordenadas ou o motivo da falha. */
export function requestPosition(): Promise<{ ok: true; coords: Coords } | { ok: false; reason: GeoFailure }> {
  if (!('geolocation' in navigator)) {
    return Promise.resolve({ ok: false, reason: 'unsupported' });
  }

  return new Promise((resolve) => {
    navigator.geolocation.getCurrentPosition(
      (pos) => resolve({ ok: true, coords: { latitude: pos.coords.latitude, longitude: pos.coords.longitude } }),
      (err) => {
        const reason: GeoFailure =
          err.code === err.PERMISSION_DENIED ? 'denied' : err.code === err.TIMEOUT ? 'timeout' : 'unavailable';
        resolve({ ok: false, reason });
      },
      { enableHighAccuracy: false, timeout: 10_000, maximumAge: 10 * 60_000 },
    );
  });
}
