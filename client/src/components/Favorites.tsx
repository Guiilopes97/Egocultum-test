import { useEffect, useState, type FormEvent } from 'react';
import { deleteFavorite, listFavorites, saveFavorite, type Coords, type Favorite } from '../api';
import { formatCoords } from '../format';

interface Props {
  current: Coords | null;
  onOpen: (favorite: Favorite) => void;
}

/** Locais favoritos guardados no servidor (SQLite). Uma falha aqui nunca bloqueia a previsão. */
export function Favorites({ current, onOpen }: Props) {
  const [items, setItems] = useState<Favorite[] | null>(null);
  const [name, setName] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    void listFavorites().then((res) => {
      if (res.ok) setItems(res.data);
      else setError(`Não foi possível carregar os favoritos. ${res.message}`);
    });
  }, []);

  async function save(e: FormEvent) {
    e.preventDefault();
    if (!current) return;
    setBusy(true);
    const res = await saveFavorite(name, current);
    setBusy(false);
    if (!res.ok) return setError(res.message);
    setError(null);
    setName('');
    setItems((prev) =>
      [...(prev ?? []).filter((f) => f.id !== res.data.id), res.data].sort((a, b) => a.name.localeCompare(b.name, 'pt')),
    );
  }

  async function remove(fav: Favorite) {
    const res = await deleteFavorite(fav.id);
    if (!res.ok && res.status !== 404) return setError(res.message);
    setError(null);
    setItems((prev) => (prev ?? []).filter((f) => f.id !== fav.id));
  }

  return (
    <section className="card" aria-labelledby="fav-title">
      <h2 id="fav-title">Locais favoritos</h2>

      {items === null && !error && <p className="muted">A carregar…</p>}
      {items?.length === 0 && <p className="muted">Ainda não guardou nenhum local.</p>}
      {items && items.length > 0 && (
        <ul className="favorites">
          {items.map((f) => (
            <li key={f.id}>
              <button type="button" className="fav-open" onClick={() => onOpen(f)}>
                <strong>{f.name}</strong> <span className="muted">· {formatCoords(f.latitude, f.longitude)}</span>
              </button>
              <button type="button" className="link" onClick={() => void remove(f)} aria-label={`Apagar ${f.name}`}>
                Apagar
              </button>
            </li>
          ))}
        </ul>
      )}

      {current && (
        <form className="fav-form" onSubmit={save}>
          <input
            aria-label="Nome do local"
            placeholder="Nome para este local, ex.: Casa"
            maxLength={80}
            value={name}
            onChange={(e) => setName(e.target.value)}
          />
          <button type="submit" className="secondary" disabled={busy || name.trim() === ''}>
            Guardar este local
          </button>
        </form>
      )}

      {error && (
        <p className="field-error" role="alert">
          {error}
        </p>
      )}
    </section>
  );
}
