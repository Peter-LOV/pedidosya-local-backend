import { api } from '../api.js';
import { STATUS, elapsed } from '../domain.js';
import { Empty, ErrorNote, useResource, useToast } from '../components/ui.jsx';

/** Avisos que genera el worker de colas cuando cambia el estado de un pedido */
export default function Notifications() {
  const notify = useToast();
  const { data, error, loading, reload } = useResource(() => api.get('/notifications'), [], { every: 15_000 });
  const items = data?.data ?? [];

  async function readAll() {
    await api.patch('/notifications/read-all');
    notify('Avisos marcados como leídos');
    reload({ silent: true });
  }

  async function read(id) {
    await api.patch(`/notifications/${id}/read`);
    reload({ silent: true });
  }

  return (
    <section className="narrow">
      <div className="section-head">
        <h1 className="page-title">Avisos</h1>
        {data?.unread_count > 0 && (
          <button type="button" className="btn btn--small" onClick={readAll}>
            Marcar {data.unread_count} como leídos
          </button>
        )}
      </div>
      <ErrorNote error={error} onRetry={reload} />
      {loading && !data && <p className="loading">Cargando avisos…</p>}
      {data && items.length === 0 && (
        <Empty title="Sin avisos por ahora">Aquí verás cada cambio de estado de tus pedidos.</Empty>
      )}

      <ul className="feed">
        {items.map((n) => (
          <li key={n.id} className={`feed__item${n.read_at ? '' : ' is-unread'}`}>
            <span className={`feed__mark badge badge--${STATUS[n.data.to]?.tone ?? 'muted'}`}>
              {n.data.code}
            </span>
            <div className="feed__text">
              <p>{n.data.message}</p>
              <span className="muted">{elapsed(n.created_at)}</span>
            </div>
            {!n.read_at && (
              <button type="button" className="btn btn--ghost btn--small" onClick={() => read(n.id)}>Leído</button>
            )}
          </li>
        ))}
      </ul>
    </section>
  );
}
