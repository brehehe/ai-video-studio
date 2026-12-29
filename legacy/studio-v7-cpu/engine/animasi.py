"""Studio V7 • panggung 3D orisinal. Hanya dijalankan Blender dari bin/studio."""

import bpy, bmesh, sys, json, math, os
from pathlib import Path
from mathutils import Vector
from math import sin, cos, pi

plan = json.loads(Path(sys.argv[sys.argv.index("--") + 1]).read_text(encoding="utf8"))
base = Path(plan["frames"])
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
    if h in mats:
        return mats[h]
    m = bpy.data.materials.new(h)
    m.use_nodes = True
    tr = m.node_tree
    tr.nodes.clear()

    def node(k):
        return tr.nodes.new("ShaderNode" + k)

    def wire(a, x, b, y):
        tr.links.new(a.outputs[x], b.inputs[y])

    out = node("OutputMaterial")
    em = node("Emission")
    em.inputs["Color"].default_value = color(h.lstrip("!"))
    if h[0] == "!":
        wire(em, 0, out, 0)
    else:
        # Diffuse direct light + a soft, directional fill. No OIDN or GPU needed.
        n = node("NewGeometry")
        dot = node("VectorMath")
        dot.operation = "DOT_PRODUCT"
        dot.inputs[1].default_value = (0.12, -0.33, 0.88)
        wire(n, "Normal", dot, 0)
        a = node("Math")
        a.operation = "MULTIPLY_ADD"
        a.inputs[1].default_value = 0.26
        a.inputs[2].default_value = 0.45
        wire(dot, "Value", a, 0)
        wire(a, 0, em, "Strength")
        d = node("BsdfDiffuse")
        d.inputs[0].default_value = color(h)
        add = node("AddShader")
        wire(em, 0, add, 0)
        wire(d, 0, add, 1)
        wire(add, 0, out, 0)
    if hasattr(m, "cycles") and hasattr(m.cycles, "emission_sampling"):
        m.cycles.emission_sampling = "NONE"
    elif hasattr(m, "cycles") and hasattr(m.cycles, "sample_as_light"):
        m.cycles.sample_as_light = False
    mats[h] = m
    return m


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
        if kind == "ell":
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


def bloom(p, size, par, petals="FFF4C7"):
    g = group(p, par)
    for i in range(5):
        a = i * 2 * pi / 5
        ball(
            (0.70 * size * sin(a), 0, 0.70 * size * cos(a)),
            (0.51 * size, 0.28 * size, 0.64 * size),
            petals,
            g,
            (0, a, 0),
        )
    ball((0, -0.3 * size, 0), (0.46 * size, 0.33 * size, 0.46 * size), "FFAD2D", g)


def plant(x, y, z, k):
    g = group((x, y, z))
    g.scale = (k,) * 3
    cone((0, 0, 0.23), (0.25, 0.25, 0.23), "E7794A", g, (0.74, 1.15))
    cone((0, 0, 0.45), (0.30, 0.30, 0.05), "FFC18E", g)
    for i, a in enumerate([-0.88, 0.8, -0.45, 0.43, 0]):
        ball(
            (0.30 * sin(a), 0.05 * i - 0.13, 0.53 + 0.31 * cos(a)),
            (0.103, 0.065, 0.30 + 0.034 * i),
            ["418073", "429582", "69AA71", "8ABA74", "377F65"][i],
            g,
            (0, a, 0),
        )


def sky():
    box((0, 5.7, 2), (9, 0.02, 7), "!89D7EC")
    ball((0.38, 4.95, 1.96), (0.275, 0.07, 0.275), "!FFE598")
    for x, z in [(-1.13, 1.86), (0.84, 1.58), (-0.41, 2.24), (-1.9, 2.13)]:
        for j in range(3):
            ball(
                (x + 0.19 * j, 4.8, z + 0.065 * (j % 2)),
                (0.26, 0.1, 0.10 + 0.08 * (j % 2)),
                "!FFF6E1",
            )
    for x, y, z, c in [
        (-1.5, 4.36, 0.2, "!65BDB0"),
        (1.7, 4.1, 0.03, "!60AD99"),
        (-0.22, 3.86, -0.40, "!95CA85"),
    ]:
        ball((x, y, z), (2.05, 0.32, 1.76), c)


def bedroom():
    sky()
    for i in range(-9, 6):
        box((0, i * 0.5, -0.061), (4, 0.249, 0.06), ["E5A577", "F4BA8C", "EEB584"][i % 3], 0.008)
    # Real opening in the rear wall.
    for x, z, w, h in [
        (-2.08, 2, 1.86, 3),
        (2.84, 2, 1.18, 3),
        (0.72, 0.25, 0.94, 0.72),
        (0.72, 4.30, 0.94, 1.20),
    ]:
        box((x, 2.32, z), (w, 0.06, h), "97CBBE")
    box((0, 2.18, 0.10), (4, 0.09, 0.10), "FFF1C9", 0.022)
    for x in [-0.215, 0.72, 1.66]:
        box((x, 2.18, 2.035), (0.042, 0.09, 1.135), "FFF0CE", 0.016)
    for z in [0.96, 2.11, 3.11]:
        box((0.72, 2.18, z), (1.0, 0.09, 0.047), "FFF0CE", 0.015)
    box((0.72, 2.06, 0.93), (1.12, 0.22, 0.066), "BC7653", 0.03)
    box((0.72, 2, 3.28), (1.36, 0.06, 0.042), "7E4739", 0.032)
    for side in (-1, 1):
        for i in range(4):
            x = 0.72 + side * (0.74 + i * 0.104)
            ball(
                (x, 1.95 + 0.032 * (i % 2), 2.18),
                (0.122, 0.089, 1.27 - 0.04 * (i % 2)),
                ["E58457", "F6AB69"][i % 2],
            )
    plant(1.19, 1.8, 1, 0.44)
    # Framed botanical print and bed.
    box((-1.08, 2.15, 2.11), (0.375, 0.066, 0.493), "A76042", 0.03)
    box((-1.08, 2.075, 2.11), (0.335, 0.016, 0.453), "FFF0CB", 0.01)
    tube([(-1.08, 2.04, 1.78), (-1.08, 2.04, 2.17)], 0.014, "398977")
    bloom((-1.08, 2.03, 2.21), 0.15, None, "F78055")
    for x in (-1.45, -0.56):
        for y in (0.49, 1.69):
            cone((x, y, 0.18), (0.071, 0.071, 0.18), "9E5F48")
    box((-1.04, 1.82, 0.64), (0.65, 0.082, 0.6), "AE644A", 0.08)
    box((-1.04, 1.13, 0.34), (0.65, 0.84, 0.115), "C88059", 0.077)
    box((-1.04, 1.12, 0.534), (0.64, 0.82, 0.125), "FFF2CC", 0.108)
    box((-1.04, 1.49, 0.737), (0.48, 0.25, 0.114), "FFDEAB", 0.104)
    box((-1.04, 0.768, 0.59), (0.665, 0.51, 0.14), "2E9393", 0.117)
    for y in [0.42, 0.64, 0.86, 1.08]:
        box((-1.04, y, 0.65), (0.635, 0.044, 0.083), "70CBC0", 0.035)
    plant(1.14, 0.71, 0, 0.96)
    for i, (rad, c) in enumerate(
        [
            (1.3, "CE634A"),
            (1.236, "FDDB9B"),
            (1.196, "D67655"),
            (1.11, "F4BB7D"),
            (0.89, "FFE2A9"),
        ]
    ):
        cone((0, -0.24, 0.008 + i * 0.002), (rad, rad * 0.75, 0.008), c)


def garden():
    sky()
    box((0, 0, -0.07), (4, 3.80, 0.07), "94C76F")
    for x in [-1.66, 1.7]:
        cone((x, 1.6, 1.33), (0.19, 0.17, 1.33), "94503E", k=(1, 0.64))
        for j in range(4):
            ball(
                (
                    x + (0.43 if x < 0 else -0.43) * cos(j * 1.62),
                    1.63 - 0.10 * j,
                    2.79 + 0.44 * sin(j * 1.62),
                ),
                (0.65, 0.54, 0.54),
                ["528D53", "80BF56", "579F5D", "72B751"][j],
            )
        for i in range(4):
            ball(
                (x * 0.73 + 0.21 * sin(i * 5), 0.875, 2.6 + 0.35 * cos(i * 4)),
                (0.079,) * 3,
                "FC8351",
            )
    for z in [0.29, 0.61]:
        box((0, 2.12, z), (3, 0.044, 0.045), "CF9267", 0.014)
    for i in range(-7, 8):
        box((0.315 * i, 2.01, 0.40), (0.113, 0.06, 0.40 + 0.03 * (i % 2)), "FFF0CB", 0.045)
    for i, (x, y) in enumerate(
        [
            (-1.15, 0.44),
            (1.12, 0.32),
            (0.84, -0.83),
            (-0.93, -0.78),
            (-0.92, 1.35),
            (1.48, 1.5),
            (-0.44, 1.69),
        ]
    ):
        for j in range(3):
            ball(
                (x + 0.093 * (j - 1), y, 0.118),
                (0.06, 0.045, 0.17),
                "32845B",
                None,
                (0, 0.69 * (j - 1), 0),
            )
        tube([(x, y, 0.05), (x + 0.024, y, 0.39)], 0.014, "378960")
        bloom((x + 0.02, y - 0.012, 0.38), 0.097, None, ["FF7E61", "FFF4C3", "FFD043"][i % 3])
    for j in range(5):
        ball((0.27 * sin(j * 4), -0.22 - j * 0.52, 0), (0.55, 0.22, 0.026), "EFD095")


def character(a, wardrobe, count, floor):
    skin = wardrobe.get("skin", "ECA06F")
    hair = wardrobe.get("hair", "3C2231")
    cloth = wardrobe.get("color", "13858A")
    g = group((0, 0, floor))
    k = 1 if count == 1 else (0.76 if count == 2 else 0.57)
    g.scale = (k,) * 3
    body = group((0, 0, 0), g)
    head = group((0, 0, 1.48), body)
    ball((0, 0.063, 0.18), (0.546, 0.432, 0.554), hair, head)
    ball((0, -0.061, 0.1), (0.493, 0.426, 0.458), skin, head)
    eyes = []
    arms = []
    legs = []
    feet = []
    for i in [-1, 1]:
        ball((i * 0.473, -0.038, 0.068), (0.082, 0.07, 0.107), skin, head)
        ball((i * 0.42, 0.064, 0.43), (0.191, 0.18, 0.189), hair, head)
        ball((i * 0.456, 0.122, 0.55), (0.213, 0.195, 0.218), hair, head)
        ball((i * 0.4, -0.21, 0.272), (0.10, 0.123, 0.203), hair, head, (0, -i * 0.30, 0))
        ball((i * 0.19, -0.32, 0.428), (0.291, 0.113, 0.168), hair, head, (0, i * 0.38, 0))
        ball((i * 0.282, -0.409, -0.01), (0.080, 0.019, 0.042), "F47C67", head, (0, 0, i * 0.52))
        eye = group((i * 0.177, -0.46, 0.086), head)
        eyes.append(eye)
        ball((0, 0, 0), (0.045, 0.026, 0.066), "311D2C", eye)
        ball((-0.012, -0.023, 0.023), (0.014, 0.007, 0.016), "!FFF9DF", eye)
        ball(
            (i * 0.182, -0.437, 0.206), (0.063, 0.018, 0.015), hair, head, (0, i * 0.10, i * 0.21)
        )
        arm = group((i * 0.226, 0, 1.07), body)
        arms.append(arm)
        ball((0, 0, -0.105), (0.104, 0.11, 0.166), cloth, arm)
        ball((0, 0, -0.292), (0.065, 0.069, 0.169), skin, arm)
        ball((0, 0, -0.44), (0.081, 0.076, 0.101), skin, arm)
        ball((-i * 0.059, -0.029, -0.41), (0.036, 0.037, 0.059), skin, arm)
        leg = group((i * 0.127, 0, 0.552), g)
        legs.append(leg)
        ball((0, 0, -0.196), (0.083, 0.087, 0.236), skin, leg)
        cone((0, 0, -0.36), (0.086, 0.087, 0.092), "FFF4D3", leg)
        foot = group((0, 0, -0.44), leg)
        feet.append(foot)
        ball((0, -0.048, -0.027), (0.111, 0.174, 0.089), "AC4936", foot)
        ball((0, -0.054, -0.079), (0.111, 0.176, 0.035), "FFD395", foot)
    bloom((0.394, -0.345, 0.46), 0.105, head, "FFCB43")
    ball((0, -0.484, 0.029), (0.028, 0.024, 0.022), skin, head)
    tube(
        [(u, -0.462 + u * u, -0.085 + 3.3 * u * u) for u in [i * 0.01 for i in range(-8, 9)]],
        0.012,
        "7D353B",
        head,
    )
    mouth = ball((0, -0.46, -0.087), (0.057, 0.013, 0.008), "812B38", head)
    cone((0, 0, 1.188), (0.122, 0.117, 0.127), skin, body)
    cone((0, 0, 0.823), (0.313, 0.241, 0.316), cloth, body, (1.08, 0.64))
    cone((0, 0, 0.557), (0.322, 0.244, 0.025), "F6C34F", body, (1.025, 0.992))
    for i in (-1, 1):
        ball((i * 0.085, -0.131, 1.095), (0.101, 0.06, 0.065), "FFF1C5", body)
    for z in (0.80, 0.93):
        ball((0, -0.219 + (z - 0.80) * 0.26, z), (0.024, 0.02, 0.024), "FDC857", body)

    def pose(t, f, level):
        act = a["action"]
        x = a["x"]
        end = a.get("to", x)
        g.location.x = x + (end - x) * f
        cycles = max(1, round(abs(end - x) / (0.46 * k)))
        phase = 2 * pi * cycles * f
        walk = act == "walk"
        wave = act == "wave"
        g.rotation_euler.z = math.copysign(1.24, end - x) if walk else -0.10 * x
        body.location.z = 0.013 * sin(4.6 * t) + (0.037 * abs(sin(phase)) if walk else 0)
        head.rotation_euler[0] = 0.18 * sin(6 * t) if act == "nod" else 0.023 * sin(4 * t)
        head.rotation_euler[1] = (0.086 if wave else 0.047) * sin(3.3 * t)
        head.rotation_euler[2] = 0.08 * sin(2.4 * t) - g.rotation_euler.z * 0.42
        for j, i in enumerate([-1, 1]):
            eyes[j].scale.z = 0.095 if (t + 0.85 + x * 0.24) % 2.27 < 0.13 else 1
            # One grounded foot rolls through its stance while the other swings.
            cycle = (f * cycles + j * 0.5) % 1
            stride = abs(end - x) / (cycles * k)
            pos = (cycle - 0.25 if cycle < 0.5 else 0.75 - cycle) * stride
            lift = 0.084 * sin(2 * pi * (cycle - 0.5)) ** 2 if cycle >= 0.5 else 0
            angle = math.asin(max(-0.78, min(0.78, pos / 0.44))) if walk else 0
            legs[j].rotation_euler.x = angle
            feet[j].rotation_euler.x = -angle
            legs[j].location.z = 0.114 + 0.44 * cos(angle) + (lift if walk else 0)
            arms[j].rotation_euler.x = -1.22 * angle if walk else -0.12
            arms[j].rotation_euler.y = -i * (0.31 + 0.055 * cos(4 * t))
            if wave and i == 1:
                arms[j].rotation_euler.y = -2.21 + 0.31 * sin(10 * t)
        mouth.scale.z = 0.007 + 0.057 * level

    return pose


def setup():
    bpy.ops.wm.read_factory_settings(use_empty=True)
    mats.clear()
    meshes.clear()
    scene = bpy.context.scene
    scene.render.engine = "CYCLES"
    cy = scene.cycles
    cy.device = "CPU"
    cy.samples = plan["samples"]
    cy.use_denoising = False
    cy.max_bounces = 0
    cy.use_adaptive_sampling = False
    if hasattr(cy, "use_preview_denoising"):
        cy.use_preview_denoising = False
    scene.view_settings.view_transform = "Standard"
    scene.render.resolution_x = plan["width"]
    scene.render.resolution_y = plan["height"]
    scene.render.resolution_percentage = 100
    scene.render.image_settings.file_format = "PNG"
    scene.render.image_settings.color_mode = "RGB"
    scene.render.image_settings.compression = 12
    scene.render.use_persistent_data = True
    camera = link(bpy.data.cameras.new("Camera"), "Camera", (0, -7, 2.36))
    camera.data.type = "ORTHO"
    scene.camera = camera
    light = bpy.data.lights.new("Sun", "SUN")
    light.energy = 2.28
    light.angle = 0.036
    sun = link(light, "Sun", (4, -4, 7))
    sun.rotation_euler = Vector((0.47, 0.39, -0.8)).to_track_quat("-Z", "Y").to_euler()
    return scene, camera


index = 0
for shot in plan["scenes"]:
    scene, cam = setup()
    (bedroom if shot["location"] == "bedroom" else garden)()
    poses = [
        character(
            a,
            plan["cast"][a["id"]],
            len(shot["actors"]),
            0.025 if shot["location"] == "bedroom" else 0.023,
        )
        for a in shot["actors"]
    ]
    n = shot["frames"]
    for j in range(n):
        t = j / plan["fps"]
        f = j / max(n - 1, 1)
        for actor, apply in zip(shot["actors"], poses):
            apply(t, f, plan["levels"][index] if actor["id"] == shot.get("speaker") else 0)
        mid = sum(a["x"] + (a.get("to", a["x"]) - a["x"]) * f for a in shot["actors"]) / len(
            poses
        )
        center = mid * 0.52 if shot["camera"] == "follow" else 0
        push = (0.40 * (0.5 - 0.5 * cos(pi * f))) if shot["camera"] == "push" else 0
        cam.data.ortho_scale = 3.58 - push if len(poses) == 1 else 3.55
        cam.location = (center + 0.38, -7, 2.32 + push * 0.25)
        cam.rotation_euler = (
            (Vector((center, 0, 1.22 if len(poses) == 1 else 0.98)) - cam.location)
            .to_track_quat("-Z", "Y")
            .to_euler()
        )
        scene.render.filepath = str(base / ("%05d.png" % index))
        bpy.ops.render.render(write_still=True)
        index += 1
        print("STUDIO_PROGRESS", index, flush=True)
