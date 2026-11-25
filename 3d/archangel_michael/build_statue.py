"""
Archangel Michael statue -> multi-part model for 2-colour printing
(white body + gold wings / sword / shield) on Elegoo Centauri Carbon + CANVAS.

The figure is sculpted procedurally with signed distance fields (SDF),
meshed with marching cubes, and exported as STL parts plus an
Orca/Elegoo-Slicer compatible multi-part 3MF (see export_3mf.py).

Coordinates (mm): Z up, figure faces -Y, statue base centred at X=Y=0, Z=0 on bed.
"""
import math
import sys
import numpy as np
from skimage import measure
import trimesh

RES = float(sys.argv[1]) if len(sys.argv) > 1 else 0.4  # voxel size, mm
FAR = np.float32(1e3)

# ----------------------------------------------------------------------------- grid
X0, X1 = -62.0, 62.0
Y0, Y1 = -46.0, 46.0
Z0, Z1 = -1.0, 184.0
xs = np.arange(X0, X1 + RES, RES, dtype=np.float32)
ys = np.arange(Y0, Y1 + RES, RES, dtype=np.float32)
zs = np.arange(Z0, Z1 + RES, RES, dtype=np.float32)
SHAPE = (len(xs), len(ys), len(zs))
print("grid", SHAPE, f"{np.prod(SHAPE)/1e6:.1f}M voxels")


def new_field():
    return np.full(SHAPE, FAR, dtype=np.float32)


def sl(lo, hi, axis):
    a, o = (xs, X0) if axis == 0 else (ys, Y0) if axis == 1 else (zs, Z0)
    i0 = max(0, int(math.floor((lo - o) / RES)))
    i1 = min(len(a), int(math.ceil((hi - o) / RES)) + 1)
    return slice(i0, i1)


def local_coords(bmin, bmax):
    sx, sy, sz = sl(bmin[0], bmax[0], 0), sl(bmin[1], bmax[1], 1), sl(bmin[2], bmax[2], 2)
    X = xs[sx][:, None, None]
    Y = ys[sy][None, :, None]
    Z = zs[sz][None, None, :]
    return (sx, sy, sz), (X, Y, Z)


def smin(a, b, k):
    if k <= 0:
        return np.minimum(a, b)
    h = np.maximum(k - np.abs(a - b), 0.0) / k
    return np.minimum(a, b) - h * h * k * 0.25


def add(field, fn, bmin, bmax, k=0.0):
    """Union primitive fn(X,Y,Z) into field inside bbox (bbox must include shape + k)."""
    idx, P = local_coords(bmin, bmax)
    d = np.broadcast_to(fn(*P), field[idx].shape).astype(np.float32)
    field[idx] = smin(field[idx], d, k)


# ----------------------------------------------------------------------------- primitives
def length(*c):
    return np.sqrt(sum(ci * ci for ci in c))


def sphere(c, r):
    return lambda X, Y, Z: length(X - c[0], Y - c[1], Z - c[2]) - r


def ellipsoid(c, r):
    def f(X, Y, Z):
        px, py, pz = (X - c[0]) / r[0], (Y - c[1]) / r[1], (Z - c[2]) / r[2]
        k0 = length(px, py, pz)
        k1 = length(px / r[0], py / r[1], pz / r[2])
        return k0 * (k0 - 1.0) / np.maximum(k1, 1e-6)
    return f


def round_cone_eval(X, Y, Z, a, b, r1, r2):
    a = np.asarray(a, np.float32); b = np.asarray(b, np.float32)
    ba = b - a
    l2 = float(ba @ ba)
    rr = r1 - r2
    a2 = l2 - rr * rr
    il2 = 1.0 / l2
    pax, pay, paz = X - a[0], Y - a[1], Z - a[2]
    y = pax * ba[0] + pay * ba[1] + paz * ba[2]
    z = y - l2
    qx, qy, qz = pax * l2 - ba[0] * y, pay * l2 - ba[1] * y, paz * l2 - ba[2] * y
    x2 = qx * qx + qy * qy + qz * qz
    y2 = y * y * l2
    z2 = z * z * l2
    k = math.copysign(1.0, rr) * rr * rr * x2
    d_top = np.sqrt(x2 + z2) * il2 - r2
    d_bot = np.sqrt(x2 + y2) * il2 - r1
    d_mid = (np.sqrt(x2 * a2 * il2) + y * rr) * il2 - r1
    return np.where(np.sign(z) * a2 * z2 > k, d_top,
                    np.where(np.sign(y) * a2 * y2 < k, d_bot, d_mid))


def round_cone(a, b, r1, r2):
    return lambda X, Y, Z: round_cone_eval(X, Y, Z, a, b, r1, r2)


def rbox(c, h, r=0.0, rot=None):
    """Rounded box, half sizes h, optional 3x3 rotation (world->local)."""
    def f(X, Y, Z):
        px, py, pz = X - c[0], Y - c[1], Z - c[2]
        if rot is not None:
            R = rot
            px, py, pz = (R[0, 0] * px + R[0, 1] * py + R[0, 2] * pz,
                          R[1, 0] * px + R[1, 1] * py + R[1, 2] * pz,
                          R[2, 0] * px + R[2, 1] * py + R[2, 2] * pz)
        qx, qy, qz = np.abs(px) - h[0] + r, np.abs(py) - h[1] + r, np.abs(pz) - h[2] + r
        out = length(np.maximum(qx, 0), np.maximum(qy, 0), np.maximum(qz, 0))
        inside = np.minimum(np.maximum(qx, np.maximum(qy, qz)), 0)
        return out + inside - r
    return f


def cyl_z(c, r, z0, z1, rr=0.0):
    def f(X, Y, Z):
        dr = length(X - c[0], Y - c[1]) - r + rr
        dz = np.abs(Z - (z0 + z1) / 2) - (z1 - z0) / 2 + rr
        return np.minimum(np.maximum(dr, dz), 0) + length(np.maximum(dr, 0), np.maximum(dz, 0)) - rr
    return f


def rot_xyz(ax, ay, az):
    ax, ay, az = map(math.radians, (ax, ay, az))
    Rx = np.array([[1, 0, 0], [0, math.cos(ax), -math.sin(ax)], [0, math.sin(ax), math.cos(ax)]])
    Ry = np.array([[math.cos(ay), 0, math.sin(ay)], [0, 1, 0], [-math.sin(ay), 0, math.cos(ay)]])
    Rz = np.array([[math.cos(az), -math.sin(az), 0], [math.sin(az), math.cos(az), 0], [0, 0, 1]])
    return (Rz @ Ry @ Rx).T  # world->local


rng = np.random.default_rng(7)

# ============================================================================= WHITE BODY
white = new_field()

# --- plinth (round base, like the photo) -------------------------------------
add(white, cyl_z((0, 0), 40.0, 0.0, 5.0, rr=1.2), (-42, -42, -1), (42, 42, 7))
add(white, cyl_z((0, 0), 37.5, 3.0, 8.0, rr=1.0), (-40, -40, 1), (40, 40, 10), k=1.0)

# --- rocks --------------------------------------------------------------------
add(white, cyl_z((0, 0), 33.0, 6.0, 12.5, rr=2.0), (-36, -36, 4), (36, 36, 15), k=2.0)
rock_specs = []
for i in range(16):
    ang = rng.uniform(0, 2 * math.pi)
    rad = rng.uniform(6, 25)
    c = (rad * math.cos(ang), rad * math.sin(ang), rng.uniform(11, 15))
    h = (rng.uniform(6, 10), rng.uniform(5, 9), rng.uniform(3, 5.5))
    rock_specs.append((c, h))
# solid ledges under the feet and sword tip
rock_specs += [((-9, -6, 15.5), (8, 8, 3.5)), ((9, -4, 15.5), (8, 8, 3.5)),
               ((-17, -12, 15.0), (6, 6, 3.0)), ((0, 4, 15), (12, 10, 4))]
for c, h in rock_specs:
    R = rot_xyz(rng.uniform(-14, 14), rng.uniform(-14, 14), rng.uniform(0, 90))
    # keep rocks inside the plinth radius
    cr = math.hypot(c[0], c[1])
    if cr + max(h[0], h[1]) > 34:
        s = (34 - max(h[0], h[1])) / max(cr, 1e-3)
        c = (c[0] * s, c[1] * s, c[2])
    m = max(h) * 1.8 + 3
    add(white, rbox(c, h, r=2.0, rot=R), (c[0] - m, c[1] - m, c[2] - m), (c[0] + m, c[1] + m, c[2] + m), k=2.5)

# --- legs ---------------------------------------------------------------------
for s, fy in ((-1, -5.0), (1, -3.0)):
    x = 9.0 * s
    add(white, ellipsoid((x, fy - 4, 20.5), (4.6, 8.0, 3.6)), (x - 8, fy - 15, 14), (x + 8, fy + 6, 27), k=1.5)  # sandal/foot
    add(white, round_cone((x, fy + 1, 22.5), (x * 0.95, -1.0, 44), 5.2, 5.6), (x - 12, -16, 15), (x + 12, 10, 52), k=1.5)  # greave
    add(white, ellipsoid((x * 1.02, 0.5, 33), (5.8, 6.2, 8.5)), (x - 10, -10, 22), (x + 10, 10, 44), k=2.0)  # calf
    add(white, ellipsoid((x * 1.0, -1.0, 43.5), (6.2, 6.0, 2.0)), (x - 10, -10, 38), (x + 10, 8, 49), k=1.0)  # greave rim
    add(white, sphere((x * 0.95, -2.2, 45.5), 5.0), (x - 9, -10, 38), (x + 9, 6, 53), k=1.5)  # knee
    add(white, round_cone((x * 0.95, -1.5, 46), (x * 0.78, 0.0, 63), 5.6, 7.6), (x - 13, -12, 38), (x + 13, 11, 73), k=2.5)  # thigh

# --- pteruges skirt with strips -----------------------------------------------
def skirt(X, Y, Z):
    th = np.arctan2(Y, X)
    t = np.clip((Z - 55.0) / 18.0, 0, 1)
    r = 15.0 - 1.8 * t + 0.55 * np.cos(16 * th) + 0.35 * (np.mod(Z, 6.0) < 1.0)
    d = length(X / 1.0, Y / 0.72) - r
    return np.maximum(d, np.abs(Z - 64.0) - 9.0)
add(white, skirt, (-20, -16, 52), (20, 16, 76), k=1.0)
add(white, ellipsoid((0, 0.5, 74.5), (14.2, 10.8, 2.4)), (-18, -14, 70), (18, 14, 79), k=0.8)  # belt

# --- torso / cuirass ------------------------------------------------------------
add(white, ellipsoid((0, 0.5, 88), (14, 9.8, 16)), (-18, -14, 68), (18, 14, 108), k=3.0)
for s in (-1, 1):
    add(white, ellipsoid((6.2 * s, -4.5, 94), (7.0, 5.2, 6.2)), (6.2 * s - 10, -13, 85), (6.2 * s + 10, 3, 103), k=2.0)
add(white, ellipsoid((0, -5.6, 81), (8.5, 4.6, 8.0)), (-11, -13, 71), (11, 1, 91), k=2.5)
# ornament ridges on cuirass (raised scroll lines)
for z in (78.0, 82.5):
    add(white, ellipsoid((0, -8.6, z), (6.5, 1.3, 0.7)), (-9, -12, z - 3), (9, -5, z + 3), k=0.6)
add(white, round_cone((0, -9.7, 86), (0, -9.4, 98), 0.8, 0.8), (-3, -13, 83), (3, -6, 101), k=0.6)

# --- shoulders & arms -----------------------------------------------------------
for s in (-1, 1):
    add(white, ellipsoid((15.5 * s, -0.5, 99.5), (6.8, 7.2, 5.6)), (15.5 * s - 10, -11, 91), (15.5 * s + 10, 10, 108), k=2.0)
    add(white, round_cone((16 * s, 0, 99), (19.5 * s, -3.5, 86), 4.9, 4.2), (16 * s - 10, -11, 79), (16 * s + 10, 8, 107), k=1.5)
# right arm (sword arm, -X)
add(white, round_cone((-19.5, -3.5, 86), (-17.5, -9.5, 80), 4.2, 3.7), (-27, -16, 73), (-10, 4, 93), k=1.5)
add(white, ellipsoid((-17.0, -12.0, 78.2), (4.4, 4.6, 4.9)), (-24, -19, 71), (-10, -5, 86), k=1.2)  # fist
add(white, ellipsoid((-18.6, -6.8, 83), (4.3, 4.3, 3.0)), (-25, -13, 78), (-12, 0, 88), k=1.0)  # bracer
# left arm (shield arm, +X)
add(white, round_cone((19.5, -3.5, 86), (20, -10, 80.5), 4.2, 3.7), (12, -16, 74), (28, 4, 93), k=1.5)
add(white, ellipsoid((20.0, -12.2, 79.5), (4.2, 4.2, 4.6)), (13, -19, 72), (27, -5, 87), k=1.2)  # hand

# --- neck & head ----------------------------------------------------------------
add(white, round_cone((0, 0.5, 102), (0, -0.5, 111), 5.4, 4.4), (-8, -8, 96), (8, 8, 117), k=2.0)
HEAD = np.array((0.0, -1.0, 118.5))
add(white, ellipsoid(HEAD, (7.0, 8.0, 9.0)), (-10, -12, 107), (10, 10, 131), k=1.5)
add(white, ellipsoid((0, -4.2, 113.8), (5.4, 5.0, 4.8)), (-8, -12, 107), (8, 3, 121), k=2.0)   # jaw
add(white, ellipsoid((0, -8.4, 117.8), (1.3, 1.7, 2.6)), (-3, -12, 113), (3, -5, 122), k=0.8)  # nose
add(white, ellipsoid((0, -7.1, 121.4), (5.6, 1.9, 1.4)), (-8, -11, 118), (8, -3, 125), k=1.0)  # brow
for s in (-1, 1):
    add(white, sphere((2.6 * s, -8.0, 119.6), 1.0), (2.6 * s - 2, -11, 117), (2.6 * s + 2, -5, 122))  # eyes (subtle)
    add(white, ellipsoid((7.0 * s, -0.5, 118), (1.2, 2.2, 3.0)), (7 * s - 3, -4, 113), (7 * s + 3, 3, 123), k=0.8)  # ears
# curly hair: ring of curls over the skull
n = 90
golden = math.pi * (3 - math.sqrt(5))
for i in range(n):
    zz = 1 - 2 * (i + 0.5) / n
    rr = math.sqrt(1 - zz * zz)
    th = golden * i
    d = np.array((rr * math.cos(th), rr * math.sin(th), zz))
    face = d[1] < -0.35 and d[2] < 0.55
    if face or d[2] < -0.25 or (d[2] < 0.05 and d[1] < 0.2):
        continue
    c = HEAD + d * np.array((8.0, 8.8, 9.4))
    r = 2.7 + 0.5 * rng.random()
    add(white, sphere(c, r), c - r - 1.5, c + r + 1.5, k=1.0)
# hair falling to the neck at the back / sides
for s in (-1, 0, 1):
    c = (5.5 * s, 4.5, 111.5)
    add(white, sphere(c, 3.4), np.array(c) - 5, np.array(c) + 5, k=1.5)

# --- cape -----------------------------------------------------------------------
def cape(X, Y, Z):
    t = np.clip((104.0 - Z) / 86.0, 0, 1)
    rx = 16.5 + 14.0 * t ** 0.9
    ry = 9.5 + 9.0 * t ** 0.9
    th = np.arctan2(Y - 4.0, X)
    fold = 1.0 + (0.025 + 0.06 * t) * np.sin(9 * th + 2.0 * t)
    d = (length(X / rx, (Y - 4.0) / ry) - fold) * np.minimum(rx, ry)
    d = np.maximum(d, np.maximum(Z - 104.0, 17.0 - Z))
    return np.maximum(d, -(Y + 5.5 - 7.0 * t))   # open at the front, more towards the feet
add(white, cape, (-36, -8, 14), (36, 26, 108), k=2.5)
add(white, ellipsoid((0, 1.5, 99.5), (19.5, 11.5, 6.8)), (-23, -13, 90), (23, 16, 109), k=3.0)  # mantle
for s in (-1, 1):
    add(white, sphere((11 * s, -6.5, 101.5), 2.2), (11 * s - 4, -10, 98), (11 * s + 4, -3, 105), k=0.8)  # cape clasps
    # front drape of the cape falling over the arms
    add(white, round_cone((17 * s, -2.0, 100), (25 * s, 2.5, 20), 4.0, 3.0), (17 * s - 20, -10, 15), (17 * s + 20, 10, 108), k=3.0)

# ============================================================================= GOLD PARTS
# --- wings ----------------------------------------------------------------------
wings = new_field()
ROOT = (8.0, 12.0, 100.0)
def lerp_len(a):
    pts = [(25, 40), (45, 62), (65, 75), (85, 76), (92, 70)]
    for (a0, l0), (a1, l1) in zip(pts, pts[1:]):
        if a <= a1:
            return l0 + (l1 - l0) * (a - a0) / (a1 - a0)
    return pts[-1][1]

def feather(root, ang, L, start, w0, w1, dy, flat=2.2):
    a = math.radians(ang)
    ux, uz = math.cos(a), math.sin(a)
    p0 = np.array((root[0] + ux * start, root[1] + 0.12 * start + dy, root[2] + uz * start))
    p1 = np.array((root[0] + ux * L, root[1] + 0.12 * L + dy, root[2] + uz * L))
    yc = (p0[1] + p1[1]) / 2
    def f(X, Y, Z):
        Ys = yc + (Y - yc) * flat
        return round_cone_eval(X, Ys, Z, p0, (p1[0], yc + (p1[1] - yc) * flat, p1[2]), w0, w1) / flat * 1.6
    m = max(w0, w1) + 3
    return f, np.minimum(p0, p1) - m, np.maximum(p0, p1) + m

WING_LAYERS = [  # (length factor, feathers, tip depth, y offset (front=-), half thickness, inner radius)
    (1.00, 11, 9.0, 0.0, 1.5, 0.0),     # primaries (back plate)
    (0.70, 13, 6.0, -1.3, 1.4, 0.0),    # secondaries
    (0.46, 15, 4.0, -2.5, 1.4, 0.0),    # coverts
    (0.25, 12, 2.5, -3.6, 1.5, 0.0),    # small coverts at the root
]
A_LO, A_HI = 22.0, 95.0

def wing_field(s):
    rx, ry, rz = ROOT[0] * s, ROOT[1], ROOT[2]
    lens = np.array([lerp_len(a) for a in np.arange(0, 181)], np.float32)
    def f(X, Y, Z):
        dx = (X - rx) * s
        dz = Z - rz
        dist = np.sqrt(dx * dx + dz * dz) + 1e-6
        ang = np.degrees(np.arctan2(dz, dx))
        angc = np.clip(ang, 0, 180)
        base_len = np.interp(angc, np.arange(0, 181), lens)
        yp = ry + 0.12 * dist + 0.0009 * dist * dist        # wing bends backwards towards tips
        rad = math.pi / 180
        dang = np.maximum((A_LO - ang) * rad * dist, (ang - A_HI) * rad * dist)
        out = None
        for lf, nf, tip, off, th, rin in WING_LAYERS:
            aw = (A_HI - A_LO) / nf
            ph = (ang - A_LO) / aw
            fr = ph - np.floor(ph) - 0.5                        # -0.5..0.5 within one feather
            lout = base_len * lf - tip * np.abs(2 * fr) ** 1.4  # pointed feather tips
            d2 = np.maximum(dist - lout, dang)
            front = yp + off - th
            layer = np.maximum(d2, np.abs(Y - (yp + off)) - th)
            # carved groove between neighbouring feathers on the front face
            gd = (0.5 - np.abs(fr)) * aw * rad * dist - 0.32
            groove = np.maximum(gd, Y - (front + 0.75))
            groove = np.maximum(groove, 6.0 - dist)
            layer = np.maximum(layer, -groove)
            out = layer if out is None else np.minimum(out, layer)
        return out
    return f

for s in (-1, 1):
    add(wings, wing_field(s), (min(0, 62 * s) - 2, 0, 86), (max(0, 62 * s) + 2, 34, 184))
    # root lug that anchors the wing into the back of the cape
    add(wings, round_cone((3.5 * s, 13.5, 99.0), (13.0 * s, 12.0, 106.0), 4.8, 4.2), (-22, 2, 88), (22, 24, 116), k=1.5)

# --- sword ----------------------------------------------------------------------
sword = new_field()
SX, SY = -17.0, -12.0
def blade(X, Y, Z):
    u, w = X - SX, Y - SY
    t = np.clip((Z - 16.5) / 9.0, 0, 1)            # taper at the point
    half_w = 2.9 * (0.15 + 0.85 * np.sqrt(t))
    dz = np.maximum(16.5 - Z, Z - 73.0)
    dx = np.abs(u) - half_w
    dy = np.abs(w) - (1.25 - 0.45 * np.clip(np.abs(u) / 2.9, 0, 1))  # diamond section
    return np.maximum(np.maximum(dx, dy), dz)
add(sword, blade, (SX - 5, SY - 4, 14), (SX + 5, SY + 4, 76))
add(sword, round_cone((SX, SY, 60), (SX, SY, 72), 0.6, 1.4), (SX - 4, SY - 4, 56), (SX + 4, SY + 4, 75), k=0.5)  # ricasso ridge
add(sword, rbox((SX, SY, 73.8), (9.5, 1.8, 1.4), r=0.8), (SX - 14, SY - 5, 69), (SX + 14, SY + 5, 79), k=0.6)  # crossguard
for s in (-1, 1):
    add(sword, sphere((SX + 10.5 * s, SY, 72.6), 2.2), (SX + 10.5 * s - 4, SY - 4, 68), (SX + 10.5 * s + 4, SY + 4, 77), k=1.0)
add(sword, ellipsoid((SX, SY, 71.0), (3.2, 2.2, 3.0)), (SX - 6, SY - 5, 66), (SX + 6, SY + 5, 76), k=1.0)  # guard boss
add(sword, cyl_z((SX, SY), 1.9, 74, 83), (SX - 4, SY - 4, 72), (SX + 4, SY + 4, 85), k=0.5)  # grip
add(sword, sphere((SX, SY, 84.2), 2.5), (SX - 5, SY - 5, 80), (SX + 5, SY + 5, 88), k=0.8)  # pommel
add(sword, ellipsoid((SX, SY, 86.5), (1.3, 1.3, 1.8)), (SX - 4, SY - 4, 83), (SX + 4, SY + 4, 90), k=0.6)

# --- shield ---------------------------------------------------------------------
shield = new_field()
CX, CY, CZ = 23.5, -15.6, 72.0
HW, V0, VTOP, RR = 13.0, 2.0, 15.0, 26.0

def heater2d(u, v, inset=0.0):
    R = RR - inset
    dv = np.maximum(length(u - (HW - RR + RR), v - V0) - R, length(u + HW, v - V0) - R)
    lower = np.maximum(dv, v - V0)
    qx, qy = np.abs(u) - (HW - inset), np.abs(v - (V0 + VTOP) / 2) - ((VTOP - V0) / 2 - inset)
    box = np.minimum(np.maximum(qx, qy), 0) + length(np.maximum(qx, 0), np.maximum(qy, 0))
    return np.minimum(lower, box)

def cross2d(u, v):
    def b(cu, cv, hu, hv):
        qx, qy = np.abs(u - cu) - hu, np.abs(v - cv) - hv
        return np.minimum(np.maximum(qx, qy), 0) + length(np.maximum(qx, 0), np.maximum(qy, 0))
    d = np.minimum(b(0, -2.0, 2.0, 12.5), b(0, 3.0, 9.0, 2.0))
    for cu, cv in ((0, 10.8), (0, -14.8), (-9.2, 3.0), (9.2, 3.0)):   # trefoil-ish ends
        d = np.minimum(d, length(u - cu, v - cv) - 2.6)
    return d

def shield_f(X, Y, Z):
    u, v = X - CX, Z - CZ
    w = (Y - CY) - (u * u) / 85.0           # convex towards the viewer
    d2 = heater2d(u, v)
    plate = np.maximum(d2, np.abs(w) - 1.5)
    ring = np.maximum(d2, -(d2 + 2.2))
    rim = np.maximum(ring, np.abs(w + 1.9) - 0.9)
    cr = np.maximum(cross2d(u, v), np.abs(w + 2.0) - 1.0)
    return np.minimum(np.minimum(plate, rim), cr)
add(shield, shield_f, (CX - 16, CY - 6, CZ - 25), (CX + 16, CY + 6, CZ + 18))
# hand grip strap behind the shield, bonded to the hand
add(shield, round_cone((20.0, -12.0, 84.0), (20.0, -12.0, 75.0), 1.6, 1.6), (15, -17, 70), (25, -7, 88), k=0.8)

# ============================================================================= booleans
gold_parts = {"Wings_Gold": wings, "Sword_Gold": sword, "Shield_Gold": shield}
gold_all = np.minimum(np.minimum(wings, sword), shield)
# gold has priority: carve it out of the white body so parts never overlap
white = np.maximum(white, -gold_all)
del gold_all
# nothing below the bed
for f in [white] + list(gold_parts.values()):
    f[:, :, zs < 0] = np.maximum(f[:, :, zs < 0], 0.5)


def mesh_from(field, name):
    pad = np.pad(field, 1, constant_values=FAR)
    v, f, _, _ = measure.marching_cubes(pad, 0.0, spacing=(RES, RES, RES), allow_degenerate=False)
    v = v - RES + np.array((X0, Y0, Z0))
    m = trimesh.Trimesh(v, f[:, ::-1], process=True)  # skimage winding -> outward normals
    # keep only meaningful shells (drop tiny marching-cubes specks)
    parts = m.split(only_watertight=False)
    parts = [p for p in parts if p.volume > 1.0 or len(p.faces) > 200]
    m = trimesh.util.concatenate(parts)
    m.fix_normals()
    print(f"{name}: {len(m.faces)} tris, watertight={m.is_watertight}, "
          f"vol={m.volume/1000:.1f} cm3, bounds={np.round(m.bounds,1).tolist()}, shells={len(parts)}")
    return m


meshes = {"Body_White": mesh_from(white, "Body_White")}
for k, fld in gold_parts.items():
    meshes[k] = mesh_from(fld, k)

import pickle
with open("meshes.pkl", "wb") as fh:
    pickle.dump({k: (np.asarray(m.vertices), np.asarray(m.faces)) for k, m in meshes.items()}, fh)
print("done")
