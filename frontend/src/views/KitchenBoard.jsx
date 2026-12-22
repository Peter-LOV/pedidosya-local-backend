import { useEffect, useState } from 'react';
import { api } from '../api.js';
import { Drawer, ErrorNote, useResource } from '../components/ui.jsx';
import { OrderDetail, Ticket } from '../components/orders.jsx';

/**
 * Tablero de comandas. Cada columna es un estado; cada pedido, un ticket.
 * Se recarga cada 5 s (los pedidos nuevos llegan cuando el cliente paga).
 */
export function Board({ title, columns, role, intro }) {
  const [open, setOpen] = useState(null);
  const now = useClock();
  const { data, error, loading, reload } = useResource(
    () => api.get('/orders?per_page=50&with_items=1'),
    [],
    { every: 5_000 },
  );

  const orders = data?.data ?? [];
  const refresh = () => reload({ silent: true });

  return (
    <section className="board-page">
      <div className="section-head">
        <div>
          <h1 className="page-title">{title}</h1>
          <p className="muted">{intro}</p>
        </div>
        <span className="muted live">{loading && !data ? 'Cargando…' : 'Se actualiza cada 5 segundos'}</span>
      </div>
      <ErrorNote error={error} onRetry={reload} />

      <div className="board" style={{ '--cols': columns.length }}>
        {columns.map((col) => {
          const list = orders.filter((o) => o.status === col.status);
          return (
            <section key={col.status} className={`rail rail--${col.status}`} aria-label={col.label}>
              <header className="rail__head">
                <h2>{col.label}</h2>
                <span className="rail__count">{list.length}</span>
              </header>
              <div className="rail__body">
                {list.length === 0 ? (
                  <p className="rail__empty">{col.empty}</p>
                ) : (
                  list.map((o) => (
                    <Ticket key={o.id} order={o} now={now} role={role} onOpen={setOpen} onChanged={refresh} />
                  ))
                )}
              </div>
            </section>
          );
        })}
      </div>

      {open && (
        <Drawer title="Detalle del pedido" onClose={() => setOpen(null)}>
          <OrderDetail orderId={open} onChanged={refresh} />
        </Drawer>
      )}
    </section>
  );
}

/** Reloj que avanza cada 30 s para refrescar "hace X min" sin pedir datos */
function useClock() {
  const [now, setNow] = useState(Date.now());
  useEffect(() => {
    const t = setInterval(() => setNow(Date.now()), 30_000);
    return () => clearInterval(t);
  }, []);
  return now;
}

export default function KitchenBoard({ role }) {
  return (
    <Board
      role={role}
      title="Comandas"
      intro="Los pedidos entran aquí cuando el cliente paga. Acepta, prepara y márcalos listos para el repartidor."
      columns={[
        { status: 'pagado', label: 'Por aceptar', empty: 'Sin pedidos nuevos.' },
        { status: 'confirmado', label: 'Aceptados', empty: 'Nada en espera de cocina.' },
        { status: 'en_preparacion', label: 'En preparación', empty: 'Los fogones están libres.' },
      ]}
    />
  );
}
