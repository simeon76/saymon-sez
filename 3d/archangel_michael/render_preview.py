"""Quick point-splat preview renderer (no GPU needed). Usage: render_preview.py meshes.pkl out.png"""
import sys, pickle, math
import numpy as np
import trimesh
from PIL import Image

data = pickle.load(open(sys.argv[1], "rb"))
out = sys.argv[2]
COL = {"Body_White": (0.93, 0.91, 0.86), "Wings_Gold": (0.95, 0.72, 0.18),
       "Sword_Gold": (0.95, 0.72, 0.18), "Shield_Gold": (0.95, 0.72, 0.18)}
pts, nrm, col = [], [], []
for k, (v, f) in data.items():
    m = trimesh.Trimesh(v, f, process=False)
    n = int(2_500_000 * m.area / sum(trimesh.Trimesh(*d, process=False).area for d in data.values()))
    p, fi = trimesh.sample.sample_surface_even(m, n) if False else trimesh.sample.sample_surface(m, n)
    pts.append(p); nrm.append(m.face_normals[fi]); col.append(np.tile(COL[k], (len(p), 1)))
P, N, C = map(np.vstack, (pts, nrm, col))

views = [("front", 0), ("3/4", 35), ("side", 90), ("back", 180)]
W, H = 520, 760
tiles = []
for name, yaw in views:
    a = math.radians(yaw)
    # camera looks along +Y rotated by yaw around Z
    R = np.array([[math.cos(a), math.sin(a), 0], [-math.sin(a), math.cos(a), 0], [0, 0, 1]])
    Q = P @ R.T; NQ = N @ R.T
    s = 3.9
    u = (Q[:, 0] * s + W / 2).astype(int)
    v = (H - 20 - Q[:, 2] * s).astype(int)
    depth = Q[:, 1]
    ok = (u >= 0) & (u < W) & (v >= 0) & (v < H)
    u, v, depth, NQ2, C2 = u[ok], v[ok], depth[ok], NQ[ok], C[ok]
    idx = v * W + u
    order = np.lexsort((depth, idx))
    first = np.ones(len(order), bool); first[1:] = idx[order][1:] != idx[order][:-1]
    sel = order[first]
    L = np.array([-0.4, -0.8, 0.6]); L /= np.linalg.norm(L)
    shade = 0.28 + 0.72 * np.clip(NQ2[sel] @ L, 0, 1)
    img = np.full((H * W, 3), 0.16)
    img[idx[sel]] = np.clip(C2[sel] * shade[:, None], 0, 1)
    tiles.append((img.reshape(H, W, 3) * 255).astype(np.uint8))
Image.fromarray(np.hstack(tiles)).save(out)
print("saved", out)
