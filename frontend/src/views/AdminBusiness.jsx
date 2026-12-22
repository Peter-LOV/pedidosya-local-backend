import { useEffect, useState } from 'react';
import { api } from '../api.js';
import { errorText } from '../domain.js';
import { ErrorNote, useResource, useToast } from '../components/ui.jsx';

/** Datos del negocio: abrir/cerrar pedidos y costo de envío (settings JSONB) */
export default function AdminBusiness() {
  const notify = useToast();
  const { data, error, loading, reload } = useResource(() => api.get('/tenant'), []);
  const tenant = data?.data;
  const [form, setForm] = useState(null);
  const [busy, setBusy] = useState(false);
  const [formError, setFormError] = useState(null);

  useEffect(() => {
    if (tenant) {
      setForm({
        name: tenant.name ?? '',
        phone: tenant.phone ?? '',
        is_open: tenant.is_open,
        delivery_fee: tenant.delivery_fee,
        min_order: tenant.settings?.min_order ?? '',
      });
    }
  }, [tenant]);

  if (loading && !tenant) return <p className="loading">Cargando negocio…</p>;
  if (!form) return <ErrorNote error={error} onRetry={reload} />;

  async function save(e) {
    e.preventDefault();
    setBusy(true);
    setFormError(null);
    try {
      const settings = { is_open: form.is_open, delivery_fee: Number(form.delivery_fee) };
      if (form.min_order !== '') settings.min_order = Number(form.min_order);
      await api.patch('/tenant', { name: form.name, phone: form.phone || null, settings });
      notify('Cambios del negocio guardados');
      reload({ silent: true });
    } catch (err) {
      setFormError(errorText(err));
    } finally {
      setBusy(false);
    }
  }

  return (
    <section className="narrow">
      <h1 className="page-title">Negocio</h1>
      <form className="panel form-stack" onSubmit={save}>
        <label className="switch switch--big">
          <input type="checkbox" checked={form.is_open} onChange={(e) => setForm({ ...form, is_open: e.target.checked })} />
          <span>{form.is_open ? 'Recibiendo pedidos' : 'Cerrado: los clientes no pueden pedir'}</span>
        </label>
        <label className="field"><span>Nombre</span>
          <input value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} required maxLength={255} />
        </label>
        <label className="field"><span>Teléfono</span>
          <input value={form.phone} onChange={(e) => setForm({ ...form, phone: e.target.value })} maxLength={30} />
        </label>
        <div className="form-row">
          <label className="field"><span>Costo de envío (USD)</span>
            <input type="number" min="0" max="100" step="0.05" value={form.delivery_fee}
              onChange={(e) => setForm({ ...form, delivery_fee: e.target.value })} required />
          </label>
          <label className="field"><span>Pedido mínimo (USD)</span>
            <input type="number" min="0" step="0.5" value={form.min_order} placeholder="Sin mínimo"
              onChange={(e) => setForm({ ...form, min_order: e.target.value })} />
          </label>
        </div>
        <p className="hint">Identificador del negocio para ingresar: <strong>{tenant.slug}</strong></p>
        {formError && <p className="field-error" role="alert">{formError}</p>}
        <button type="submit" className="btn btn--primary" disabled={busy}>{busy ? 'Guardando…' : 'Guardar cambios'}</button>
      </form>
    </section>
  );
}
