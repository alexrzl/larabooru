"""Генерация стилизованных аватарок для тестовых пользователей (dev-данные).

Не копирайт-арт: градиент в палитре героя + монограмма + простая эмблема.
Результат кладётся в `storage/app/media/avatars/<handle>.png`, откуда его читает
`GET /media/...` (медиа-диск `media`, см. ADR-0005/ADR-0019).

Использование (из `larabooru.develop`):
    python database/seeders/generate-hero-avatars.py

Аватарки — заглушки: настоящий арт можно положить файлами с теми же именами,
БД менять не нужно (`user_profiles.avatar_path = avatars/<handle>.png`).
"""

import os
from PIL import Image, ImageDraw, ImageFont

OUT = os.path.join(
    os.path.dirname(os.path.abspath(__file__)), "..", "..", "storage", "app", "media", "avatars"
)
SIZE = 512
FRAME_INSET = 14

FONT_CANDIDATES = [
    r"C:\Windows\Fonts\arialbd.ttf",
    r"C:\Windows\Fonts\segoeuib.ttf",
    r"C:\Windows\Fonts\seguisb.ttf",
    "/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf",
]


def load_font(size: int) -> ImageFont.FreeTypeFont:
    for path in FONT_CANDIDATES:
        if os.path.exists(path):
            return ImageFont.truetype(path, size)
    return ImageFont.load_default(size)


def gradient(top: tuple, bottom: tuple) -> Image.Image:
    img = Image.new("RGB", (SIZE, SIZE), top)
    draw = ImageDraw.Draw(img)
    for y in range(SIZE):
        t = y / (SIZE - 1)
        color = tuple(int(top[i] + (bottom[i] - top[i]) * t) for i in range(3))
        draw.line([(0, y), (SIZE, y)], fill=color)
    return img


def frame(img: Image.Image, color: tuple) -> None:
    draw = ImageDraw.Draw(img)
    draw.rounded_rectangle(
        [FRAME_INSET, FRAME_INSET, SIZE - FRAME_INSET, SIZE - FRAME_INSET],
        radius=28,
        outline=color,
        width=5,
    )


def monogram(img: Image.Image, letter: str) -> None:
    draw = ImageDraw.Draw(img, "RGBA")
    font = load_font(215)
    box = draw.textbbox((0, 0), letter, font=font)
    w, h = box[2] - box[0], box[3] - box[1]
    draw.text(
        ((SIZE - w) / 2 - box[0], 70 - box[1] + (215 - h) / 2),
        letter,
        font=font,
        fill=(255, 255, 255, 240),
    )


def emblem(draw: ImageDraw.ImageDraw, kind: str) -> None:
    """Эмблема в нижней трети, ширина ~200 px, светлый оттенок палитры."""
    cx, cy = SIZE / 2, 372.0
    light = (245, 245, 250, 225)
    dark = (25, 30, 40, 235)

    if kind == "wing":
        for side in (-1, 1):
            pts = [
                (cx, cy + 26),
                (cx + side * 34, cy - 6),
                (cx + side * 92, cy - 40),
                (cx + side * 84, cy + 6),
                (cx + side * 46, cy + 32),
            ]
            draw.polygon(pts, fill=light)
    elif kind == "bolt":
        pts = [(cx + 16, cy - 58), (cx - 26, cy + 2), (cx + 2, cy + 2),
               (cx - 16, cy + 58), (cx + 30, cy - 8), (cx + 2, cy - 8)]
        draw.polygon(pts, fill=light)
    elif kind == "skull":
        draw.ellipse([cx - 42, cy - 48, cx + 42, cy + 22], fill=light)
        draw.rectangle([cx - 30, cy + 14, cx + 30, cy + 44], fill=light)
        for dx in (-19, 19):
            draw.ellipse([cx + dx - 12, cy - 24, cx + dx + 12, cy + 2], fill=dark)
        for i in range(-2, 3):
            x = cx + i * 11
            draw.line([(x, cy + 20), (x, cy + 42)], fill=dark, width=3)
    elif kind == "axe":
        draw.line([(cx - 42, cy + 52), (cx + 34, cy - 42)], fill=(232, 222, 200, 240), width=14)
        draw.polygon([(cx + 12, cy - 58), (cx + 76, cy - 24), (cx + 32, cy + 10), (cx + 2, cy - 18)],
                     fill=light)
        draw.polygon([(cx - 52, cy + 60), (cx - 84, cy + 32), (cx - 44, cy + 14), (cx - 18, cy + 42)],
                     fill=light)
    elif kind == "bow":
        draw.arc([cx - 68, cy - 62, cx + 68, cy + 62], start=305, end=55,
                 fill=(232, 222, 200, 240), width=9)
        draw.line([(cx + 52, cy - 40), (cx + 52, cy + 40)], fill=(232, 222, 200, 240), width=4)
        draw.line([(cx - 58, cy), (cx + 72, cy)], fill=light, width=6)
        draw.polygon([(cx + 72, cy), (cx + 50, cy - 11), (cx + 50, cy + 11)], fill=light)
    elif kind == "crown":
        draw.polygon([
            (cx - 70, cy + 32), (cx - 70, cy - 24), (cx - 35, cy + 2),
            (cx, cy - 46), (cx + 35, cy + 2), (cx + 70, cy - 24), (cx + 70, cy + 32),
        ], fill=light)
        draw.rectangle([cx - 70, cy + 32, cx + 70, cy + 52], fill=light)
        for dx in (-70, -35, 0, 35, 70):
            draw.ellipse([cx + dx - 6, cy + 38, cx + dx + 6, cy + 50], fill=(176, 132, 36, 255))


HEROES = [
    ("raziel", "R", "wing", (27, 36, 64), (111, 75, 138), (190, 205, 255)),
    ("solmyr", "S", "bolt", (15, 42, 85), (63, 127, 214), (220, 235, 255)),
    ("sandro", "S", "skull", (16, 26, 18), (31, 74, 46), (200, 230, 205)),
    ("crag_hack", "C", "axe", (58, 20, 16), (138, 59, 30), (255, 210, 180)),
    ("gelu", "G", "bow", (18, 38, 26), (79, 122, 58), (215, 240, 200)),
    ("catherine", "C", "crown", (58, 42, 16), (184, 134, 43), (255, 235, 190)),
]


def main() -> None:
    os.makedirs(OUT, exist_ok=True)

    for handle, letter, kind, top, bottom, tint in HEROES:
        img = gradient(top, bottom)
        monogram(img, letter)
        draw = ImageDraw.Draw(img, "RGBA")
        emblem(draw, kind)
        frame(img, tint)
        path = os.path.join(OUT, f"{handle}.png")
        img.save(path, "PNG", optimize=True)
        print(f"{handle}: {os.path.getsize(path) // 1024} KB -> {path}")


if __name__ == "__main__":
    main()