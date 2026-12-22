import { useMemo, useState } from 'react';
import { api } from '../api.js';
import { errorText, formatMoney } from '../domain.js';
import { Drawer, Empty, ErrorNote, useResource, useToast } from '../components/ui.jsx';
import { OrderDetail } from '../components/orders.jsx';

export default function ClientMenu() {
  const notify = useToast();
  const [search, setSearch] = useState('');
  const [tag, setTag] = useState('');
  const [cart, setCart] = useState({}); // product_id -> { product, quantity }
  const [placed, setPlaced] = useState(null); // pedido recién creado (para pagar)

  const query = new URLSearchParams({ per_page: '50' });
  if (search.trim()) query.set('search', search.trim());
  if (tag) query.set('tag', tag);

  const products = useResource(() => api.get(`/products?${query}`), [search, tag]);
  const categories = useResource(() => api.get('/categories'), []);
  const tags = useResource(() => api.get('/tags'), []);
  const tenant = useResource(() => api.get('/tenant'), []);

  const grouped = useMemo(() => {
    const list = products.data?.data ?? [];
    const cats = categories.data?.data ?? [];
    const groups = cats
      .map((c) => ({ id: c.id, name: c.name, items: list.filter((p) => p.category_id === c.id) }))
      .filter((g) => g.items.length > 0);
    const loose = list.filter((p) => !cats.some((c) => c.id === p.category_id));
    if (loose.length) groups.push({ id: 'otros', name: 'Otros', items: loose });
    return groups;
  }, [products.data, categories.data]);

  const add = (product, delta = 1) =>
    setCart((c) => {
      const quantity = (c[product.id]?.quantity ?? 0) + delta;
      const next = { ...c };
      if (quantity <= 0) delete next[product.id];
      else next[product.id] = { product, quantity: Math.min(quantity, 99) };
      return next;
    });

  const business = tenant.data?.data;

  return (
    <div className="menu-layout">
      <section className="menu">
        <div className="menu__head">
          <div>
            <h1 className="page-title">Menú</h1>
            {business && !business.is_open && (
              <p className="note note--warn">El negocio está cerrado ahora; puedes revisar el menú, pero no enviar pedidos.</p>
            )}
          </div>
          <input
            className="search"
            type="search"
            placeholder="Buscar en el menú"
            aria-label="Buscar en el menú"
            value={search}
            onChange={(e) => setSearch(e.target.value)}
          />
        </div>

        {(tags.data?.data?.length ?? 0) > 0 && (
          <div className="chips" role="group" aria-label="Filtrar por etiqueta">
            <button type="button" className={`chip${tag === '' ? ' is-on' : ''}`} onClick={() => setTag('')}>Todo</button>
            {tags.data.data.map((t) => (
              <button key={t.id} type="button" className={`chip${tag === t.slug ? ' is-on' : ''}`}
                onClick={() => setTag(tag === t.slug ? '' : t.slug)}>
                {t.name}
              </button>
            ))}
          </div>
        )}

        <ErrorNote error={products.error} onRetry={products.reload} />
        {products.loading && !products.data && <p className="loading">Cargando menú…</p>}
        {products.data && grouped.length === 0 && (
          <Empty title="Nada coincide con tu búsqueda">Prueba con otra palabra o quita el filtro de etiqueta.</Empty>
        )}

        {grouped.map((group) => (
          <section key={group.id} className="menu__group">
            <h2 className="menu__category">{group.name}</h2>
            <ul className="dishes">
              {group.items.map((p) => (
                <li key={p.id} className={`dish${p.in_stock ? '' : ' dish--out'}`}>
                  <div className="dish__text">
                    <span className="dish__name">{p.name}</span>
                    {p.description && <span className="dish__desc">{p.description}</span>}
                    {p.tags?.length > 0 && (
                      <span className="dish__tags">{p.tags.map((t) => t.name).join(', ')}</span>
                    )}
                  </div>
                  <span className="dish__price">{formatMoney(p.price)}</span>
                  {p.in_stock ? (
                    <button type="button" className="btn btn--small" onClick={() => add(p)}
                      aria-label={`Agregar ${p.name}`}>
                      Agregar
                    </button>
                  ) : (
                    <span className="dish__soldout">Agotado</span>
                  )}
                </li>
              ))}
            </ul>
          </section>
        ))}
      </section>

      <Cart
        cart={cart}
        onAdd={add}
        fee={Number(business?.delivery_fee ?? 0)}
        closed={business && !business.is_open}
        onPlaced={(order) => {
          setCart({});
          setPlaced(order);
          notify(`Pedido ${order.code} enviado. Falta el pago.`);
        }}
      />

      {placed && (
        <Drawer title={`Pedido ${placed.code}`} onClose={() => setPlaced(null)}>
          <OrderDetail orderId={placed.id} />
        </Drawer>
      )}
    </div>
  );
}

function Cart({ cart, onAdd, fee, closed, onPlaced }) {
  const lines = Object.values(cart);
  const subtotal = lines.reduce((sum, l) => sum + Number(l.product.price) * l.quantity, 0);
  const addresses = useResource(() => api.get('/addresses'), []);
  const list = addresses.data?.data ?? [];
  const [addressId, setAddressId] = useState('');
  const [notes, setNotes] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState(null);

  const chosen = addressId || String(list.find((a) => a.is_default)?.id ?? list[0]?.id ?? '');

  async function place() {
    setBusy(true);
    setError(null);
    try {
      const res = await api.post('/orders', {
        address_id: Number(chosen),
        notes: notes || undefined,
        items: lines.map((l) => ({ product_id: l.product.id, quantity: l.quantity })),
      });
      setNotes('');
      onPlaced(res.data);
    } catch (e) {
      setError(errorText(e));
    } finally {
      setBusy(false);
    }
  }

  return (
    <aside className="cart" aria-label="Tu pedido">
      <h2 className="cart__title">Tu pedido</h2>

      {lines.length === 0 ? (
        <p className="muted">Agrega platos del menú para armar tu pedido.</p>
      ) : (
        <ul className="cart__lines">
          {lines.map(({ product, quantity }) => (
            <li key={product.id}>
              <span className="cart__name">{product.name}</span>
              <span className="stepper">
                <button type="button" onClick={() => onAdd(product, -1)} aria-label={`Quitar un ${product.name}`}>−</button>
                <span aria-live="polite">{quantity}</span>
                <button type="button" onClick={() => onAdd(product, 1)} aria-label={`Agregar otro ${product.name}`}>+</button>
              </span>
              <span className="num">{formatMoney(Number(product.price) * quantity)}</span>
            </li>
          ))}
        </ul>
      )}

      <dl className="cart__sum">
        <dt>Subtotal</dt><dd>{formatMoney(subtotal)}</dd>
        <dt>Envío</dt><dd>{formatMoney(lines.length ? fee : 0)}</dd>
        <dt className="cart__total">Total</dt><dd className="cart__total">{formatMoney(lines.length ? subtotal + fee : 0)}</dd>
      </dl>

      {list.length > 0 ? (
        <label className="field">
          <span>Entregar en</span>
          <select value={chosen} onChange={(e) => setAddressId(e.target.value)}>
            {list.map((a) => (
              <option key={a.id} value={a.id}>{a.label}: {a.address_line}</option>
            ))}
          </select>
        </label>
      ) : (
        !addresses.loading && <NewAddress onSaved={() => addresses.reload()} />
      )}

      <label className="field">
        <span>Indicaciones</span>
        <textarea rows={2} value={notes} onChange={(e) => setNotes(e.target.value)} maxLength={500}
          placeholder="Ej.: sin cebolla, timbre dañado" />
      </label>

      {error && <p className="field-error" role="alert">{error}</p>}

      <button
        type="button"
        className="btn btn--primary btn--block"
        disabled={busy || lines.length === 0 || !chosen || closed}
        onClick={place}
      >
        {busy ? 'Enviando…' : 'Enviar pedido'}
      </button>
      <p className="hint">Después de enviarlo eliges la forma de pago.</p>
    </aside>
  );
}

function NewAddress({ onSaved }) {
  const [form, setForm] = useState({ label: 'Casa', address_line: '', phone: '' });
  const [error, setError] = useState(null);

  async function save(e) {
    e.preventDefault();
    try {
      await api.post('/addresses', { ...form, phone: form.phone || undefined, is_default: true });
      onSaved();
    } catch (err) {
      setError(errorText(err));
    }
  }

  return (
    <form className="inline-form" onSubmit={save}>
      <p className="muted">Registra una dirección de entrega.</p>
      <label className="field"><span>Nombre</span>
        <input value={form.label} onChange={(e) => setForm({ ...form, label: e.target.value })} required maxLength={50} />
      </label>
      <label className="field"><span>Dirección</span>
        <input value={form.address_line} onChange={(e) => setForm({ ...form, address_line: e.target.value })} required maxLength={255} />
      </label>
      <label className="field"><span>Teléfono</span>
        <input value={form.phone} onChange={(e) => setForm({ ...form, phone: e.target.value })} maxLength={30} />
      </label>
      {error && <p className="field-error" role="alert">{error}</p>}
      <button type="submit" className="btn btn--small">Guardar dirección</button>
    </form>
  );
}
