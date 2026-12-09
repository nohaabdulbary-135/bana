"""Generate bana's Lottie animations (bodymovin v5 JSON), brand colors only.

Usage: python make_lottie.py <out dir>
"""
import json
import math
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
    return {"ty": "tr", "p": st(list(p)), "a": st(list(a)), "s": s or st([100, 100]), "r": r if isinstance(r, dict) else st(r), "o": o or st(100)}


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


def star(r):
    """Four-point sparkle centred on (0, 0)."""
    q = r * 0.22
    return path([(0, -r, Z, Z), (q, -q, Z, Z), (r, 0, Z, Z), (q, q, Z, Z), (0, r, Z, Z), (-q, q, Z, Z), (-r, 0, Z, Z), (-q, -q, Z, Z)], closed=True)


def heart_pop():
    op = 24
    heart = path([
        (24, 40, (8, -6), (-8, -6)), (10, 19, (0, 8), (0, -5)), (17, 12, (-4, 0), (4, 0)),
        (24, 17, (-2, -3), (2, -3)), (31, 12, (-4, 0), (4, 0)), (38, 19, (0, -5), (0, 8)),
    ], closed=True)
    pop = anim((0, [100, 100]), (4, [82, 82]), (10, [118, 118]), (16, [100, 100]))
    body = group(heart, stroke(NAVY, 3), fill(TEAL, anim((4, 0), (10, 100))), transform=tr(p=(24, 26), a=(24, 26), s=pop))
    dots = []
    for n in range(6):
        ang = n * 60 - 90
        dx, dy = round(math.cos(math.radians(ang)), 4), round(math.sin(math.radians(ang)), 4)
        dot = group(ellipse(0, 0, 4), fill(TEAL), transform=tr(o=anim((6, 0), (9, 100), (20, 0))))
        dot["it"][-1]["p"] = anim((6, [24 + dx * 15, 26 + dy * 15]), (20, [24 + dx * 23, 26 + dy * 23]))
        dots.append(dot)
    return comp("heart-pop", 48, 48, op, [layer(1, dots, op), layer(2, [body], op)])


def banner_sparkles():
    op = 90
    spots = [(48, 46, 15, TEAL, 0), (272, 40, 11, WHITE, 18), (296, 118, 16, TEAL, 36), (36, 150, 11, WHITE, 54), (244, 170, 13, TEAL, 10), (128, 22, 10, WHITE, 46)]
    shapes = []
    for x, y, r, color, o in spots:
        s = anim((0, [0, 0]), (o, [0, 0]), (o + 15, [100, 100]), (o + 30, [0, 0]), (op, [0, 0]))
        shapes.append(group(star(r), fill(color), transform=tr(p=(x, y), s=s, r=anim((o, 0), (o + 30, 45)))))
    return comp("banner-sparkles", 320, 200, op, [layer(1, shapes, op)])


def scan_prescription():
    op = 60
    doc = group(rect(24, 24, 26, 34, 3), stroke(NAVY, 3))
    lines = group(path([(17, 18, Z, Z), (31, 18, Z, Z)]), path([(17, 24, Z, Z), (31, 24, Z, Z)]), path([(17, 30, Z, Z), (25, 30, Z, Z)]), stroke(NAVY, 2))
    scan = group(rect(0, 0, 24, 3, 1.5), fill(TEAL), transform=tr(o=anim((0, 0), (6, 100), (44, 100), (50, 0), (op, 0))))
    scan["it"][-1]["p"] = anim((0, [24, 10]), (50, [24, 38]), (op, [24, 38]))
    return comp("scan-prescription", 48, 48, op, [layer(1, [scan], op), layer(2, [lines, doc], op)])


def chat_typing():
    op = 42
    bubble = group(rect(24, 21, 34, 26, 10), path([(15, 33, Z, Z), (11, 41, Z, Z), (21, 34, Z, Z)]), stroke(NAVY, 3))
    dots = []
    for x, o in [(32, 0), (24, 6), (16, 12)]:  # RTL: the first dot is on the right
        d = group(ellipse(0, 0, 5), fill(TEAL))
        d["it"][-1]["p"] = anim((0, [x, 21]), (o, [x, 21]), (o + 6, [x, 16]), (o + 12, [x, 21]), (op, [x, 21]))
        dots.append(d)
    return comp("chat-typing", 48, 48, op, [layer(1, dots, op), layer(2, [bubble], op)])


def truck_drive():
    op = 36
    bob = anim((0, [0, 0, 0]), (9, [0, -1, 0]), (18, [0, 0, 0]), (27, [0, -1, 0]), (36, [0, 0, 0]))
    body = group(rect(29, 21, 18, 14, 2), rect(14, 24, 10, 8, 2), stroke(NAVY, 2.5))

    def wheel(cx):
        return group(ellipse(cx, 31, 7), path([(cx - 3, 31, Z, Z), (cx + 3, 31, Z, Z)]), stroke(TEAL, 2.5),
                     transform=tr(p=(cx, 31), a=(cx, 31), r=anim((0, 0), (op, -360))))

    speed = group(path([(41, 16, Z, Z), (46, 16, Z, Z)]), path([(42, 22, Z, Z), (47, 22, Z, Z)]), stroke(TEAL, 2),
                  transform=tr(o=anim((0, 100), (18, 0), (19, 100), (36, 0))))
    speed["it"][-1]["p"] = anim((0, [0, 0]), (18, [3, 0]), (19, [0, 0]), (36, [3, 0]))
    wheels = [wheel(14), wheel(32)]
    for w in wheels:  # linear spin so the loop is seamless
        w["it"][-1]["r"]["k"][0].update({"i": {"x": [1], "y": [1]}, "o": {"x": [0], "y": [0]}})
    return comp("truck-drive", 48, 48, op, [layer(1, [speed], op), layer(2, wheels, op), layer(3, [body], op, p=bob)])


LINEAR = {"i": {"x": [1], "y": [1]}, "o": {"x": [0], "y": [0]}}


def gear(cx, cy, d, teeth, color, opacity, turn, op):
    """Ring + dashed teeth; turning exactly one tooth pitch per loop keeps it seamless."""
    pitch = math.pi * (d + 6) / (teeth * 2)
    teeth_stroke = stroke(color, 5)
    teeth_stroke["o"] = st(opacity)
    teeth_stroke["d"] = [{"n": "d", "nm": "dash", "v": st(round(pitch, 4))}, {"n": "g", "nm": "gap", "v": st(round(pitch, 4))}]
    ring = stroke(color, 3)
    ring["o"] = st(opacity)
    spin = anim((0, 0), (op, turn))
    spin["k"][0].update(LINEAR)
    return group(group(ellipse(cx, cy, d), ring), group(ellipse(cx, cy, d + 6), teeth_stroke),
                 transform=tr(p=(cx, cy), a=(cx, cy), r=spin))


def coming_soon():
    op = 120
    cy = 112

    def lens(cx, delay):
        drop = anim((0, [0, -80]), (delay + 14, [0, 6]), (delay + 19, [0, -3]), (delay + 23, [0, 0]),
                    (106, [0, 0]), (118, [0, -30]), (119, [0, -80]))
        g = group(rect(cx, cy, 62, 42, 13), fill(TEAL, st(28)),
                  transform=tr(o=anim((0, 0), (delay + 6, 100), (108, 100), (118, 0))))
        g["it"][-1]["p"] = drop
        return g

    settle = anim((0, [100, 100]), (22, [100, 100]), (26, [104, 104]), (31, [100, 100]), (36, [103, 103]), (41, [100, 100]))
    frame = group(
        rect(78, cy, 70, 50, 16), rect(162, cy, 70, 50, 16),
        path([(113, cy - 6, Z, (4, -6)), (127, cy - 6, (-4, -6), Z)]),
        path([(43, cy - 10, Z, Z), (28, cy - 22, Z, Z)]), path([(197, cy - 10, Z, Z), (212, cy - 22, Z, Z)]),
        stroke(NAVY, 6), transform=tr(p=(120, cy), a=(120, cy), s=settle),
    )
    swoosh = group(path([(46, cy + 22, Z, (18, -4)), (110, cy - 26, (-16, 18), Z)]),
                   {"ty": "tm", "s": anim((64, 0), (80, 100)), "e": anim((58, 0), (72, 100)), "o": st(0), "m": 1},
                   stroke(TEAL, 6))
    glint_o = anim((0, 0), (76, 0), (82, 100), (104, 100), (112, 0))
    shine = group(path([(60, cy - 4, Z, (2, -9)), (74, cy - 14, (-9, 1), Z)]),
                  path([(146, cy - 4, Z, (2, -9)), (160, cy - 14, (-9, 1), Z)]),
                  stroke(TEAL, 4), transform=tr(o=glint_o))
    sparkles = []
    for x, y, r, o in [(120, 44, 8, 70), (224, 128, 6, 82), (18, 132, 7, 90)]:
        s = anim((0, [0, 0]), (o, [0, 0]), (o + 10, [100, 100]), (o + 22, [0, 0]), (op, [0, 0]))
        sparkles.append(group(star(r), fill(TEAL), transform=tr(p=(x, y), s=s, r=anim((o, 0), (o + 22, 45)))))
    gears = [gear(196, 44, 30, 8, TEAL, 45, 45, op), gear(42, 52, 20, 6, NAVY, 25, -60, op), gear(212, 178, 16, 6, NAVY, 25, 60, op)]
    return comp("coming-soon", 240, 200, op, [
        layer(1, sparkles, op), layer(2, [shine], op), layer(3, [swoosh], op),
        layer(4, [frame], op), layer(5, [lens(78, 0), lens(162, 10)], op), layer(6, gears, op),
    ])


# ── Tab bar icons ──────────────────────────────────────────────────────────────
# Drawn on the same 24-unit grid as client/src/components/icons (stroke 1.8), scaled x4 into a 96 canvas.
# Frame 0 and the last frame are the resting icon, so frame 0 doubles as the inactive state.

def tab_comp(name, op, layers):
    for lay in layers:
        lay["shapes"] = [group(*lay["shapes"], transform=tr(s=st([400, 400])))]
    return comp(name, 96, 96, op, layers)


def line(*pts):
    return path([(x, y, Z, Z) for x, y in pts])


def tab_home():
    op = 26
    squash = anim((0, [100, 100]), (4, [108, 88]), (10, [95, 108]), (15, [102, 98]), (20, [100, 100]))
    body = group(path([(3, 11, Z, Z), (12, 4, Z, Z), (21, 11, Z, Z), (21, 20, Z, Z), (3, 20, Z, Z)], closed=True),
                 stroke(NAVY, 1.8), transform=tr(p=(12, 20), a=(12, 20), s=squash))
    door = group(line((10, 20), (10, 15), (14, 15), (14, 20)), trim(anim((0, 100), (5, 0), (16, 100))),
                 stroke(TEAL, 1.8), transform=tr(p=(12, 20), a=(12, 20), s=squash))
    puff = group(ellipse(0, 0, 2.6), fill(TEAL), transform=tr(o=anim((0, 0), (8, 0), (11, 100), (22, 0)),
                                                             s=anim((8, [40, 40]), (22, [130, 130]))))
    puff["it"][-1]["p"] = anim((8, [17, 6]), (22, [18.5, 1.5]))
    return tab_comp("tab-home", op, [layer(1, [puff], op), layer(2, [door, body], op)])


def tab_store():
    op = 28
    tiles = []
    for n, (x, y, teal) in enumerate([(16.5, 7.5, True), (7.5, 7.5, False), (16.5, 16.5, False), (7.5, 16.5, False)]):
        o = n * 3
        pop = anim((0, [100, 100]), (o + 2, [100, 100]), (o + 5, [70, 70]), (o + 10, [115, 115]), (o + 15, [100, 100]))
        paint = fill(TEAL) if teal else stroke(NAVY, 1.8)
        # A square turned 90 degrees looks the same, so the spin ends on the resting pose.
        spin = anim((0, 0), (o + 4, 0), (o + 15, 90)) if teal else st(0)
        tiles.append(group(rect(x, y, 7, 7, 1.5), paint, transform=tr(p=(x, y), a=(x, y), s=pop, r=spin)))
    return tab_comp("tab-store", op, [layer(1, tiles, op)])


def tab_cart():
    op = 30
    roll = anim((0, [0, 0]), (6, [2, 0]), (14, [-1.5, 0]), (20, [0.5, 0]), (24, [0, 0]))
    land = anim((0, [100, 100]), (12, [100, 100]), (15, [104, 93]), (19, [100, 100]))
    basket = group(line((3, 4), (5, 4)), path([(5, 4, Z, Z), (7.4, 15.2, Z, (0.2, 1)), (9.4, 16.8, (-1, 0), Z), (17.1, 16.8, Z, (1, 0)),
                                             (19.1, 15.3, (-0.2, 0.9), Z), (21, 8, Z, Z), (6, 8, Z, Z)]),
                   stroke(NAVY, 1.8), transform=tr(p=(12, 20), a=(12, 20), s=land))
    wheels = group(ellipse(10, 20, 3.4), ellipse(18, 20, 3.4), fill(TEAL), transform=tr(p=(12, 20), a=(12, 20), s=land))
    item = group(rect(0, 0, 5, 4, 1.2), fill(TEAL), transform=tr(o=anim((0, 0), (3, 0), (5, 100), (18, 100), (24, 0))))
    item["it"][-1]["p"] = anim((3, [13.5, -1]), (13, [13.5, 11]), (op, [13.5, 11]))
    rolling = [group(item), group(basket, wheels)]
    for g in rolling:
        g["it"][-1]["p"] = roll
    return tab_comp("tab-cart", op, [layer(1, [rolling[0]], op), layer(2, [rolling[1]], op)])


def tab_orders():
    op = 34
    bump = anim((0, [100, 100]), (3, [94, 104]), (9, [103, 98]), (14, [100, 100]))
    sheet = group(rect(12, 12, 14, 18, 2), stroke(NAVY, 1.8), transform=tr(p=(12, 21), a=(12, 21), s=bump))
    l1 = group(line((9, 8), (15, 8)), trim(anim((0, 100), (3, 0), (11, 100))), stroke(TEAL, 1.8))
    l2 = group(line((9, 12), (15, 12)), trim(anim((0, 100), (6, 0), (14, 100))), stroke(TEAL, 1.8))
    check = group(line((9.5, 16.2), (11.3, 17.8), (14.8, 14.6)), trim(anim((0, 0), (13, 0), (19, 100))), stroke(TEAL, 1.8),
                  transform=tr(o=anim((0, 0), (12, 0), (13, 100), (27, 100), (32, 0))))
    return tab_comp("tab-orders", op, [layer(1, [check, l1, l2], op), layer(2, [sheet], op)])


def tab_account():
    op = 28
    bob = anim((0, [12, 8]), (5, [12, 5.6]), (11, [12, 8.8]), (15, [12, 7.7]), (19, [12, 8]))
    head = group(ellipse(0, 0, 8), stroke(TEAL, 1.8))
    head["it"][-1]["p"] = bob
    shoulders = group(path([(4, 21, Z, (0, -4.4)), (12, 13, (-4.4, 0), (4.4, 0)), (20, 21, (0, -4.4), Z)]), stroke(NAVY, 1.8),
                      transform=tr(p=(12, 21), a=(12, 21), s=anim((0, [100, 100]), (5, [106, 94]), (11, [97, 103]), (16, [100, 100]))))
    spark = group(star(2.4), fill(TEAL), transform=tr(p=(18.8, 4.2), s=anim((0, [0, 0]), (7, [0, 0]), (12, [120, 120]), (16, [100, 100]), (22, [0, 0])),
                                                       r=anim((7, 0), (22, 90))))
    return tab_comp("tab-account", op, [layer(1, [spark], op), layer(2, [head, shoulders], op)])


# ── Store flow (lens configurator + cart) ─────────────────────────────────────────

def cart_success():
    """Played once after "add to cart": ring draws, teal check strokes in, a pop and sparkles; holds on the check."""
    op = 60
    ring = group(ellipse(60, 60, 84), trim(anim((0, 0), (16, 100))), stroke(NAVY, 6))
    check = group(line((40, 61), (54, 75), (82, 46)), trim(anim((14, 0), (28, 100))), stroke(TEAL, 8))
    pop = anim((0, [100, 100]), (28, [100, 100]), (32, [110, 110]), (38, [100, 100]))
    body = group(ring, check, transform=tr(p=(60, 60), a=(60, 60), s=pop))
    sparkles = []
    for x, y, r, o in [(18, 26, 7, 28), (102, 22, 9, 30), (106, 96, 6, 33), (16, 92, 8, 31)]:
        s = anim((0, [0, 0]), (o, [0, 0]), (o + 8, [100, 100]), (o + 18, [0, 0]))
        sparkles.append(group(star(r), fill(TEAL), transform=tr(p=(x, y), s=s, r=anim((o, 0), (o + 18, 45)))))
    return comp("cart-success", 120, 120, op, [layer(1, sparkles, op), layer(2, [body], op)])


def eye_rx():
    """Prescription step: an eye glances right and left, blinks, then a teal sparkle."""
    op = 96
    almond = path([(10, 40, (20, 22), (20, -22)), (86, 40, (-20, -22), (-20, 22))], closed=True)
    look = anim((0, [48, 41]), (16, [48, 41]), (26, [41, 41]), (40, [41, 41]), (50, [55, 41]), (62, [55, 41]), (72, [48, 41]))
    iris = group(group(ellipse(0, 0, 26), fill(TEAL)), group(ellipse(0, 0, 10), fill(NAVY)),
                 group(ellipse(4, -4, 4), fill(WHITE)))
    iris["it"][-1]["p"] = look
    blink = anim((0, [100, 100]), (76, [100, 100]), (80, [100, 6]), (84, [100, 100]))
    eye = group(iris, group(almond, stroke(NAVY, 5)), transform=tr(p=(48, 40), a=(48, 40), s=blink))
    s = anim((0, [0, 0]), (84, [0, 0]), (89, [110, 110]), (95, [0, 0]))
    spark = group(star(7), fill(TEAL), transform=tr(p=(84, 14), s=s, r=anim((84, 0), (95, 45))))
    return comp("eye-rx", 96, 80, op, [layer(1, [spark], op), layer(2, [eye], op)])


def lens_layers():
    """Lens step headers: coating layers drop into the lens one by one, a glint sweeps, then they lift away (loops)."""
    op = 96
    lens = group(rect(60, 42, 76, 54, 20), stroke(NAVY, 5))
    layers = []
    for n in range(3):
        d = n * 10
        g = group(rect(0, 0, 76 - 14 * n, 54 - 10 * n, 20 - 3 * n), fill(TEAL, st(30)),
                  transform=tr(o=anim((0, 0), (d + 4, 0), (d + 12, 100), (78, 100), (88, 0))))
        g["it"][-1]["p"] = anim((d, [60, 4]), (d + 14, [60, 42]), (op, [60, 42]))
        layers.append(g)
    glint = group(path([(36, 34, Z, (2, -9)), (50, 24, (-9, 1), Z)]), trim(anim((40, 0), (50, 100))), stroke(WHITE, 4),
                  transform=tr(o=anim((40, 100), (70, 100), (78, 0))))
    return comp("lens-layers", 120, 80, op, [layer(1, [glint], op), layer(2, layers, op), layer(3, [lens], op)])


def bell_ring():
    """Notifications empty state: the bell swings, its teal clapper follows a beat later, then it rests (loops)."""
    op = 84
    swing = anim((0, 0), (8, 16), (16, -13), (24, 9), (32, -5), (40, 0), (op, 0))
    lag = anim((0, 0), (3, 0), (11, -20), (19, 16), (27, -10), (35, 6), (44, 0), (op, 0))
    body = group(path([(15, 33, Z, Z), (15, 22, Z, (0, -7)), (24, 12, (-7, 0), (7, 0)), (33, 22, (0, -7), Z), (33, 33, Z, Z)]),
                 line((10, 33), (38, 33)), line((24, 8), (24, 12)), stroke(NAVY, 3), transform=tr(p=(24, 8), a=(24, 8), r=swing))
    clapper = group(group(ellipse(24, 38, 7), fill(TEAL)), transform=tr(p=(24, 8), a=(24, 8), r=lag))
    return comp("bell-ring", 48, 48, op, [layer(1, [body], op), layer(2, [clapper], op)])


out = Path(sys.argv[1])
out.mkdir(parents=True, exist_ok=True)
builders = [
    ("glasses-loader", glasses_loader), ("hero-glasses", hero_glasses), ("blink-empty", blink_empty), ("brand-mark", brand_mark),
    ("heart-pop", heart_pop), ("banner-sparkles", banner_sparkles), ("scan-prescription", scan_prescription),
    ("chat-typing", chat_typing), ("truck-drive", truck_drive), ("coming-soon", coming_soon),
    ("tab-home", tab_home), ("tab-store", tab_store), ("tab-cart", tab_cart), ("tab-orders", tab_orders), ("tab-account", tab_account),
    ("cart-success", cart_success), ("eye-rx", eye_rx), ("lens-layers", lens_layers),
    ("bell-ring", bell_ring),
]
for name, build in builders:
    data = build()
    assert data["op"] > data["ip"] and data["fr"] == 30 and data["layers"]
    (out / f"{name}.json").write_text(json.dumps(data, separators=(",", ":")), encoding="utf-8")
    print(name, (out / f"{name}.json").stat().st_size, "bytes")
