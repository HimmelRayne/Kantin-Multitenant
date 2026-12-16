export function LoadingList({ rows = 4 }) {
  return (
    <ul className="space-y-3" aria-busy="true" aria-label="Memuat">
      {Array.from({ length: rows }, (_, i) => (
        <li key={i} className="h-24 animate-pulse rounded-2xl bg-stone-200/70" />
      ))}
    </ul>
  );
}

export function ErrorMessage({ error, onRetry }) {
  return (
    <div role="alert" className="rounded-2xl bg-red-50 p-5 text-center">
      <p className="text-sm text-red-700">{error?.message ?? 'Terjadi kesalahan.'}</p>
      {onRetry && (
        <button
          type="button"
          onClick={onRetry}
          className="mt-3 min-h-11 rounded-xl bg-red-600 px-5 text-sm font-semibold text-white active:bg-red-700"
        >
          Coba lagi
        </button>
      )}
    </div>
  );
}
