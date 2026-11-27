import type { Alert, AlertType } from '../api';
import { formatNumber, formatShortDay } from '../format';

export const alertLabel: Record<AlertType, string> = {
  geada: 'Geada',
  chuva_forte: 'Chuva forte',
  seca: 'Seca',
};

export const alertIcon: Record<AlertType, string> = {
  geada: '❄️',
  chuva_forte: '🌧️',
  seca: '☀️',
};

function detail(a: Alert): string {
  switch (a.type) {
    case 'geada':
      return `${formatShortDay(a.start)} · mínima de ${formatNumber(a.value, '°C')}`;
    case 'chuva_forte':
      return `${formatShortDay(a.start)} · ${formatNumber(a.value, 'mm')} de precipitação`;
    case 'seca':
      return `${formatShortDay(a.start)} a ${formatShortDay(a.end)} · ${a.days} dias seguidos com menos de 1 mm`;
  }
}

export function AlertList({ alerts }: { alerts: Alert[] }) {
  return (
    <section className="card" aria-labelledby="alerts-title">
      <h2 id="alerts-title">
        Alertas <span className="count">{alerts.length}</span>
      </h2>
      {alerts.length === 0 ? (
        <p className="muted">Sem alertas para os próximos dias.</p>
      ) : (
        <ul className="alerts">
          {alerts.map((a) => (
            <li key={`${a.type}-${a.start}`} className={`alert alert-${a.type}`}>
              <span className="alert-icon" aria-hidden="true">
                {alertIcon[a.type]}
              </span>
              <span>
                <strong>{alertLabel[a.type]}</strong>
                <span className="alert-detail">{detail(a)}</span>
              </span>
            </li>
          ))}
        </ul>
      )}
    </section>
  );
}
