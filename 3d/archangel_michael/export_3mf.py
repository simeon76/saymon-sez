"""
Write an OrcaSlicer / ElegooSlicer multi-part 3MF:
one object "Archangel_Michael" with 4 parts, each part assigned to a CANVAS filament slot
  Body_White  -> filament 1 (white)
  *_Gold      -> filament 2 (gold / silk gold)
Also writes per-part STL files.
Usage: export_3mf.py meshes.pkl out_dir
"""
import sys, os, pickle, uuid, zipfile
import numpy as np
import trimesh

src, out_dir = sys.argv[1], sys.argv[2]
os.makedirs(out_dir, exist_ok=True)
data = pickle.load(open(src, "rb"))

ORDER = ["Body_White", "Wings_Gold", "Sword_Gold", "Shield_Gold"]
EXTRUDER = {"Body_White": 1, "Wings_Gold": 2, "Sword_Gold": 2, "Shield_Gold": 2}
TARGET = {"Body_White": 380_000, "Wings_Gold": 220_000, "Sword_Gold": 30_000, "Shield_Gold": 40_000}
BED_CX, BED_CY = 128.0, 128.0   # Centauri Carbon: 256 x 256 x 256 mm

try:
    import fast_simplification
except ImportError:
    fast_simplification = None

meshes = {}
for k in ORDER:
    v, f = data[k]
    m = trimesh.Trimesh(v, f, process=True)
    if fast_simplification is not None and len(m.faces) > TARGET[k]:
        v2, f2 = fast_simplification.simplify(m.vertices, m.faces, target_reduction=1 - TARGET[k] / len(m.faces))
        m2 = trimesh.Trimesh(v2, f2, process=True)
        if m2.is_watertight:
            m = m2
        else:
            print(f"  {k}: simplified mesh not watertight, keeping full resolution")
    meshes[k] = m

# common placement: drop to z=0 and centre the assembly in XY (keep relative positions!)
allv = np.vstack([m.vertices for m in meshes.values()])
lo, hi = allv.min(0), allv.max(0)
shift = np.array([-(lo[0] + hi[0]) / 2, -(lo[1] + hi[1]) / 2, -lo[2]])
for k, m in meshes.items():
    m.apply_translation(shift)
    m.export(os.path.join(out_dir, f"ArchangelMichael_{k}.stl"))
    print(f"{k}: {len(m.faces)} tris, watertight={m.is_watertight}, volume={m.volume/1000:.1f} cm3")
size = allv.max(0) - allv.min(0)
print("assembly size (mm): %.1f x %.1f x %.1f" % tuple(size))


def U():
    return str(uuid.uuid4())


def mesh_xml(m, oid):
    vs = "\n".join(f'     <vertex x="{x:.4f}" y="{y:.4f}" z="{z:.4f}"/>' for x, y, z in m.vertices)
    ts = "\n".join(f'     <triangle v1="{a}" v2="{b}" v3="{c}"/>' for a, b, c in m.faces)
    return (f'  <object id="{oid}" p:UUID="{U()}" type="model">\n   <mesh>\n    <vertices>\n{vs}\n    </vertices>\n'
            f'    <triangles>\n{ts}\n    </triangles>\n   </mesh>\n  </object>\n')


NS = ('xmlns="http://schemas.microsoft.com/3dmanufacturing/core/2015/02" '
      'xmlns:BambuStudio="http://schemas.bambulab.com/package/2021" '
      'xmlns:p="http://schemas.microsoft.com/3dmanufacturing/production/2015/06" requiredextensions="p"')

sub = ['<?xml version="1.0" encoding="UTF-8"?>\n',
       f'<model unit="millimeter" xml:lang="en-US" {NS}>\n',
       ' <metadata name="BambuStudio:3mfVersion">1</metadata>\n <resources>\n']
for i, k in enumerate(ORDER, start=1):
    sub.append(mesh_xml(meshes[k], i))
sub.append(' </resources>\n <build/>\n</model>\n')

ASM_ID = len(ORDER) + 1
ident = "1 0 0 0 1 0 0 0 1 0 0 0"
comps = "".join(f'    <component p:path="/3D/Objects/object_1.model" objectid="{i}" p:UUID="{U()}" transform="{ident}"/>\n'
                for i in range(1, len(ORDER) + 1))
main = f'''<?xml version="1.0" encoding="UTF-8"?>
<model unit="millimeter" xml:lang="en-US" {NS}>
 <metadata name="Application">OrcaSlicer-2.2.0</metadata>
 <metadata name="BambuStudio:3mfVersion">1</metadata>
 <metadata name="Title">Archangel Michael - white + gold (CANVAS)</metadata>
 <metadata name="Designer">Claude Code</metadata>
 <resources>
  <object id="{ASM_ID}" p:UUID="{U()}" type="model">
   <components>
{comps}   </components>
  </object>
 </resources>
 <build p:UUID="{U()}">
  <item objectid="{ASM_ID}" p:UUID="{U()}" transform="1 0 0 0 1 0 0 0 1 {BED_CX} {BED_CY} 0" printable="1"/>
 </build>
</model>
'''

parts = ""
for i, k in enumerate(ORDER, start=1):
    m = meshes[k]
    parts += f'''    <part id="{i}" subtype="normal_part">
      <metadata key="name" value="{k}"/>
      <metadata key="matrix" value="1 0 0 0 0 1 0 0 0 0 1 0 0 0 0 1"/>
      <metadata key="source_object_id" value="0"/>
      <metadata key="source_volume_id" value="{i-1}"/>
      <metadata key="extruder" value="{EXTRUDER[k]}"/>
      <mesh_stat face_count="{len(m.faces)}" edges_fixed="0" degenerate_facets="0" facets_removed="0" facets_reversed="0" backwards_edges="0"/>
    </part>
'''
config = f'''<?xml version="1.0" encoding="UTF-8"?>
<config>
  <object id="{ASM_ID}">
    <metadata key="name" value="Archangel_Michael"/>
    <metadata key="extruder" value="1"/>
    <metadata key="enable_support" value="1"/>
    <metadata key="support_type" value="tree(auto)"/>
    <metadata key="support_threshold_angle" value="40"/>
    <metadata key="support_on_build_plate_only" value="0"/>
    <metadata key="brim_type" value="no_brim"/>
{parts}  </object>
  <plate>
    <metadata key="plater_id" value="1"/>
    <metadata key="plater_name" value=""/>
    <metadata key="locked" value="false"/>
    <model_instance>
      <metadata key="object_id" value="{ASM_ID}"/>
      <metadata key="instance_id" value="0"/>
      <metadata key="identify_id" value="{ASM_ID * 100}"/>
    </model_instance>
  </plate>
  <assemble>
   <assemble_item object_id="{ASM_ID}" instance_id="0" transform="1 0 0 0 1 0 0 0 1 {BED_CX} {BED_CY} 0" offset="0 0 0" />
  </assemble>
</config>
'''

content_types = '''<?xml version="1.0" encoding="UTF-8"?>
<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
 <Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
 <Default Extension="model" ContentType="application/vnd.ms-package.3dmanufacturing-3dmodel+xml"/>
 <Default Extension="png" ContentType="image/png"/>
 <Default Extension="config" ContentType="text/xml"/>
</Types>
'''
rels = '''<?xml version="1.0" encoding="UTF-8"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
 <Relationship Target="/3D/3dmodel.model" Id="rel-1" Type="http://schemas.microsoft.com/3dmanufacturing/2013/01/3dmodel"/>
</Relationships>
'''
model_rels = '''<?xml version="1.0" encoding="UTF-8"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
 <Relationship Target="/3D/Objects/object_1.model" Id="rel-1" Type="http://schemas.microsoft.com/3dmanufacturing/2013/01/3dmodel"/>
</Relationships>
'''

out3mf = os.path.join(out_dir, "ArchangelMichael_White_Gold_CentauriCarbon_CANVAS.3mf")
with zipfile.ZipFile(out3mf, "w", zipfile.ZIP_DEFLATED, compresslevel=9) as z:
    z.writestr("[Content_Types].xml", content_types)
    z.writestr("_rels/.rels", rels)
    z.writestr("3D/3dmodel.model", main)
    z.writestr("3D/_rels/3dmodel.model.rels", model_rels)
    z.writestr("3D/Objects/object_1.model", "".join(sub))
    z.writestr("Metadata/model_settings.config", config)
    if os.path.exists(os.path.join(out_dir, "preview.png")):
        z.write(os.path.join(out_dir, "preview.png"), "Metadata/plate_1.png")
print("wrote", out3mf, f"{os.path.getsize(out3mf)/1e6:.1f} MB")
