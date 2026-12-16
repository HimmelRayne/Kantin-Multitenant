import { Link } from 'react-router-dom';

export default function NotFoundPage() {
  return (
    <main className="px-4 py-16 text-center">
      <h1 className="text-lg font-bold text-stone-900">Halaman tidak ditemukan</h1>
      <Link to="/" className="mt-4 inline-flex min-h-11 items-center font-semibold text-brand-700">
        Kembali ke katalog
      </Link>
    </main>
  );
}
