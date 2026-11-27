import { useRef, useState, type ChangeEvent } from 'react';
import { importForecast, type Forecast } from '../api';

const MAX_BYTES = 1024 * 1024;

interface Props {
  onImported: (data: Forecast, fileName: string) => void;
}

/**
 * Importa um ficheiro no formato da resposta da Open-Meteo (ex.: exemplo.json).
 * O browser só lê e valida o JSON; as regras dos alertas correm no servidor.
 */
export function ImportFile({ onImported }: Props) {
  const input = useRef<HTMLInputElement>(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  async function handle(e: ChangeEvent<HTMLInputElement>) {
    const file = e.target.files?.[0];
    e.target.value = ''; // permite voltar a escolher o mesmo ficheiro
    if (!file) return;

    if (file.size > MAX_BYTES) return setError('O ficheiro é demasiado grande (máximo 1 MB).');

    let payload: unknown;
    try {
      payload = JSON.parse(await file.text());
    } catch {
      return setError(`“${file.name}” não é um JSON válido.`);
    }

    setBusy(true);
    const res = await importForecast(payload);
    setBusy(false);
    if (!res.ok) return setError(res.message);

    setError(null);
    onImported(res.data, file.name);
  }

  return (
    <span className="import">
      <input ref={input} type="file" accept=".json,application/json" hidden onChange={(e) => void handle(e)} />
      <button type="button" className="link" onClick={() => input.current?.click()} disabled={busy}>
        {busy ? 'A importar…' : 'Importar ficheiro JSON'}
      </button>
      {error && (
        <span className="field-error" role="alert">
          {error}
        </span>
      )}
    </span>
  );
}
