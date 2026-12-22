import { useState } from 'react';
import { api } from '../api.js';
import { formatDateTime, formatMoney } from '../domain.js';
import { Drawer, Empty, ErrorNote, StatusBadge, useResource } from '../components/ui.jsx';
import { OrderDetail } from '../components/orders.jsx';

/** Pedidos del cliente. Se actualiza solo cada 10 s para ver el avance. */
export default function MyOrders({ goTo }) {
  const [open, setOpen] = useState(null);
  const { data, error, loading, reload } = useResource(
    () => api.get('/orders?per_page=30'),
    [],
    { every: 10_000 },
  );
  const orders = data?.data ?? [];

  return (
    <section>
      <h1 className="page-title">Mis pedidos</h1>
      <ErrorNote error={error} onRetry={reload} />
      {loading && !data && <p className="loading">Cargando pedidos…</p>}

      {data && orders.length === 0 && (
        <Empty title="Todavía no tienes pedidos">
          <button type="button" className="btn btn--small" onClick={() => goTo('menu')}>Ver el menú</button>
        </Empty>
      )}

      <ul className="order-list">
        {orders.map((o) => (
          <li key={o.id}>
            <button type="button" className="order-row" onClick={() => setOpen(o.id)}>
              <span className="order-row__code">{o.code}</span>
              <span className="order-row__when">{formatDateTime(o.created_at)}</span>
              <span className="order-row__items">{o.items_count} {o.items_count === 1 ? 'producto' : 'productos'}</span>
              <StatusBadge status={o.status} />
              <span className="order-row__total">{formatMoney(o.total)}</span>
            </button>
          </li>
        ))}
      </ul>

      {open && (
        <Drawer title="Detalle del pedido" onClose={() => setOpen(null)}>
          <OrderDetail orderId={open} onChanged={() => reload({ silent: true })} />
        </Drawer>
      )}
    </section>
  );
}
