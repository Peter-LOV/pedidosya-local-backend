import { api } from '../api.js';
import { STATUS, formatMoney } from '../domain.js';
import { ErrorNote, useResource } from '../components/ui.jsx';

const weekday = new Intl.DateTimeFormat('es-EC', { weekday: 'short', day: 'numeric' });
const METHOD = { tarjeta: 'Tarjeta', transferencia: 'Transferencia', efectivo: 'Efectivo' };

/** Métricas del negocio (calculadas en PostgreSQL y cacheadas en Redis) */
export default function AdminDashboard() {
  const { data, error, loading, reload } = useResource(() => api.get('/dashboard'), [], { every: 30_000 });
  const d = data?.data;

  if (loading && !d) return <p className="loading">Calculando métricas…</p>;
  if (!d) return <ErrorNote error={error} onRetry={reload} />;

  const days = d.last_7_days ?? [];
  const peak = Math.max(1, ...days.map((x) => Number(x.revenue)));
  const times = d.times_last_7_days ?? {};
  const byStatus = Object.entries(d.today_by_status ?? {});

  return (
    <section className="dash">
      <div className="section-head">
        <h1 className="page-title">Resumen de hoy</h1>
        <button type="button" className="btn btn--small" onClick={() => reload()}>Actualizar</button>
      </div>

      <div className="dash__lead">
        <div className="dash__revenue">
          <span className="dash__figure">{formatMoney(d.today.revenue)}</span>
          <span className="muted">vendidos hoy en {d.today.orders} {d.today.orders === 1 ? 'pedido' : 'pedidos'}</span>
        </div>
        <dl className="facts">
          <div><dt>Ticket promedio</dt><dd>{formatMoney(d.today.avg_ticket)}</dd></div>
          <div><dt>Esperando pago</dt><dd>{d.today.awaiting_payment}</dd></div>
          <div><dt>Cancelados</dt><dd>{d.today.cancelled}</dd></div>
        </dl>
      </div>

      {byStatus.length > 0 && (
        <div className="dash__status">
          {byStatus.map(([status, total]) => (
            <span key={status} className={`badge badge--${STATUS[status]?.tone ?? 'muted'}`}>
              {STATUS[status]?.label ?? status}: {total}
            </span>
          ))}
        </div>
      )}

      <div className="dash__grid">
        <section className="panel">
          <h2>Ventas de los últimos 7 días</h2>
          <ul className="bars">
            {days.map((day) => (
              <li key={day.day}>
                <span className="bars__day">{weekday.format(new Date(`${day.day}T12:00:00`))}</span>
                <span className="bars__track">
                  <span className="bars__fill" style={{ width: `${(Number(day.revenue) / peak) * 100}%` }} />
                </span>
                <span className="bars__value">{formatMoney(day.revenue)}</span>
                <span className="bars__orders muted">{day.orders} ped.</span>
              </li>
            ))}
          </ul>
        </section>

        <section className="panel">
          <h2>Tiempos promedio (7 días)</h2>
          <dl className="times">
            <div><dt>En cocina</dt><dd>{minutes(times.kitchen_minutes)}</dd><span className="muted">de aceptado a listo</span></div>
            <div><dt>En reparto</dt><dd>{minutes(times.delivery_minutes)}</dd><span className="muted">de salida a entrega</span></div>
            <div><dt>Total</dt><dd>{minutes(times.paid_to_delivered_minutes)}</dd><span className="muted">de pago a entrega</span></div>
          </dl>
        </section>

        <section className="panel">
          <h2>Más vendidos (30 días)</h2>
          {d.top_products_30_days?.length ? (
            <ol className="ranking">
              {d.top_products_30_days.map((p) => (
                <li key={p.product_id ?? p.name}>
                  <span>{p.name}</span>
                  <span className="muted">{p.units} u.</span>
                  <span className="num">{formatMoney(p.revenue)}</span>
                </li>
              ))}
            </ol>
          ) : <p className="muted">Aún no hay ventas en este periodo.</p>}
        </section>

        <section className="panel">
          <h2>Cobros por forma de pago (30 días)</h2>
          {d.payments_30_days?.length ? (
            <table className="simple">
              <tbody>
                {d.payments_30_days.map((p) => (
                  <tr key={p.method}>
                    <td>{METHOD[p.method] ?? p.method}</td>
                    <td className="muted">{p.payments} {p.payments === 1 ? 'pago' : 'pagos'}</td>
                    <td className="num">{formatMoney(p.amount)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          ) : <p className="muted">Aún no hay cobros aprobados.</p>}
        </section>
      </div>
    </section>
  );
}

const minutes = (value) => (value == null ? 'Sin datos' : `${value} min`);
