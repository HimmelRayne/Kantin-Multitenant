from kantin_desktop.queue_logic import COLUMNS, QueueWatcher, group_by_status, type_label


def order(id, status="DIBAYAR", **extra):
    return {"id": id, "order_number": f"A-{id:03d}", "status": status, **extra}


def test_columns_follow_business_flow():
    assert [(c.status, c.next_status) for c in COLUMNS] == [
        ("DIBAYAR", "DIMASAK"), ("DIMASAK", "SIAP_DIAMBIL"), ("SIAP_DIAMBIL", "SELESAI"),
    ]
    assert [c.confirm for c in COLUMNS] == [False, False, True]  # "Sudah Diambil" wajib konfirmasi


def test_group_by_status_ignores_other_statuses():
    groups = group_by_status([order(1), order(2, "DIMASAK"), order(3, "SELESAI"), order(4, "SIAP_DIAMBIL")])
    assert [o["id"] for o in groups["DIBAYAR"]] == [1]
    assert [o["id"] for o in groups["DIMASAK"]] == [2]
    assert [o["id"] for o in groups["SIAP_DIAMBIL"]] == [4]


def test_type_label():
    assert type_label({"type": "TAKEAWAY"}) == "Bawa pulang"
    assert type_label({"type": "DINE_IN", "table": {"number": "A01"}}) == "Makan di tempat · Meja A01"
    assert type_label({"type": "DINE_IN", "table": None}) == "Makan di tempat · Meja belum ditautkan"


def test_watcher_reports_new_and_late_once():
    watcher = QueueWatcher()
    new, late = watcher.update([order(1), order(2, is_late=True)])
    assert new == []  # pembaruan pertama hanya acuan
    assert [o["id"] for o in late] == [2]

    new, late = watcher.update([order(1), order(2, is_late=True), order(3)])
    assert [o["id"] for o in new] == [3]
    assert late == []  # pengingat tidak diulang

    new, late = watcher.update([order(3, is_late=True)])
    assert new == [] and [o["id"] for o in late] == [3]
