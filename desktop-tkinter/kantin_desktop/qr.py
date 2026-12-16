"""Pembuatan gambar QR (meja & katalog) dan lembar cetak HTML.

Memakai paket `qrcode` dengan penulis PNG murni-Python (`pypng`), tanpa Pillow.
"""

from __future__ import annotations

import base64
import html
import io
from typing import Any, Callable


def qr_available() -> bool:
    try:
        import qrcode  # noqa: F401
        from qrcode.image.pure import PyPNGImage  # noqa: F401
    except ImportError:
        return False
    return True


def make_qr_png(data: str, box_size: int = 8, border: int = 2) -> bytes:
    import qrcode
    from qrcode.image.pure import PyPNGImage

    image = qrcode.make(data, image_factory=PyPNGImage, box_size=box_size, border=border)
    buffer = io.BytesIO()
    image.save(buffer)
    return buffer.getvalue()


def png_base64(png: bytes) -> str:
    return base64.b64encode(png).decode("ascii")


def build_print_html(catalog_url: str, tables: list[dict[str, Any]],
                     make_png: Callable[[str], bytes] = make_qr_png) -> str:
    """Lembar A4 berisi QR katalog dan QR setiap meja aktif, siap dicetak dari browser."""

    def card(title: str, subtitle: str, url: str) -> str:
        image = png_base64(make_png(url))
        return (
            '<div class="card">'
            f'<h2>{html.escape(title)}</h2>'
            f'<img src="data:image/png;base64,{image}" alt="QR {html.escape(title)}">'
            f'<p>{html.escape(subtitle)}</p>'
            f'<small>{html.escape(url)}</small>'
            '</div>'
        )

    cards = [card("Pesan di sini", "Pindai untuk melihat menu 8 tenant", catalog_url)]
    for table in tables:
        if table.get("is_active"):
            cards.append(card(f"Meja {table['number']}", "Pindai setelah membayar untuk menautkan pesanan", table["qr_url"]))

    return f"""<!doctype html>
<html lang="id"><head><meta charset="utf-8"><title>QR Kantin</title>
<style>
  @page {{ size: A4; margin: 12mm; }}
  body {{ font-family: "Segoe UI", Arial, sans-serif; margin: 0; }}
  .grid {{ display: grid; grid-template-columns: repeat(3, 1fr); gap: 8mm; }}
  .card {{ border: 1px dashed #94a3b8; border-radius: 4mm; padding: 5mm; text-align: center; break-inside: avoid; }}
  h2 {{ margin: 0 0 3mm; font-size: 16pt; }}
  img {{ width: 45mm; height: 45mm; image-rendering: pixelated; }}
  p {{ margin: 2mm 0 1mm; font-size: 9pt; }}
  small {{ font-size: 6pt; color: #64748b; word-break: break-all; }}
  .hint {{ margin-bottom: 6mm; font-size: 9pt; color: #475569; }}
  @media print {{ .hint {{ display: none; }} }}
</style></head>
<body>
<p class="hint">Tekan Ctrl+P untuk mencetak. Gunting di garis putus-putus.</p>
<div class="grid">{''.join(cards)}</div>
</body></html>"""
