import { useState, type FormEvent } from 'react';
import type { Coords } from '../api';
import { parseCoordinate } from '../format';

interface Props {
  initial?: Coords | null;
  reason?: string | null;
  locating: boolean;
  onSubmit: (coords: Coords) => void;
  onUseMyLocation: () => void;
  onCancel?: () => void;
}

export function LocationPicker({ initial, reason, locating, onSubmit, onUseMyLocation, onCancel }: Props) {
  const [lat, setLat] = useState(initial ? String(initial.latitude) : '');
  const [lon, setLon] = useState(initial ? String(initial.longitude) : '');
  const [error, setError] = useState<string | null>(null);

  function submit(e: FormEvent) {
    e.preventDefault();
    const latitude = parseCoordinate(lat, 90);
    const longitude = parseCoordinate(lon, 180);
    if (latitude === null) return setError('A latitude tem de ser um número entre -90 e 90.');
    if (longitude === null) return setError('A longitude tem de ser um número entre -180 e 180.');
    setError(null);
    onSubmit({ latitude, longitude });
  }

  return (
    <section className="card picker" aria-labelledby="picker-title">
      <h2 id="picker-title">Escolher local</h2>
      {reason && <p className="muted">{reason} Indique as coordenadas à mão.</p>}

      <form onSubmit={submit} noValidate>
        <div className="fields">
          <label>
            Latitude
            <input inputMode="decimal" placeholder="ex.: 38,71" value={lat} onChange={(e) => setLat(e.target.value)} required />
          </label>
          <label>
            Longitude
            <input inputMode="decimal" placeholder="ex.: -9,14" value={lon} onChange={(e) => setLon(e.target.value)} required />
          </label>
        </div>
        {error && (
          <p className="field-error" role="alert">
            {error}
          </p>
        )}
        <div className="actions">
          <button type="submit">Ver previsão</button>
          <button type="button" className="secondary" onClick={onUseMyLocation} disabled={locating}>
            {locating ? 'A obter localização…' : 'Usar a minha localização'}
          </button>
          {onCancel && (
            <button type="button" className="link" onClick={onCancel}>
              Cancelar
            </button>
          )}
        </div>
      </form>
    </section>
  );
}
