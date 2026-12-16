"""Format angka & waktu untuk tampilan (Bahasa Indonesia)."""

from __future__ import annotations

from datetime import datetime, timezone

STATUS_LABELS = {
    "MENUNGGU_BAYAR": "Menunggu bayar",
    "DIBAYAR": "Dibayar",
    "DIMASAK": "Dimasak",
    "SIAP_DIAMBIL": "Siap diambil",
    "SELESAI": "Selesai",
    "DIBATALKAN": "Dibatalkan",
    "KEDALUWARSA": "Kedaluwarsa",
    # Status pembayaran
    "PENDING": "Menunggu",
    "BERHASIL": "Berhasil",
    "GAGAL": "Gagal",
}

LOAD_LABELS = {"LANCAR": "Lancar", "RAMAI": "Ramai", "PENUH": "Penuh"}


def rupiah(value: int | float | None) -> str:
    amount = int(round(value or 0))
    sign = "-" if amount < 0 else ""
    return f"{sign}Rp {abs(amount):,}".replace(",", ".")


def parse_iso(value: str | None) -> datetime | None:
    if not value:
        return None
    try:
        parsed = datetime.fromisoformat(value.replace("Z", "+00:00"))
    except ValueError:
        return None
    return parsed if parsed.tzinfo else parsed.replace(tzinfo=timezone.utc)


def clock(value: str | None) -> str:
    parsed = parse_iso(value)
    return parsed.astimezone().strftime("%H.%M") if parsed else "—"


def date_time(value: str | None) -> str:
    parsed = parse_iso(value)
    return parsed.astimezone().strftime("%d-%m-%Y %H.%M") if parsed else "—"


def minutes_since(value: str | None, now: datetime | None = None) -> int:
    parsed = parse_iso(value)
    if parsed is None:
        return 0
    current = now or datetime.now(timezone.utc)
    return max(0, int((current - parsed).total_seconds() // 60))


def ago(value: str | None, now: datetime | None = None) -> str:
    minutes = minutes_since(value, now)
    if minutes < 1:
        return "baru saja"
    if minutes < 60:
        return f"{minutes} mnt lalu"
    return f"{minutes // 60} jam {minutes % 60} mnt lalu"


def status_label(status: str | None) -> str:
    return STATUS_LABELS.get(status or "", status or "—")


def load_label(status: str | None) -> str:
    return LOAD_LABELS.get(status or "", status or "—")
