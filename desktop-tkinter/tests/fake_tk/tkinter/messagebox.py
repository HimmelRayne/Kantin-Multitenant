answers: list = []
shown: list = []


def askyesno(title=None, message=None, **options):
    shown.append(("askyesno", title, message))
    return answers.pop(0) if answers else True


def showerror(title=None, message=None, **options):
    shown.append(("showerror", title, message))
