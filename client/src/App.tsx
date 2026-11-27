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
import { ImportFile } from './components/ImportFile';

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
  // Nome do ficheiro importado, enquanto se mostram os dados dele em vez da previsão do local.
  const [imported, setImported] = useState<string | null>(null);
  const requestId = useRef(0);

  // Escolher um local sai sempre do modo "ficheiro importado".
  const goTo = useCallback((next: Place) => {
    setImported(null);
    setPickerOpen(false);
    setPlace(next);
  }, []);

  const locate = useCallback(async () => {
    setLocating(true);
    const result = await requestPosition();
    setLocating(false);
    if (result.ok) {
      setGeoProblem(null);
      goTo({ ...result.coords, label: 'A sua localização' });
    } else {
      setGeoProblem(geoFailureMessage[result.reason]);
      setPickerOpen(true);
    }
  }, [goTo]);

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

  const showImported = (data: Forecast, fileName: string) => {
    requestId.current++; // descarta uma previsão que ainda esteja a carregar
    setPickerOpen(false);
    setImported(fileName);
    setForecast({ status: 'ok', data });
  };

  const backToForecast = () => {
    setImported(null);
    if (place) void load(place);
  };

  const showPicker = pickerOpen || (!place && !locating && !imported);

  return (
    <div className="page">
      <header className="top">
        <div>
          <h1>Alertas meteorológicos</h1>
          <p className="muted">Geada, chuva forte e seca nos próximos dias.</p>
        </div>
        <div className="place">
          {imported && !pickerOpen ? (
            <>
              <span>
                <strong>Ficheiro importado</strong>
                <span className="muted"> · {imported}</span>
              </span>
              <button type="button" className="link" onClick={backToForecast}>
                {place ? 'Voltar à previsão' : 'Escolher local'}
              </button>
            </>
          ) : (
            place &&
            !pickerOpen && (
              <>
                <span>
                  <strong>{place.label}</strong>
                  <span className="muted"> · {formatCoords(place.latitude, place.longitude)}</span>
                </span>
                <button type="button" className="link" onClick={() => setPickerOpen(true)}>
                  Mudar local
                </button>
              </>
            )
          )}
          <ImportFile onImported={showImported} />
        </div>
      </header>

      <main>
        {locating && !place && !imported && (
          <StatusBanner kind="info">A pedir a sua localização ao browser…</StatusBanner>
        )}

        {showPicker && (
          <LocationPicker
            initial={place}
            reason={place ? null : geoProblem}
            locating={locating}
            onSubmit={(coords) => goTo({ ...coords, label: 'Coordenadas indicadas' })}
            onUseMyLocation={() => void locate()}
            onCancel={place || imported ? () => setPickerOpen(false) : undefined}
          />
        )}

        {(place || imported) && (
          <ForecastView
            state={forecast}
            importedFrom={imported}
            onRetry={() => {
              if (place) void load(place);
            }}
          />
        )}

        <Favorites
          current={imported ? null : place}
          onOpen={(f) => goTo({ latitude: f.latitude, longitude: f.longitude, label: f.name })}
        />
      </main>

      <Attribution />
    </div>
  );
}

interface ForecastViewProps {
  state: ForecastState;
  importedFrom: string | null;
  onRetry: () => void;
}

function ForecastView({ state, importedFrom, onRetry }: ForecastViewProps) {
  switch (state.status) {
    case 'idle':
      return null;
    case 'loading':
      return <StatusBanner kind="info">A carregar a previsão…</StatusBanner>;
    case 'error':
      return (
        <StatusBanner kind="error" onRetry={onRetry}>
          <strong>
            {state.httpStatus === 503 ? 'Previsão indisponível de momento.' : 'Não foi possível carregar a previsão.'}
          </strong>{' '}
          {state.message}
        </StatusBanner>
      );
    case 'ok': {
      const { data } = state;
      const { latitude, longitude, timezone } = data.location;
      const fileCoords =
        latitude !== null && longitude !== null ? ` Coordenadas no ficheiro: ${formatCoords(latitude, longitude)}.` : '';
      return (
        <>
          {importedFrom && (
            <StatusBanner kind="info">
              <strong>Dados do ficheiro “{importedFrom}”</strong>, não da previsão em direto. Os alertas foram
              calculados pelo servidor com as mesmas regras.{fileCoords}
            </StatusBanner>
          )}
          {data.meta.stale && data.meta.fetchedAt && (
            <StatusBanner kind="warning" onRetry={onRetry}>
              <strong>Dados possivelmente desatualizados.</strong> {data.meta.message} Obtida em{' '}
              {formatTimestamp(data.meta.fetchedAt)}.
            </StatusBanner>
          )}
          <AlertList alerts={data.alerts} />
          <ForecastTable days={data.days} alerts={data.alerts} />
          <p className="muted small">
            {data.meta.fetchedAt
              ? `Previsão obtida em ${formatTimestamp(data.meta.fetchedAt)}`
              : `Ficheiro importado: ${importedFrom ?? ''}`}
            {data.meta.source === 'cache' && !data.meta.stale ? ' (cache do servidor, renovada a cada hora)' : ''}
            {timezone ? ` · fuso ${timezone}` : ''}
          </p>
        </>
      );
    }
  }
}
