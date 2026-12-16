export default function QuantityStepper({ value, onChange, label }) {
  return (
    <div className="inline-flex items-center rounded-xl bg-brand-50 ring-1 ring-brand-100" aria-label={label}>
      <button
        type="button"
        onClick={() => onChange(value - 1)}
        className="h-11 w-11 rounded-l-xl text-xl font-bold text-brand-700 active:bg-brand-100"
        aria-label="Kurangi"
      >
        −
      </button>
      <span className="w-8 text-center font-semibold text-stone-900" aria-live="polite">
        {value}
      </span>
      <button
        type="button"
        onClick={() => onChange(value + 1)}
        disabled={value >= 20}
        className="h-11 w-11 rounded-r-xl text-xl font-bold text-brand-700 active:bg-brand-100 disabled:opacity-40"
        aria-label="Tambah"
      >
        +
      </button>
    </div>
  );
}
