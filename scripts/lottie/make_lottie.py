"""Generate bana's Lottie animations (bodymovin v5 JSON), brand colors only.

Usage: python make_lottie.py <out dir>
"""
import json
import sys
from pathlib import Path

NAVY = [0.1216, 0.2275, 0.4196, 1]
TEAL = [0.2941, 0.7647, 0.7765, 1]
WHITE = [1, 1, 1, 1]
EASE = {"i": {"x": [0.42], "y": [1]}, "o": {"x": [0.58], "y": [0]}}
K = 0.5523  # cubic handle length for a quarter circle


def st(v):
    return {"a": 0, "k": v}


def anim(*frames):
    """frames: (t, value) pairs; eased between them."""
    out = []
    for n, (t, v) in enumerate(frames):
        v = v if isinstance(v, list) else [v]
        kf = {"t": t, "s": v}
        if n < len(frames) - 1:
            kf.update(EASE)
        out.append(kf)
    return {"a": 1, "k": out}


def tr(p=(0, 0), a=(0, 0), s=None, o=None, r=0):
    return {"ty": "tr", "p": st(list(p)), "a": st(list(a)), "s": s or st([100, 100]), "r": st(r), "o": o or st(100)}


def stroke(color, w, cap=2):
    return {"ty": "st", "c": st(color), "o": st(100), "w": st(w), "lc": cap, "lj": 2}


def fill(color, o=None):
    return {"ty": "fl", "c": st(color), "o": o or st(100), "r": 1}


def rect(cx, cy, w, h, r):
    return {"ty": "rc", "p": st([cx, cy]), "s": st([w, h]), "r": st(r)}


def ellipse(cx, cy, d):
    return {"ty": "el", "p": st([cx, cy]), "s": st([d, d])}


def path(vertices, closed=False):
    """vertices: list of (x, y, in_handle, out_handle) with relative handles."""
    return {"ty": "sh", "ks": st({
        "v": [[x, y] for x, y, _, _ in vertices],
        "i": [list(i) for _, _, i, _ in vertices],
        "o": [list(o) for _, _, _, o in vertices],
        "c": closed,
    })}


def trim(end):
    return {"ty": "tm", "s": st(0), "e": end, "o": st(0), "m": 1}


def group(*items, transform=None):
    return {"ty": "gr", "it": list(items) + [transform or tr()]}


def layer(ind, shapes, op, p=(0, 0), o=None, **extra):
    ks = {"o": o or st(100), "r": st(0), "p": p if isinstance(p, dict) else st([*p, 0]), "a": st([0, 0, 0]), "s": st([100, 100, 100])}
    return {"ddd": 0, "ind": ind, "ty": 4, "sr": 1, "ks": ks, "ao": 0, "shapes": shapes, "ip": 0, "op": op, "st": 0, "bm": 0, **extra}


def comp(name, w, h, op, layers):
    return {"v": "5.7.4", "fr": 30, "ip": 0, "op": op, "w": w, "h": h, "nm": name, "ddd": 0, "assets": [], "layers": layers}


Z = (0, 0)


def glasses_paths(color, width, lx, rx, cy, lw, lh, r):
    bridge = path([(lx + lw / 2, cy - 4, Z, (3, -5)), (rx - lw / 2, cy - 4, (-3, -5), Z)])
    return group(rect(lx, cy, lw, lh, r), rect(rx, cy, lw, lh, r), bridge, stroke(color, width))


def glasses_loader():
    op = 60
    bob = anim((0, [0, 2, 0]), (30, [0, -2, 0]), (60, [0, 2, 0]))
    shine_x = anim((8, -30), (44, 150))
    shine = group(
        {"ty": "rc", "p": st([0, 30]), "s": st([10, 80]), "r": st(0)},
        fill(TEAL, st(85)),
        transform=tr(p=(0, 0), r=22),
    )
    shine["it"][-1]["p"] = {"a": 1, "k": [{"t": 8, "s": [-30, 0], **EASE}, {"t": 44, "s": [150, 0]}]}
    lenses_matte = group(rect(35, 30, 38, 26, 11), rect(85, 30, 38, 26, 11), fill(NAVY))
    # Layer 2 (td) is the alpha matte for layer 3 (tt): the shine only shows inside the lenses.
    return comp("glasses-loader", 120, 60, op, [
        layer(1, [glasses_paths(NAVY, 4, 35, 85, 30, 38, 26, 11)], op, p=bob),
        layer(2, [lenses_matte], op, p=bob, td=1),
        layer(3, [shine], op, p=bob, tt=1),
    ])


def hero_glasses():
    op = 120
    draw = anim((0, 0), (36, 100))
    outline = group(
        ellipse(70, 64, 76), ellipse(170, 64, 76),
        path([(108, 60, Z, (6, -10)), (132, 60, (-6, -10), Z)]),
        path([(32, 56, Z, Z), (14, 40, Z, Z)]),
        path([(208, 56, Z, Z), (226, 40, Z, Z)]),
        trim(draw), stroke(WHITE, 6),
    )
    pulse = anim((36, 0), (54, 100), (78, 30), (100, 100), (120, 0))
    glint = group(
        path([(52, 54, Z, (2, -9)), (66, 44, (-9, 1), Z)]),
        path([(152, 54, Z, (2, -9)), (166, 44, (-9, 1), Z)]),
        stroke(TEAL, 5),
        transform=tr(o=pulse),
    )
    return comp("hero-glasses", 240, 120, op, [layer(1, [glint], op), layer(2, [outline], op)])


def blink_empty():
    op = 75
    blink = anim((0, [100, 100]), (38, [100, 100]), (43, [100, 12]), (48, [100, 100]), (75, [100, 100]))

    def lens(cx):
        g = group(rect(cx, 40, 38, 26, 11), stroke(NAVY, 4), transform=tr(p=(cx, 40), a=(cx, 40), s=blink))
        return g

    bridge = group(path([(54, 36, Z, (3, -5)), (66, 36, (-3, -5), Z)]), stroke(NAVY, 4))
    sparkle_s = anim((0, [0, 0]), (50, [0, 0]), (58, [100, 100]), (68, [0, 0]), (75, [0, 0]))
    star = path([(0, -9, Z, Z), (2, -2, Z, Z), (9, 0, Z, Z), (2, 2, Z, Z), (0, 9, Z, Z), (-2, 2, Z, Z), (-9, 0, Z, Z), (-2, -2, Z, Z)], closed=True)
    sparkle = group(star, fill(TEAL), transform=tr(p=(104, 18), s=sparkle_s))
    return comp("blink-empty", 120, 80, op, [layer(1, [sparkle], op), layer(2, [lens(35), lens(85), bridge], op)])


def brand_mark():
    op = 75
    k72, k62, k96 = K * 72, K * 62, K * 96
    stem_bowl = group(
        path([(70, 30, Z, Z), (70, 410, Z, Z)]),
        path([(70, 52, Z, Z), (228, 52, Z, (k72, 0)), (300, 124, (0, -k72), (0, k72)), (228, 196, (k72, 0), Z), (70, 196, Z, Z)]),
        trim(anim((0, 0), (24, 100))), stroke(NAVY, 44, cap=1),
    )
    frame = group(
        group(path([(92, 222, Z, Z), (604, 222, Z, Z), (604, 244, Z, Z)]), stroke(NAVY, 30, cap=3)),
        group(path([(346, 270, Z, (14.67, -13.33)), (392, 270, (-16, -13.33), Z)]), stroke(NAVY, 22)),
        group(ellipse(490, 314, 176), stroke(NAVY, 30)),
        trim(anim((10, 0), (36, 100))),
    )
    left_lens_path = path([
        (92, 222, Z, Z), (266, 222, Z, (k62, 0)), (328, 284, (0, -k62), Z),
        (328, 294, Z, (0, k96)), (232, 390, (k96, 0), Z), (92, 390, Z, Z),
    ], closed=True)
    left_lens = [
        group(left_lens_path, trim(anim((6, 0), (30, 100))), stroke(NAVY, 40)),
        group(left_lens_path, fill(TEAL, anim((28, 0), (44, 100)))),
    ]
    glint = group(
        path([(524, 344, Z, (-8, 16)), (472, 368, (18, 2), Z)]), stroke(TEAL, 16),
        transform=tr(o=anim((48, 0), (62, 100))),
    )
    return comp("brand-mark", 640, 440, op, [layer(1, [glint], op), layer(2, left_lens, op), layer(3, [frame, stem_bowl], op)])


out = Path(sys.argv[1])
out.mkdir(parents=True, exist_ok=True)
for name, build in [("glasses-loader", glasses_loader), ("hero-glasses", hero_glasses), ("blink-empty", blink_empty), ("brand-mark", brand_mark)]:
    data = build()
    assert data["op"] > data["ip"] and data["fr"] == 30 and data["layers"]
    (out / f"{name}.json").write_text(json.dumps(data, separators=(",", ":")), encoding="utf-8")
    print(name, (out / f"{name}.json").stat().st_size, "bytes")
