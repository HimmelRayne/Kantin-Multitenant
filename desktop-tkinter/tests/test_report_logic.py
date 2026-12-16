from datetime import date

import pytest

from kantin_desktop.report_logic import (
    bar_heights,
    chart_hours,
    export_filename,
    hour_label,
    minutes_label,
    parse_range,
    preset_range,
)

TODAY = date(2026, 12, 12)


def test_presets():
    assert preset_range("today", TODAY) == (TODAY, TODAY)
    assert preset_range("yesterday", TODAY) == (date(2026, 12, 11), date(2026, 12, 11))
    assert preset_range("7days", TODAY) == (date(2026, 12, 6), TODAY)
    assert preset_range("month", TODAY) == (date(2026, 12, 1), TODAY)
    assert preset_range("last_month", TODAY) == (date(2026, 11, 1), date(2026, 11, 30))
    assert preset_range("last_month", date(2027, 1, 5)) == (date(2026, 12, 1), date(2026, 12, 31))


def test_parse_range_validation():
    assert parse_range(" 2026-12-01", "2026-12-31 ") == (date(2026, 12, 1), date(2026, 12, 31))
    with pytest.raises(ValueError, match="Format"):
        parse_range("01-12-2026", "2026-12-31")
    with pytest.raises(ValueError, match="setelah"):
        parse_range("2026-12-10", "2026-12-01")
    with pytest.raises(ValueError, match="92 hari"):
        parse_range("2026-01-01", "2026-12-31")
    assert parse_range("2026-10-01", "2026-12-31")  # tepat 92 hari


def test_labels():
    assert minutes_label(700) == "11,7 mnt"
    assert minutes_label(None) == "–"
    assert hour_label(9) == "09.00–09.59"
    assert hour_label(None) == "–"
    assert export_filename("daily", date(2026, 12, 1), date(2026, 12, 7)) == "laporan-kantin-daily-2026-12-01_2026-12-07.csv"


def test_chart_hours_and_bars():
    hourly = [0] * 24
    assert chart_hours(hourly) == range(6, 22)
    hourly[23] = 1
    hourly[5] = 2
    assert chart_hours(hourly) == range(5, 24)
    assert bar_heights([0, 2, 4], 100) == [0.0, 50.0, 100.0]
    assert bar_heights([0, 0], 100) == [0.0, 0.0]
