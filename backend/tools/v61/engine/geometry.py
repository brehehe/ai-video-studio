"""Primitif geometri dari Studio HD30, dengan bahan Blender V8."""
import bpy, bmesh
from mathutils import Vector
mats, meshes = {}, {}


def link(data, name, loc, parent=None):
    ob = bpy.data.objects.new(name, data)
    bpy.context.scene.collection.objects.link(ob)
    ob.parent = parent
    ob.location = loc
    return ob


def color(code):
    def lin(n):
        v = n / 255
        return v / 12.92 if v <= 0.04045 else ((v + 0.055) / 1.055) ** 2.4

    return tuple(lin(int(code[i : i + 2], 16)) for i in (0, 2, 4)) + (1,)

def material(h):
    if h not in mats:
        m = bpy.data.materials.new(h)
        m.diffuse_color = color(h.lstrip("!"))
        m.roughness = .27 if h in ("221722","622C1A","E5F7FF") else .63
        mats[h] = m
    return mats[h]
def shape(kind, p, s, c, parent=None, r=(0, 0, 0), bevel=0):
    key = (kind, c, tuple(s) if bevel else (), bevel)
    if key not in meshes:
        b = bmesh.new()
        if kind == "ell":
            bmesh.ops.create_uvsphere(b, u_segments=24, v_segments=16, radius=1)
        elif kind == "box":
            bmesh.ops.create_cube(b, size=2)
            if bevel:
                bmesh.ops.scale(b, vec=Vector(s), verts=list(b.verts))
                bmesh.ops.bevel(b, geom=list(b.edges), offset=bevel, segments=3, affect="EDGES")
        else:
            bmesh.ops.create_cone(
                b,
                cap_ends=True,
                cap_tris=False,
                segments=32,
                radius1=kind[0],
                radius2=kind[1],
                depth=2,
            )
        if kind != "box":
            for f in b.faces:
                f.smooth = True
        data = bpy.data.meshes.new(str(kind))
        b.to_mesh(data)
        b.free()
        data.materials.append(material(c))
        meshes[key] = data
    ob = link(meshes[key], str(kind), p, parent)
    ob.rotation_euler = r
    if not bevel:
        ob.scale = s
    if c.startswith("!"):
        ob.visible_shadow = False
    return ob


def ball(p, s, c, par=None, r=(0, 0, 0)):
    return shape("ell", p, s, c, par, r)


def box(p, s, c, b=0, par=None, r=(0, 0, 0)):
    return shape("box", p, s, c, par, r, b)


def cone(p, s, c, par=None, k=(1, 1), r=(0, 0, 0)):
    return shape(k, p, s, c, par, r)


def group(p, par=None):
    return link(None, "pivot", p, par)


def tube(points, rad, c, par=None):
    data = bpy.data.curves.new("line", "CURVE")
    data.dimensions = "3D"
    data.bevel_depth = rad
    data.bevel_resolution = 2
    data.use_fill_caps = True
    sp = data.splines.new("POLY")
    sp.points.add(len(points) - 1)
    for pt, p in zip(sp.points, points):
        pt.co = tuple(p) + (1,)
    data.materials.append(material(c))
    return link(data, "line", (0, 0, 0), par)


