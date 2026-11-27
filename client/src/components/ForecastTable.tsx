import type { Alert, AlertType, Day } from '../api';
import { formatDay, formatNumber } from '../format';
import { alertIcon, alertLabel } from './AlertList';

/** Que alertas cobrem cada dia (a seca cobre todos os dias do período). */
function alertsByDay(alerts: Alert[]): Map<string, AlertType[]> {
  const map = new Map<string, AlertType[]>();
  const isoDate = /^\d{4}-\d{2}-\d{2}$/;
  for (const a of alerts) {
    if (!isoDate.test(a.start) || !isoDate.test(a.end)) continue;
    // Limite de segurança: a previsão nunca passa de 16 dias.
    for (let d = a.start, n = 0; d <= a.end && n < 31; d = nextDay(d), n++) {
      map.set(d, [...(map.get(d) ?? []), a.type]);
    }
  }
  return map;
}

function nextDay(iso: string): string {
  const date = new Date(`${iso}T00:00:00Z`);
  date.setUTCDate(date.getUTCDate() + 1);
  return date.toISOString().slice(0, 10);
}

export function ForecastTable({ days, alerts }: { days: Day[]; alerts: Alert[] }) {
  const flagged = alertsByDay(alerts);

  if (days.length === 0) {
    return (
      <section className="card">
        <p className="muted">A previsão veio sem dias.</p>
      </section>
    );
  }

  return (
    <section className="card" aria-labelledby="forecast-title">
      <h2 id="forecast-title">Próximos {days.length} dias</h2>
      <div className="table-wrap">
        <table>
          <thead>
            <tr>
              <th scope="col">Dia</th>
              <th scope="col">Mín.</th>
              <th scope="col">Máx.</th>
              <th scope="col">Precipitação</th>
              <th scope="col">
                <span className="sr-only">Alertas</span>
              </th>
            </tr>
          </thead>
          <tbody>
            {days.map((d) => {
              const types = flagged.get(d.date) ?? [];
              return (
                <tr key={d.date} className={types.length ? 'flagged' : undefined}>
                  <th scope="row">{formatDay(d.date)}</th>
                  <td className={d.min !== null && d.min <= 0 ? 'cold' : undefined}>{formatNumber(d.min, '°C')}</td>
                  <td>{formatNumber(d.max, '°C')}</td>
                  <td>{formatNumber(d.precipitation, 'mm')}</td>
                  <td className="badges">
                    {types.map((t) => (
                      <span key={t} title={alertLabel[t]} aria-label={alertLabel[t]}>
                        {alertIcon[t]}
                      </span>
                    ))}
                  </td>
                </tr>
              );
            })}
          </tbody>
        </table>
      </div>
      <p className="muted small">“—” indica um valor que a Open-Meteo não forneceu.</p>
    </section>
  );
}
