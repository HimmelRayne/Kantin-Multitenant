from datetime import datetime, timezone

from kantin_desktop.formatting import ago, minutes_since, parse_iso, rupiah, status_label


def test_rupiah():
    assert rupiah(15000) == "Rp 15.000"
    assert rupiah(1250000) == "Rp 1.250.000"
    assert rupiah(0) == "Rp 0"
    assert rupiah(None) == "Rp 0"
    assert rupiah(-5000) == "-Rp 5.000"


def test_parse_iso_handles_offsets_and_invalid():
    assert parse_iso("2026-12-07T03:00:00+00:00") == datetime(2026, 12, 7, 3, tzinfo=timezone.utc)
    assert parse_iso("2026-12-07T10:00:00+07:00") == datetime(2026, 12, 7, 3, tzinfo=timezone.utc)
    assert parse_iso(None) is None
    assert parse_iso("kemarin") is None


def test_minutes_and_ago():
    now = datetime(2026, 12, 7, 4, 0, tzinfo=timezone.utc)
    assert minutes_since("2026-12-07T03:45:30+00:00", now) == 14
    assert ago("2026-12-07T03:59:40+00:00", now) == "baru saja"
    assert ago("2026-12-07T03:50:00+00:00", now) == "10 mnt lalu"
    assert ago("2026-12-07T02:30:00+00:00", now) == "1 jam 30 mnt lalu"
    assert minutes_since("2026-12-07T05:00:00+00:00", now) == 0


def test_status_label():
    assert status_label("SIAP_DIAMBIL") == "Siap diambil"
    assert status_label("BERHASIL") == "Berhasil"
    assert status_label("LAINNYA") == "LAINNYA"
