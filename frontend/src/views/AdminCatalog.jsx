import { useState } from 'react';
import { api } from '../api.js';
import { errorText, formatMoney } from '../domain.js';
import { ErrorNote, useResource, useToast } from '../components/ui.jsx';

/** Catálogo: activar o pausar productos y ajustar precio o stock */
export default function AdminCatalog() {
  const { data, error, loading, reload } = useResource(() => api.get('/products?per_page=50'), []);
  const products = data?.data ?? [];

  return (
    <section>
      <div className="section-head">
        <div>
          <h1 className="page-title">Catálogo</h1>
          <p className="muted">Los productos pausados no aparecen en el menú del cliente.</p>
        </div>
      </div>
      <ErrorNote error={error} onRetry={reload} />
      {loading && !data && <p className="loading">Cargando catálogo…</p>}

      {products.length > 0 && (
        <div className="table-wrap">
          <table className="grid-table">
            <thead>
              <tr><th>Producto</th><th>Categoría</th><th className="num">Precio</th><th className="num">Stock</th><th>En el menú</th></tr>
            </thead>
            <tbody>
              {products.map((p) => <ProductRow key={p.id} product={p} onSaved={() => reload({ silent: true })} />)}
            </tbody>
          </table>
        </div>
      )}
    </section>
  );
}

function ProductRow({ product, onSaved }) {
  const notify = useToast();
  const [price, setPrice] = useState(product.price);
  const [stock, setStock] = useState(product.stock ?? '');
  const [busy, setBusy] = useState(false);
  const dirty = String(price) !== String(product.price) || String(stock) !== String(product.stock ?? '');

  async function toggle() {
    setBusy(true);
    try {
      await api.patch(`/products/${product.id}/toggle`);
      notify(product.is_active ? `${product.name} pausado` : `${product.name} activado`);
      onSaved();
    } catch (e) {
      notify(errorText(e), 'error');
    } finally {
      setBusy(false);
    }
  }

  async function save() {
    setBusy(true);
    try {
      await api.patch(`/products/${product.id}`, { price: Number(price), stock: stock === '' ? null : Number(stock) });
      notify(`${product.name} guardado`);
      onSaved();
    } catch (e) {
      notify(errorText(e), 'error');
    } finally {
      setBusy(false);
    }
  }

  return (
    <tr className={product.is_active ? '' : 'is-paused'}>
      <td>
        <strong>{product.name}</strong>
        {product.tags?.length > 0 && <span className="muted block">{product.tags.map((t) => t.name).join(', ')}</span>}
      </td>
      <td>{product.category?.name ?? 'Sin categoría'}</td>
      <td className="num">
        <input className="cell-input" type="number" min="0" step="0.01" value={price}
          aria-label={`Precio de ${product.name}`} onChange={(e) => setPrice(e.target.value)} />
        <span className="sr-only">{formatMoney(product.price)}</span>
      </td>
      <td className="num">
        <input className="cell-input" type="number" min="0" step="1" value={stock} placeholder="∞"
          aria-label={`Stock de ${product.name}`} onChange={(e) => setStock(e.target.value)} />
      </td>
      <td>
        <div className="row-actions">
        {dirty && <button type="button" className="btn btn--small btn--primary" disabled={busy} onClick={save}>Guardar</button>}
        <label className="switch">
          <input type="checkbox" checked={product.is_active} disabled={busy} onChange={toggle} />
          <span>{product.is_active ? 'Activo' : 'Pausado'}</span>
        </label>
        </div>
      </td>
    </tr>
  );
}
