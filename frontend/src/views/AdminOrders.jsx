import { useState } from 'react';
import { api } from '../api.js';
import { STATUS, formatDateTime, formatMoney } from '../domain.js';
import { Drawer, Empty, ErrorNote, StatusBadge, useResource } from '../components/ui.jsx';
import { OrderDetail } from '../components/orders.jsx';

export default function AdminOrders() {
  const [status, setStatus] = useState('');
  const [page, setPage] = useState(1);
  const [open, setOpen] = useState(null);

  const { data, error, loading, reload } = useResource(
    () => api.get(`/orders?per_page=20&page=${page}${status ? `&status=${status}` : ''}`),
    [status, page],
    { every: 15_000 },
  );
  const orders = data?.data ?? [];
  const meta = data?.meta;

  return (
    <section>
      <div className="section-head">
        <h1 className="page-title">Pedidos</h1>
        <label className="field field--inline">
          <span>Estado</span>
          <select value={status} onChange={(e) => { setStatus(e.target.value); setPage(1); }}>
            <option value="">Todos</option>
            {Object.entries(STATUS).map(([value, s]) => <option key={value} value={value}>{s.label}</option>)}
          </select>
        </label>
      </div>
      <ErrorNote error={error} onRetry={reload} />
      {loading && !data && <p className="loading">Cargando pedidos…</p>}
      {data && orders.length === 0 && <Empty title="No hay pedidos con este estado" />}

      {orders.length > 0 && (
        <div className="table-wrap">
          <table className="grid-table">
            <thead>
              <tr>
                <th>Pedido</th><th>Cliente</th><th>Fecha</th><th>Productos</th><th>Estado</th><th className="num">Total</th>
              </tr>
            </thead>
            <tbody>
              {orders.map((o) => (
                <tr key={o.id} onClick={() => setOpen(o.id)} className="is-clickable">
                  <td>
                    <button type="button" className="link" onClick={(e) => { e.stopPropagation(); setOpen(o.id); }}>
                      {o.code}
                    </button>
                  </td>
                  <td>{o.customer?.name}</td>
                  <td>{formatDateTime(o.created_at)}</td>
                  <td>{o.items_count}</td>
                  <td><StatusBadge status={o.status} /></td>
                  <td className="num">{formatMoney(o.total)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}

      {meta && meta.last_page > 1 && (
        <nav className="pager" aria-label="Páginas">
          <button type="button" className="btn btn--small" disabled={page <= 1} onClick={() => setPage(page - 1)}>Anterior</button>
          <span className="muted">Página {meta.current_page} de {meta.last_page}</span>
          <button type="button" className="btn btn--small" disabled={page >= meta.last_page} onClick={() => setPage(page + 1)}>Siguiente</button>
        </nav>
      )}

      {open && (
        <Drawer title="Detalle del pedido" onClose={() => setOpen(null)}>
          <OrderDetail orderId={open} onChanged={() => reload({ silent: true })} />
        </Drawer>
      )}
    </section>
  );
}
