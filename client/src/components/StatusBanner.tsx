import type { ReactNode } from 'react';

interface Props {
  kind: 'warning' | 'error' | 'info';
  children: ReactNode;
  onRetry?: () => void;
}

export function StatusBanner({ kind, children, onRetry }: Props) {
  return (
    <div className={`banner banner-${kind}`} role={kind === 'error' ? 'alert' : 'status'}>
      <div>{children}</div>
      {onRetry && (
        <button type="button" className="secondary" onClick={onRetry}>
          Tentar de novo
        </button>
      )}
    </div>
  );
}
