"""Logika halaman Laporan yang tidak bergantung pada Tkinter (mudah diuji)."""

from __future__ import annotations

from datetime import date, timedelta

MAX_DAYS = 92  # sama dengan batas backend

EXPORT_KINDS = [
    ("tenant", "Ringkasan per tenant"),
    ("daily", "Per tenant per hari"),
    ("hourly", "Jumlah pesanan per jam"),
]


def preset_range(name: str, today: date | None = None) -> tuple[date, date]:
    today = today or date.today()
    if name == "today":
        return today, today
    if name == "yesterday":
        day = today - timedelta(days=1)
        return day, day
    if name == "7days":
        return today - timedelta(days=6), today
    if name == "month":
        return today.replace(day=1), today
    if name == "last_month":
        last_day = today.replace(day=1) - timedelta(days=1)
        return last_day.replace(day=1), last_day
    raise ValueError(name)


def parse_range(text_from: str, text_to: str) -> tuple[date, date]:
    """Validasi input tanggal; melempar ValueError dengan pesan berbahasa Indonesia."""
    try:
        start = date.fromisoformat(text_from.strip())
        end = date.fromisoformat(text_to.strip())
    except ValueError:
        raise ValueError("Format tanggal harus TTTT-BB-HH, mis. 2026-12-01.") from None
    if end < start:
        raise ValueError("Tanggal akhir harus sama atau setelah tanggal awal.")
    if (end - start).days + 1 > MAX_DAYS:
        raise ValueError(f"Rentang laporan maksimal {MAX_DAYS} hari.")
    return start, end


def minutes_label(seconds: int | None) -> str:
    if seconds is None:
        return "–"
    return f"{seconds / 60:.1f}".replace(".", ",") + " mnt"


def hour_label(hour: int | None) -> str:
    return "–" if hour is None else f"{hour:02d}.00–{hour:02d}.59"


def chart_hours(hourly: list[int]) -> range:
    """Jam yang digambar: jam operasional 06–21, diperluas bila ada pesanan di luar itu."""
    used = [hour for hour, count in enumerate(hourly) if count]
    start = min([6] + used)
    end = max([21] + used)
    return range(start, end + 1)


def bar_heights(values: list[int], max_height: float) -> list[float]:
    peak = max(values, default=0)
    if peak <= 0:
        return [0.0 for _ in values]
    return [max_height * value / peak for value in values]


def export_filename(kind: str, start: date, end: date) -> str:
    return f"laporan-kantin-{kind}-{start.isoformat()}_{end.isoformat()}.csv"
