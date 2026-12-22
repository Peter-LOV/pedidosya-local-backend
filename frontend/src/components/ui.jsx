import { createContext, useCallback, useContext, useEffect, useRef, useState } from 'react';
import { STATUS } from '../domain.js';

/* ---------- Avisos breves (toasts) ---------- */
const ToastContext = createContext(() => {});

export function ToastProvider({ children }) {
  const [toasts, setToasts] = useState([]);

  const notify = useCallback((text, tone = 'ok') => {
    const id = Math.random().toString(36).slice(2);
    setToasts((list) => [...list, { id, text, tone }]);
    setTimeout(() => setToasts((list) => list.filter((t) => t.id !== id)), 4200);
  }, []);

  return (
    <ToastContext.Provider value={notify}>
      {children}
      <div className="toasts" role="status" aria-live="polite">
        {toasts.map((t) => (
          <div key={t.id} className={`toast toast--${t.tone}`}>{t.text}</div>
        ))}
      </div>
    </ToastContext.Provider>
  );
}

export const useToast = () => useContext(ToastContext);

/* ---------- Estado del pedido ---------- */
export function StatusBadge({ status }) {
  const meta = STATUS[status] ?? { label: status, tone: 'muted' };
  return <span className={`badge badge--${meta.tone}`}>{meta.label}</span>;
}

/* ---------- Carga de datos con recarga periódica ---------- */
export function useResource(loader, deps = [], { every = 0 } = {}) {
  const [state, setState] = useState({ data: null, error: null, loading: true });
  const loaderRef = useRef(loader);
  loaderRef.current = loader;

  const reload = useCallback(async ({ silent = false } = {}) => {
    if (!silent) setState((s) => ({ ...s, loading: true }));
    try {
      const data = await loaderRef.current();
      setState({ data, error: null, loading: false });
    } catch (error) {
      setState((s) => ({ ...s, error, loading: false }));
    }
  }, []);

  useEffect(() => {
    reload();
    if (!every) return undefined;
    const timer = setInterval(() => {
      if (document.visibilityState === 'visible') reload({ silent: true });
    }, every);
    return () => clearInterval(timer);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, deps);

  return { ...state, reload };
}

/* ---------- Panel lateral (detalle de pedido, carrito) ---------- */
export function Drawer({ title, onClose, children, wide = false }) {
  const ref = useRef(null);

  useEffect(() => {
    const onKey = (e) => e.key === 'Escape' && onClose();
    document.addEventListener('keydown', onKey);
    ref.current?.focus();
    return () => document.removeEventListener('keydown', onKey);
  }, [onClose]);

  return (
    <div className="drawer-backdrop" onMouseDown={(e) => e.target === e.currentTarget && onClose()}>
      <aside
        className={`drawer${wide ? ' drawer--wide' : ''}`}
        role="dialog"
        aria-modal="true"
        aria-label={title}
        tabIndex={-1}
        ref={ref}
      >
        <header className="drawer__head">
          <h2>{title}</h2>
          <button type="button" className="btn btn--ghost" onClick={onClose}>Cerrar</button>
        </header>
        <div className="drawer__body">{children}</div>
      </aside>
    </div>
  );
}

export function Empty({ title, children }) {
  return (
    <div className="empty">
      <p className="empty__title">{title}</p>
      {children && <p className="empty__text">{children}</p>}
    </div>
  );
}

export function ErrorNote({ error, onRetry }) {
  if (!error) return null;
  return (
    <div className="note note--error" role="alert">
      <span>{error.message}</span>
      {onRetry && (
        <button type="button" className="btn btn--small" onClick={() => onRetry()}>
          Reintentar
        </button>
      )}
    </div>
  );
}
