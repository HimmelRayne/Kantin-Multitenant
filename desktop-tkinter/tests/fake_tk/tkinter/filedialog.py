next_path: list = []


def asksaveasfilename(**options):
    return next_path.pop(0) if next_path else ""
