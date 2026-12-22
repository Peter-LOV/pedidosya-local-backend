import { useState } from 'react';
import { api, openInvoice } from '../api.js';
import { ACTION, DONE, STATUS, elapsed, errorText, formatDateTime, formatMoney, formatTime } from '../domain.js';
import { ErrorNote, StatusBadge, useResource, useToast } from './ui.jsx';

/* =====================================================================
   Comanda: el pedido como ticket de papel térmico (tableros de cocina y reparto)
   ===================================================================== */
export function Ticket({ order, now, onOpen, onChanged, role }) {
  const since = order.timeline?.[sinceField(order.status)] ?? order.created_at;
  const late = minutesSince(since, now) >= lateAfter(order.status);

  return (
    <article className={`ticket${late ? ' ticket--late' : ''}`}>
      <button type="button" className="ticket__open" onClick={() => onOpen(order.id)}>
        <span className="ticket__code">{order.code.replace(/^PD-/, '')}</span>
        <span className="ticket__time">
          <span>{formatTime(order.created_at)}</span>
          <span className="ticket__wait">{elapsed(since, now)}</span>
        </span>
      </button>

      {order.items?.length > 0 && (
        <ul className="ticket__items">
          {order.items.map((item) => (
            <li key={item.id}>
              <span className="ticket__qty">{item.quantity}</span>
              <span>
                {item.product_name}
                {item.notes && <em className="ticket__note">{item.notes}</em>}
              </span>
            </li>
          ))}
        </ul>
      )}

      {order.notes && <p className="ticket__remark">{order.notes}</p>}

      {role === 'repartidor' && (
        <p className="ticket__address">
          {order.delivery_address}
          {order.delivery_phone && <span> · {order.delivery_phone}</span>}
        </p>
      )}

      <OrderActions order={order} onChanged={onChanged} compact />
    </article>
  );
}

function sinceField(status) {
  return {
    pagado: 'paid_at',
    confirmado: 'confirmed_at',
    en_preparacion: 'preparing_at',
    listo: 'ready_at',
    en_camino: 'on_the_way_at',
  }[status] ?? 'created_at';
}

// Minutos tras los que una comanda se marca como demorada
const lateAfter = (status) => ({ pagado: 5, confirmado: 5, en_preparacion: 25, listo: 10, en_camino: 30 }[status] ?? 999);
const minutesSince = (iso, now) => (iso ? (now - new Date(iso).getTime()) / 60000 : 0);

/* =====================================================================
   Acciones disponibles: el servidor dice cuáles (available_transitions)
   ===================================================================== */
export function OrderActions({ order, onChanged, compact = false }) {
  const notify = useToast();
  const [busy, setBusy] = useState(null);
  const [mode, setMode] = useState(null); // 'pay' | 'cancel'
  const [error, setError] = useState(null);

  const transitions = order.available_transitions ?? [];
  if (transitions.length === 0) return null;

  async function move(status) {
    setBusy(status);
    setError(null);
    try {
      const res = await api.put(`/orders/${order.id}/status`, { status });
      notify(`${DONE[status]}: ${order.code}`);
      onChanged?.(res.data);
    } catch (e) {
      setError(errorText(e));
    } finally {
      setBusy(null);
    }
  }

  const forward = transitions.filter((s) => s !== 'cancelado' && s !== 'pagado');

  return (
    <div className={`actions${compact ? ' actions--compact' : ''}`}>
      <div className="actions__row">
        {transitions.includes('pagado') && (
          <button type="button" className="btn btn--primary" onClick={() => setMode(mode === 'pay' ? null : 'pay')}>
            {ACTION.pagado} {formatMoney(order.total)}
          </button>
        )}
        {forward.map((status) => (
          <button
            key={status}
            type="button"
            className="btn btn--primary"
            disabled={busy !== null}
            onClick={() => move(status)}
          >
            {busy === status ? 'Guardando…' : ACTION[status]}
          </button>
        ))}
        {transitions.includes('cancelado') && (
          <button
            type="button"
            className="btn btn--quiet"
            onClick={() => setMode(mode === 'cancel' ? null : 'cancel')}
          >
            {ACTION.cancelado}
          </button>
        )}
      </div>

      {mode === 'pay' && <PayForm order={order} onDone={(o) => { setMode(null); onChanged?.(o); }} />}
      {mode === 'cancel' && <CancelForm order={order} onDone={(o) => { setMode(null); onChanged?.(o); }} />}
      {error && <p className="field-error" role="alert">{error}</p>}
    </div>
  );
}

function PayForm({ order, onDone }) {
  const notify = useToast();
  const [method, setMethod] = useState('tarjeta');
  const [card, setCard] = useState('tok_visa');
  const [reference, setReference] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState(null);

  async function submit(e) {
    e.preventDefault();
    setBusy(true);
    setError(null);
    try {
      const body = { method };
      if (method === 'tarjeta') body.card_token = card;
      if (method === 'transferencia' && reference) body.reference = reference;
      const res = await api.post(`/orders/${order.id}/pay`, body);
      notify(`${DONE.pagado}: ${order.code}`);
      onDone(res.data);
    } catch (err) {
      setError(errorText(err));
    } finally {
      setBusy(false);
    }
  }

  return (
    <form className="inline-form" onSubmit={submit}>
      <fieldset className="segmented">
        <legend>Forma de pago</legend>
        {[
          ['tarjeta', 'Tarjeta'],
          ['transferencia', 'Transferencia'],
          ['efectivo', 'Efectivo al recibir'],
        ].map(([value, label]) => (
          <label key={value} className={method === value ? 'is-on' : ''}>
            <input type="radio" name="method" value={value} checked={method === value} onChange={() => setMethod(value)} />
            {label}
          </label>
        ))}
      </fieldset>

      {method === 'tarjeta' && (
        <label className="field">
          <span>Tarjeta de prueba</span>
          <select value={card} onChange={(e) => setCard(e.target.value)}>
            <option value="tok_visa">Visa terminada en 4242 (se aprueba)</option>
            <option value="tok_rechazada">Tarjeta sin fondos (se rechaza)</option>
            <option value="tok_error">Pasarela caída (error 503)</option>
          </select>
        </label>
      )}
      {method === 'transferencia' && (
        <label className="field">
          <span>Número de comprobante</span>
          <input value={reference} onChange={(e) => setReference(e.target.value)} placeholder="Opcional" maxLength={100} />
        </label>
      )}

      <button type="submit" className="btn btn--primary" disabled={busy}>
        {busy ? 'Procesando pago…' : `Pagar ${formatMoney(order.total)}`}
      </button>
      {error && <p className="field-error" role="alert">{error}</p>}
    </form>
  );
}

function CancelForm({ order, onDone }) {
  const notify = useToast();
  const [reason, setReason] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState(null);

  async function submit(e) {
    e.preventDefault();
    setBusy(true);
    setError(null);
    try {
      const res = await api.patch(`/orders/${order.id}/cancel`, reason ? { reason } : {});
      notify(`${DONE.cancelado}: ${order.code}`, 'warn');
      onDone(res.data);
    } catch (err) {
      setError(errorText(err));
    } finally {
      setBusy(false);
    }
  }

  return (
    <form className="inline-form" onSubmit={submit}>
      <label className="field">
        <span>Motivo de la cancelación</span>
        <textarea rows={2} value={reason} onChange={(e) => setReason(e.target.value)} maxLength={255}
          placeholder="Ej.: sin ingredientes, dirección fuera de zona…" />
      </label>
      <p className="hint">Se repone el stock y, si ya estaba pagado, se reembolsa automáticamente.</p>
      <button type="submit" className="btn btn--danger" disabled={busy}>
        {busy ? 'Cancelando…' : 'Confirmar cancelación'}
      </button>
      {error && <p className="field-error" role="alert">{error}</p>}
    </form>
  );
}

/* =====================================================================
   Detalle completo de un pedido
   ===================================================================== */
export function OrderDetail({ orderId, onChanged }) {
  const notify = useToast();
  const { data, error, loading, reload } = useResource(() => api.get(`/orders/${orderId}`), [orderId]);
  const order = data?.data;

  if (loading && !order) return <p className="loading">Cargando pedido…</p>;
  if (error && !order) return <ErrorNote error={error} onRetry={reload} />;
  if (!order) return null;

  const changed = async () => {
    await reload({ silent: true });
    onChanged?.();
  };

  async function invoice() {
    try {
      await openInvoice(order.id);
    } catch (e) {
      notify(errorText(e), e.status === 202 ? 'warn' : 'error');
    }
  }

  return (
    <div className="detail">
      <div className="detail__top">
        <span className="detail__code">{order.code}</span>
        <StatusBadge status={order.status} />
      </div>

      <OrderActions order={order} onChanged={changed} />

      <section className="detail__section">
        <h3>Productos</h3>
        <table className="lines">
          <tbody>
            {order.items?.map((item) => (
              <tr key={item.id}>
                <td className="lines__qty">{item.quantity}×</td>
                <td>
                  {item.product_name}
                  {item.notes && <span className="lines__note">{item.notes}</span>}
                </td>
                <td className="num">{formatMoney(item.line_total)}</td>
              </tr>
            ))}
          </tbody>
          <tfoot>
            <tr><td /><td>Subtotal</td><td className="num">{formatMoney(order.subtotal)}</td></tr>
            <tr><td /><td>Envío</td><td className="num">{formatMoney(order.delivery_fee)}</td></tr>
            <tr className="lines__total"><td /><td>Total</td><td className="num">{formatMoney(order.total)}</td></tr>
          </tfoot>
        </table>
      </section>

      <section className="detail__section detail__grid">
        <div>
          <h3>Entrega</h3>
          <p>{order.delivery_address}</p>
          {order.delivery_phone && <p className="muted">{order.delivery_phone}</p>}
          {order.notes && <p className="muted">Nota: {order.notes}</p>}
          {order.customer && <p className="muted">Cliente: {order.customer.name}</p>}
        </div>
        <div>
          <h3>Pago</h3>
          {order.payment ? (
            <>
              <p>{order.payment.method_label} · {order.payment.status_label}</p>
              {order.payment.last4 && <p className="muted">Tarjeta terminada en {order.payment.last4}</p>}
              {order.payment.provider_reference && <p className="muted">Ref. {order.payment.provider_reference}</p>}
            </>
          ) : (
            <p className="muted">Sin pago registrado</p>
          )}
          {order.paid && (
            <button type="button" className="btn btn--small" onClick={invoice}>
              {order.invoice_available ? 'Ver factura' : 'Solicitar factura'}
            </button>
          )}
        </div>
      </section>

      {order.cancel_reason && (
        <p className="note note--warn">Motivo de cancelación: {order.cancel_reason}</p>
      )}

      <section className="detail__section">
        <h3>Recorrido del pedido</h3>
        <ol className="trail">
          {order.history?.map((h) => (
            <li key={h.id} className={`trail__step trail__step--${STATUS[h.to_status]?.tone ?? 'muted'}`}>
              <span className="trail__label">{STATUS[h.to_status]?.label ?? h.to_status_label}</span>
              <span className="trail__meta">
                {formatDateTime(h.created_at)}
                {h.changed_by ? ` · ${h.changed_by.name}` : h.from_status ? ' · sistema' : ''}
              </span>
              {h.note && <span className="trail__note">{h.note}</span>}
            </li>
          ))}
        </ol>
      </section>
    </div>
  );
}
