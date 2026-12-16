const STYLES = {
  LANCAR: 'bg-emerald-100 text-emerald-800',
  RAMAI: 'bg-amber-100 text-amber-800',
  PENUH: 'bg-red-100 text-red-800',
};

const LABELS = { LANCAR: 'Lancar', RAMAI: 'Ramai', PENUH: 'Penuh' };

export default function LoadBadge({ status }) {
  return (
    <span
      className={`inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold ${
        STYLES[status] ?? 'bg-stone-100 text-stone-700'
      }`}
    >
      <span className="h-1.5 w-1.5 rounded-full bg-current" aria-hidden="true" />
      {LABELS[status] ?? status}
    </span>
  );
}
