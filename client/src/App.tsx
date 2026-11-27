import { useCallback, useEffect, useRef, useState } from 'react';
import { getForecast, type Coords, type Forecast } from './api';
import { requestPosition, geoFailureMessage } from './geolocation';
import { formatCoords, formatTimestamp } from './format';
import { LocationPicker } from './components/LocationPicker';
import { AlertList } from './components/AlertList';
import { ForecastTable } from './components/ForecastTable';
import { StatusBanner } from './components/StatusBanner';
import { Attribution } from './components/Attribution';
import { Favorites } from './components/Favorites';

type ForecastState =
  | { status: 'idle' }
  | { status: 'loading' }
  | { status: 'ok'; data: Forecast }
  | { status: 'error'; message: string; httpStatus: number };

interface Place extends Coords {
  label: string;
}

export default function App() {
  const [place, setPlace] = useState<Place | null>(null);
  const [locating, setLocating] = useState(false);
  const [geoProblem, setGeoProblem] = useState<string | null>(null);
  const [pickerOpen, setPickerOpen] = useState(false);
  const [forecast, setForecast] = useState<ForecastState>({ status: 'idle' });
  const requestId = useRef(0);

  const locate = useCallback(async () => {
    setLocating(true);
    const result = await requestPosition();
    setLocating(false);
    if (result.ok) {
      setGeoProblem(null);
      setPickerOpen(false);
      setPlace({ ...result.coords, label: 'A sua localização' });
    } else {
      setGeoProblem(geoFailureMessage[result.reason]);
      setPickerOpen(true);
    }
  }, []);

  const load = useCallback(async (coords: Coords) => {
    const id = ++requestId.current;
    setForecast({ status: 'loading' });
    const result = await getForecast(coords);
    if (id !== requestId.current) return; // chegou uma resposta mais recente entretanto
    setForecast(
      result.ok
        ? { status: 'ok', data: result.data }
        : { status: 'error', message: result.message, httpStatus: result.status },
    );
  }, []);

  // Ao abrir: pede a localização ao browser.
  useEffect(() => {
    void locate();
  }, [locate]);

  useEffect(() => {
    if (place) void load(place);
  }, [place, load]);

  const chooseManual = (coords: Coords) => {
    setPickerOpen(false);
    setPlace({ ...coords, label: 'Coordenadas indicadas' });
  };

  const showPicker = pickerOpen || (!place && !locating);

  return (
    <div className="page">
      <header className="top">
        <div>
          <h1>Alertas meteorológicos</h1>
          <p className="muted">Geada, chuva forte e seca nos próximos dias.</p>
        </div>
        {place && !pickerOpen && (
          <div className="place">
            <span>
              <strong>{place.label}</strong>
              <span className="muted"> · {formatCoords(place.latitude, place.longitude)}</span>
            </span>
            <button type="button" className="link" onClick={() => setPickerOpen(true)}>
              Mudar local
            </button>
          </div>
        )}
      </header>

      <main>
        {locating && !place && <StatusBanner kind="info">A pedir a sua localização ao browser…</StatusBanner>}

        {showPicker && (
          <LocationPicker
            initial={place}
            reason={place ? null : geoProblem}
            locating={locating}
            onSubmit={chooseManual}
            onUseMyLocation={() => void locate()}
            onCancel={place ? () => setPickerOpen(false) : undefined}
          />
        )}

        {place && <ForecastView state={forecast} onRetry={() => void load(place)} />}

        <Favorites
          current={place}
          onOpen={(f) => {
            setPickerOpen(false);
            setPlace({ latitude: f.latitude, longitude: f.longitude, label: f.name });
          }}
        />
      </main>

      <Attribution />
    </div>
  );
}

function ForecastView({ state, onRetry }: { state: ForecastState; onRetry: () => void }) {
  switch (state.status) {
    case 'idle':
      return null;
    case 'loading':
      return <StatusBanner kind="info">A carregar a previsão…</StatusBanner>;
    case 'error':
      return (
        <StatusBanner kind="error" onRetry={onRetry}>
          <strong>{state.httpStatus === 503 ? 'Previsão indisponível de momento.' : 'Não foi possível carregar a previsão.'}</strong>{' '}
          {state.message}
        </StatusBanner>
      );
    case 'ok': {
      const { data } = state;
      return (
        <>
          {data.meta.stale && (
            <StatusBanner kind="warning" onRetry={onRetry}>
              <strong>Dados possivelmente desatualizados.</strong> {data.meta.message} Obtida em{' '}
              {formatTimestamp(data.meta.fetchedAt)}.
            </StatusBanner>
          )}
          <AlertList alerts={data.alerts} />
          <ForecastTable days={data.days} alerts={data.alerts} />
          <p className="muted small">
            Previsão obtida em {formatTimestamp(data.meta.fetchedAt)}
            {data.meta.source === 'cache' && !data.meta.stale ? ' (cache do servidor, renovada a cada hora)' : ''}
            {data.location.timezone ? ` · fuso ${data.location.timezone}` : ''}
          </p>
        </>
      );
    }
  }
}
