import { Board } from './KitchenBoard.jsx';

export default function CourierBoard({ role }) {
  return (
    <Board
      role={role}
      title="Entregas"
      intro="Toma un pedido listo, sal a entregarlo y confirma la entrega al llegar."
      columns={[
        { status: 'listo', label: 'Listos para retirar', empty: 'No hay pedidos esperando.' },
        { status: 'en_camino', label: 'Mis entregas en camino', empty: 'No llevas ningún pedido.' },
      ]}
    />
  );
}
