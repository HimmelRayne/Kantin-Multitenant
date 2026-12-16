import { Outlet, Route, Routes } from 'react-router-dom';
import CartPage from './pages/CartPage';
import CatalogPage from './pages/CatalogPage';
import NotFoundPage from './pages/NotFoundPage';
import OrderStatusPage from './pages/OrderStatusPage';
import QueueBoardPage from './pages/QueueBoardPage';
import TablePage from './pages/TablePage';
import TenantPage from './pages/TenantPage';

/** Tata letak HP (lebar maks. ponsel) untuk semua halaman pelanggan. */
function MobileLayout() {
  return (
    <div className="mx-auto min-h-dvh max-w-md bg-stone-50">
      <Outlet />
    </div>
  );
}

export default function App() {
  return (
    <Routes>
      {/* Layar antrean publik untuk TV/monitor: lebar penuh */}
      <Route path="/antrean" element={<QueueBoardPage />} />
      <Route element={<MobileLayout />}>
        <Route index element={<CatalogPage />} />
        <Route path="t/:slug" element={<TenantPage />} />
        <Route path="keranjang" element={<CartPage />} />
        <Route path="pesanan/:token" element={<OrderStatusPage />} />
        <Route path="meja/:qrToken" element={<TablePage />} />
      </Route>
      <Route
        path="*"
        element={
          <div className="mx-auto min-h-dvh max-w-md bg-stone-50">
            <NotFoundPage />
          </div>
        }
      />
    </Routes>
  );
}
