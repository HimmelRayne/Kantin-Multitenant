/**
 * Konfirmasi sederhana gaya mobile (muncul dari bawah layar).
 */
export default function BottomSheet({ open, title, message, confirmLabel, onConfirm, onCancel }) {
  if (!open) return null;

  return (
    <div className="fixed inset-0 z-30 flex items-end justify-center bg-stone-900/40" role="dialog" aria-modal="true">
      <div className="w-full max-w-md rounded-t-3xl bg-white p-5 pb-[max(env(safe-area-inset-bottom),1.25rem)]">
        <h2 className="text-lg font-bold text-stone-900">{title}</h2>
        <p className="mt-1 text-sm text-stone-600">{message}</p>
        <div className="mt-5 grid grid-cols-2 gap-3">
          <button type="button" onClick={onCancel} className="min-h-12 rounded-xl bg-stone-100 font-semibold text-stone-700">
            Batal
          </button>
          <button type="button" onClick={onConfirm} className="min-h-12 rounded-xl bg-brand-600 font-semibold text-white">
            {confirmLabel}
          </button>
        </div>
      </div>
    </div>
  );
}
