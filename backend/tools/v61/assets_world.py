"""Lokasi & properti 3D V6.1 (bentuk sederhana, jelas, warna hangat)."""
from math import pi, sin, cos
from geometry import ball, box, cone, tube, group
from cast import bar

LIGHT = {
    'pagi': {'sky': '9FD8F2', 'ground': 'E7CC98', 'far': '8FC2B2', 'warm': 'F2DCB4'},
    'siang': {'sky': '74C8F0', 'ground': 'EBD39E', 'far': '86BCA6', 'warm': 'F5E1B8'},
    'mendung': {'sky': 'B4C2CF', 'ground': 'CFC6B0', 'far': '94A6A2', 'warm': 'DED9C6'},
    'sore': {'sky': 'F2B374', 'ground': 'E4BD8A', 'far': 'CE987A', 'warm': 'F4C793'},
    'malam': {'sky': '26324E', 'ground': '6E7A8E', 'far': '3C4A66', 'warm': '8A9AB5'},
}


def _pad(hex6):
    return hex6 if len(hex6) == 6 else '555555'


# --------------------------------------------------------------------------- properti
def make_prop(kind):
    g = group((0, 0, 0))
    g.name = 'prop.' + kind
    import family_scene
    if kind in family_scene.KINDS:
        family_scene.object_mesh(g,kind)
    elif kind == 'bel':
        cone((0, 0, .022), (.125, .125, .022), '6B4A32', g)
        ball((0, 0, .065), (.108, .108, .075), 'E8A33D', g)
        cone((0, 0, .155), (.032, .032, .032), 'C97C24', g)
        ball((0, 0, .196), (.05, .05, .028), 'F2C063', g)
        cone((0, 0, .045), (.114, .114, .012), 'C97C24', g)
    elif kind == 'mangkok':
        # mangkuk putih berpinggir merah, tiga bakso, tanpa genangan kuah (V6.2)
        cone((0, 0, .085), (.17, .17, .085), 'F7F2E6', g, (.55, .96))
        cone((0, 0, .17), (.182, .182, .016), 'D9573F', g, (.98, 1.0))
        ball((0, 0, .166), (.145, .145, .020), 'EFE6D2', g)
        for i, (dx, dy) in enumerate(((-.062, -.022), (.060, -.012), (0, .055))):
            ball((dx, dy, .192), (.050, .050, .046), ['B27A52', 'C58A5C', 'A66B45'][i], g)
    elif kind == 'baskom':
        cone((0, 0, .105), (.32, .32, .115), '2F72B8', g, (.60, .98))
        cone((0, 0, .222), (.332, .332, .018), '245C95', g)
        ball((0, 0, .195), (.275, .275, .022), '8E7A4E', g)
        for i, (dx, dy, dz) in enumerate(((-.14, -.04, .215), (.02, -.10, .225), (.15, -.02, .212), (-.07, .09, .218),
                                          (.10, .11, .214), (-.17, .12, .206), (.0, .02, .232), (.19, .12, .204))):
            ball((dx, dy, dz), (.05, .05, .042), ['B27A52', 'C58A5C', 'A66B45'][i % 3], g)
        for dx, dy in ((-.20, .03), (.05, .16), (.22, .04)):
            ball((dx, dy, .236), (.03, .018, .012), '6FAE4F', g)
    elif kind == 'gerobak':
        cone((0, 0, .62), (.45, .45, .03), 'D9A066', g)
        box((0, 0, .46), (.44, .26, .19), 'C68A52', .025, g)
        box((0, 0, .80), (.40, .22, .13), 'CDEAF2', .02, g)
        box((0, 0, .80), (.40, .225, .018), 'F2E4C8', 0, g)
        for sx in (-1, 1):
            cone((sx * .47, 0, .22), (.20, .20, .045), '4A3426', g, (1, 1), (pi / 2, 0, 0))
            cone((sx * .47, 0, .22), (.08, .08, .055), 'D9A066', g, (1, 1), (pi / 2, 0, 0))
            box((sx * .36, 0, .16), (.035, .035, .16), '8B5A34', 0, g)
        box((.62, 0, .72), (.32, .035, .035), '8B5A34', 0, g, (0, .25, 0))
        for i in range(4):
            ball((-.24 + i * .16, 0, .87), (.062, .062, .04), ['F4EFE2', 'F2C063', 'D9573F', 'F4EFE2'][i], g)
    elif kind == 'buku':
        box((0, 0, .020), (.17, .23, .038), '2F8F83', .008, g)
        box((0, .0, .021), (.152, .214, .030), 'F7F1E1', 0, g)
        box((-.082, 0, .020), (.016, .232, .042), '20665E', .004, g)
        box((.02, .081, .064), (.11, .046, .004), 'FFF1B6', 0, g)
        for y in (.092,.069):
            box((.02, y, .070), (.086, .005, .003), 'BE6026', 0, g)
        box((-.135,0,.061),(.009,.225,.004),'F8AF48',0,g)
    elif kind == 'penghapus':
        box((0, 0, .024), (.11, .062, .046), 'F2A0B3', .018, g)
        box((0, 0, .025), (.046, .066, .05), 'F7F1E4', .008, g)
    elif kind == 'bola':
        ball((0, 0, .13), (.13, .13, .13), 'F7F4EC', g)
        for dx, dy, dz in ((0, -.128, .13), (.112, -.06, .165), (-.112, -.06, .165), (.07, -.03, .235), (-.07, -.03, .235), (0, .0, .035)):
            ball((dx, dy, dz), (.045, .035, .04), '201C24', g)
    elif kind == 'peluit':
        ball((0, 0, .05), (.062, .062, .05), 'C9D2DC', g)
        ball((0, 0, .05), (.045, .07, .038), 'E4E9EF', g)
        box((0, -.075, .042), (.034, .07, .02), 'C9D2DC', .006, g)
        ball((.02, .01, .092), (.022, .022, .012), '3A3F4A', g)
    elif kind == 'sendok':
        # gagang di x=0 (titik genggam), mangkuk sendok di kiri (x=-0.48)
        bar((.05, 0, 0), (-.34, 0, .05), .024, '9AA6B2', g)
        bar((.05, 0, 0), (.16, 0, -.02), .028, '5A6470', g)
        ball((-.47, 0, .05), (.145, .125, .06), 'B9C3CE', g, (0, 0, -.12))
        ball((-.455, 0, .095), (.105, .09, .022), '8C97A3', g, (0, 0, -.12))
        ball((-.50, 0, .105), (.03, .025, .012), 'E8EEF4', g)
    elif kind == 'tetes':
        ball((0, 0, .0), (.052, .052, .072), '6FC8E8', g)
        ball((-.018, -.03, .022), (.016, .014, .022), '!DDF6FF', g)
    elif kind == 'tas':
        box((0, 0, .15), (.20, .13, .16), 'D95B37', .05, g)
        box((0, -.115, .17), (.16, .03, .10), 'B74226', .025, g)
        box((0, 0, .30), (.19, .12, .035), 'C24C2C', .02, g)
        box((0, .0, .275), (.17, .015, .012), 'F2D27A', .004, g)
        ball((.175, 0, .30), (.028, .028, .028), 'F2D27A', g)
        for sx in (-1, 1):
            bar((sx * .10, .10, .28), (sx * .13, .16, .05), .018, '3B4A63', g)
        box((0, -.133, .10), (.09, .012, .035), 'F2D27A', .008, g)
    elif kind == 'pohon':
        _tree(g, 0, 0, 1.0, '5FA85A')
        ball((0, 0, .02), (.28, .22, .03), '6FA85A', g)
    elif kind == 'matahari':
        ball((0, 0, 0), (.34, .34, .34), 'FFD24A', g)
        ball((-.08, -.30, .06), (.16, .06, .14), 'FFE680', g)
        for i in range(8):
            ang = i * 2 * pi / 8
            ball((cos(ang) * .54, 0, sin(ang) * .54), (.12, .08, .065), 'FFB52E', g, (0, -ang, 0))
    elif kind == 'bayangan':
        # elips datar satuan (panjang 1.0, lebar 0.34) yang diskalakan menurut panjang bayangan
        ball((0, 0, 0), (.5, .22, .012), '48597E', g)
        ball((-.28, 0, .002), (.18, .16, .009), '3F4F73', g)
    elif kind == 'sepatu':
        # sepasang sepatu olahraga (atas berbeda warna) agar terbaca sebagai sepatu teman-teman
        for ox, col in ((-.20, '2F72B8'), (.20, 'D95B37')):
            box((ox, -.02, .032), (.145, .215, .032), 'F7F4EE', .012, g)
            box((ox, -.06, .105), (.125, .150, .072), col, .028, g)
            ball((ox, -.205, .085), (.118, .090, .060), 'F2F2EE', g)
            ball((ox, .155, .11), (.110, .070, .075), col, g)
            box((ox, .155, .175), (.095, .035, .025), 'E8E8E2', .01, g)
            for i in range(3):
                bar((ox - .075, -.02 + i * .052, .178), (ox + .075, -.075 + i * .052, .168), .010, 'F7F4EE', g)
            box((ox, -.02, .072), (.14, .07, .012), 'F7F4EE', 0, g)
    elif kind == 'tali':
        for k, rr in ((0, .085), (1, .062)):
            pts = [(rr * cos(i * 2 * pi / 20 + k * .4), rr * sin(i * 2 * pi / 20 + k * .4) * .55, .012 + k * .012) for i in range(21)]
            tube(pts, .011, 'F7F4EC', g)
        for sx in (-1, 1):
            tube([(sx * .03, -.02, .02), (sx * .09, -.12, .02), (sx * .12, -.20, .025)], .011, 'F7F4EC', g)
            ball((sx * .125, -.21, .025), (.018, .026, .014), 'D95B37', g)
    return g


PROP_SURFACE = {'bel': 'desk', 'mangkok': 'floor', 'baskom': 'floor', 'gerobak': 'floor',
                'buku': 'desk', 'penghapus': 'desk', 'bola': 'floor', 'peluit': 'desk',
                'sendok': 'floor', 'tetes': 'floor', 'tas': 'floor', 'tali': 'floor',
                'pohon': 'floor', 'matahari': 'floor', 'bayangan': 'floor', 'sepatu': 'floor'}


# --------------------------------------------------------------------------- lokasi
def _tree(parent, x, y, sc=1.0, leaf='5FA85A'):
    cone((x, y, .45 * sc), (.10 * sc, .10 * sc, .45 * sc), '8B5A34', parent, (1, 1))
    ball((x, y, 1.20 * sc), (.52 * sc, .46 * sc, .48 * sc), leaf, parent)
    ball((x - .30 * sc, y, 1.02 * sc), (.34 * sc, .32 * sc, .32 * sc), '6FBB63', parent)
    ball((x + .32 * sc, y + .05, 1.06 * sc), (.32 * sc, .30 * sc, .30 * sc), '57A053', parent)


def _house(parent, x, y, w, wall='F1DFC0', roof='E36A3B', door='7A5233', window='9ED3EC'):
    box((x, y, .08), (w, .35, .08), 'C9B08D', .02, parent)
    box((x, y, .80), (w, .60, .72), wall, .03, parent)
    # atap pelana dua bidang miring
    for sg in (-1, 1):
        box((x, y + sg * .30, 1.72), (w + .18, .62, .08), roof, .025, parent, (sg * .52, 0, 0))
    box((x, y, 2.02), (w + .2, .14, .08), 'C9542E', .02, parent)
    if door:
        box((x - w * .22, y - .62, .55), (.34, .04, .78), door, .02, parent)
        ball((x - w * .10, y - .65, .58), (.028, .02, .028), 'F2C063', parent)
    if window:
        box((x + w * .22, y - .62, .92), (.42, .04, .40), 'F5F1E6', .015, parent)
        box((x + w * .22, y - .645, .92), (.34, .03, .32), window, 0, parent)
        box((x + w * .22, y - .66, .92), (.03, .02, .32), 'F5F1E6', 0, parent)


def _fence(parent, x0, x1, y, z=.25, col='D9B46A'):
    n = max(2, int(abs(x1 - x0) / .22))
    for i in range(n + 1):
        x = x0 + (x1 - x0) * i / n
        box((x, y, z + .08), (.028, .028, .30), col, 0, parent)
    for k in range(3):
        box(((x0 + x1) / 2, y, .10 + k * .13), (abs(x1 - x0), .03, .035), col, 0, parent)


def build_set(set_id, light, palette=None, terrace_table=True):
    pal = dict(LIGHT.get(light, LIGHT['pagi']))
    if isinstance(palette, dict):
        for k in ('sky', 'ground', 'far', 'warm', 'grass'):
            v = str(palette.get(k) or '').lstrip('#!').upper()
            if len(v) == 6 and all(c in '0123456789ABCDEF' for c in v):
                pal[k] = v
    g = group((0, 0, 0))
    g.name = 'set.' + set_id
    sky = '!' + pal['sky']
    ground = pal['ground']
    # langit & tanah luas (menutup semua rasio)
    box((0, 6.7, 3.0), (34, .10, 13.0), sky, 0, g)
    box((0, -5.0, -2.0), (34, 36, 2.0), ground, 0, g)
    # tirai tanah di depan kamera agar tepi bawah bingkai selalu tanah (bukan langit) pada sudut lebar
    box((0, -15.6, -3.2), (34, .06, 3.2), ground, 0, g)
    # awan / bukit jauh
    for cx, cz, cs in ((-2.8, 3.2, .55), (1.8, 3.6, .65), (3.6, 2.9, .42)):
        ball((cx, 5.9, cz), (cs * 1.7, .08, cs * .55), '!F6F8FA', g)

    if set_id in ('dapur','kebun'):
        from family_scene import decorate
        decorate(g,set_id)
    elif set_id == 'gang':
        box((0, -.6, -.035), (1.5, 4.0, .025), 'DCC29A', 0, g)
        _house(g, -1.85, 2.9, 1.55, 'F1DFC0', 'E36A3B')
        _house(g, 1.55, 3.05, 1.45, 'BFE0CF', 'D95B37', window='F2D58E')
        _tree(g, -2.95, 1.9, 1.0)
        _tree(g, -.55, 4.0, .8, '6DB364')
        _fence(g, -1.05, .55, 2.1, .28)
        # sudut warung di kanan
        box((2.35, 1.55, .42), (1.15, .60, .34), 'B57945', .03, g)
        box((2.35, 1.55, .62), (1.25, .68, .05), 'D9A066', .02, g)
        for sx in (-1, 1):
            box((2.35 + sx * .55, 1.30, 1.12), (.05, .05, .95), '8B5A34', .01, g)
            box((2.35 + sx * .55, 1.82, 1.12), (.05, .05, .95), '8B5A34', .01, g)
        box((2.35, 1.56, 1.62), (1.42, .86, .07), 'E0663F', .02, g, (.16, 0, 0))
        for i in range(5):
            box((1.86 + i * .24, 1.56, 1.645), (.10, .86, .072), 'F5EFE2', 0, g, (.16, 0, 0))
        for i, (bx, bc) in enumerate(((-.34, 'F2C063'), (-.08, 'D9573F'), (.18, '5FA85A'), (.42, 'F2C063'))):
            ball((2.35 + bx, 1.48, .72), (.09, .09, .07), bc, g)
        if terrace_table:
            # meja teras untuk properti
            box((1.02, .02, .545), (.60, .40, .045), 'A86B3C', .025, g)
            box((1.02, .02, .47), (.50, .32, .10), 'B57945', .02, g)
            for sx in (-1, 1):
                box((1.02 + sx * .25, .02, .24), (.055, .32, .46), '8B5A34', 0, g)
        # pot tanaman & barang kecil
        cone((-.95, 1.65, .16), (.16, .16, .16), 'C9744A', g)
        ball((-.95, 1.65, .52), (.24, .22, .28), '5FA85A', g)
        ball((.55, 2.2, .22), (.16, .16, .12), 'D9B46A', g)
        box((-.35, .5, .06), (.22, .30, .06), 'C9A57A', .02, g)
    elif set_id == 'kelas':
        box((0, 3.55, 1.55), (13, .2, 3.1), 'F1E6CF', 0, g)
        box((0, 3.42, .18), (13, .12, .36), '8FC7C0', .02, g)
        # papan tulis
        box((-0.25, 3.40, 1.62), (1.75, .06, .88), '8B5A34', .03, g)
        box((-0.25, 3.36, 1.62), (1.62, .05, .76), '2F5D50', .02, g)
        for i, w in enumerate((.88, .62, 1.02, .5)):
            box((-.82 + w / 2 + .02, 3.33, 1.84 - i * .13), (w, .02, .035), 'F3F6F1', 0, g)
        # jendela
        for wx in (1.85, -2.15):
            box((wx, 3.40, 1.66), (.86, .05, .78), 'F5F1E6', .02, g)
            box((wx, 3.36, 1.66), (.74, .04, .66), 'BFE3F2', 0, g)
            box((wx, 3.34, 1.66), (.035, .03, .66), 'F5F1E6', 0, g)
            box((wx, 3.34, 1.66), (.74, .03, .035), 'F5F1E6', 0, g)
        # meja guru (slot properti meja di x=.95)
        box((1.00, .04, .555), (.62, .42, .05), 'B57945', .025, g)
        box((1.00, .04, .47), (.54, .34, .10), '9C6A3F', .02, g)
        for sx in (-1, 1):
            box((1.00 + sx * .26, .04, .24), (.055, .34, .46), '8B5A34', 0, g)
        # meja murid di kiri-belakang
        for mx, mz in ((-1.75, .0), (-2.15, .9)):
            box((mx, 1.5 + mz, .50), (.56, .36, .045), 'D9A066', .02, g)
            for sx in (-1, 1):
                for sy in (-1, 1):
                    box((mx + sx * .23, 1.5 + mz + sy * .13, .25), (.04, .04, .48), '8B5A34', 0, g)
        # jam dinding
        ball((.35, 3.42, 2.62), (.18, .04, .18), 'F5F1E6', g)
        ball((.35, 3.38, 2.62), (.13, .03, .13), 'E7EDF2', g)
        box((.35, 3.35, 2.66), (.025, .02, .09), '3A4250', 0, g)
        box((.39, 3.35, 2.62), (.08, .02, .025), '3A4250', 0, g)
        # lantai kayu garis
        for i in range(-3, 4):
            box((i * 1.15, .3, -.028), (.025, 6.0, .012), 'D8BF95', 0, g)
    elif set_id == 'halaman':
        # halaman rumah: rumput, jalan setapak, rumah kecil di kiri belakang, pagar, semak (tanpa sekolah/warung/bel)
        box((0, -4.0, -.003), (8.0, 20.0, .015), pal.get('grass', '84C066'), 0, g)
        box((-.95, -.4, .018), (.52, 4.6, .006), 'E8D5AC', 0, g)
        # rumah di kiri belakang
        box((-1.72, 5.15, .55), (.95, .45, .55), 'F2E3C9', .02, g)
        box((-1.72, 5.15, 1.12), (1.06, .55, .10), 'C96A4A', .02, g, (0, 0, 0))
        box((-1.72, 5.15, 1.24), (.74, .40, .10), 'B85A3C', .02, g)
        box((-2.28, 4.69, .35), (.18, .04, .35), '8B5A34', .015, g)
        box((-1.45, 4.69, .62), (.22, .04, .22), '9ED3EC', 0, g)
        box((-1.44, 4.66, .62), (.025, .025, .22), 'F5F1E6', 0, g)
        box((-1.45, 4.66, .62), (.22, .025, .025), 'F5F1E6', 0, g)
        # pagar rendah di kanan
        _fence(g, 0.55, 2.45, 1.85, .28, 'E6D6B2')
        # semak & pohon jauh
        ball((1.85, 2.35, .24), (.42, .32, .28), '68AD5C', g)
        ball((-2.45, 2.3, .28), (.40, .32, .30), '5FA055', g)
        _tree(g, 2.55, 3.9, .78, '5CA24F')
        # pot kecil di dekat rumah
        cone((-.35, 2.75, .14), (.13, .13, .14), 'C9744A', g)
        ball((-.35, 2.75, .42), (.20, .18, .22), '6DB364', g)
    elif set_id == 'lapangan':
        # rumput & garis
        box((0, -4.0, -.003), (8.0, 20.0, .015), pal.get('grass', '7FBE62'), 0, g)
        for (x, y, sx, sy) in ((0, 3.0, 4.2, .08), (0, -1.6, 4.2, .08), (-1.3, .7, .08, 4.6), (1.3, .7, .08, 4.6)):
            box((x, y, .019), (sx, sy, .006), 'F2F4EE', 0, g)
        # sekolah di kejauhan
        box((-2.4, 4.6, .9), (3.0, .6, 1.8), 'F1E1C4', .03, g)
        for sg in (-1, 1):
            box((-2.4, 4.6 + sg * .32, 1.95), (3.2, .66, .08), 'E36A3B', .025, g, (sg * .50, 0, 0))
        for i in range(4):
            box((-3.5 + i * .72, 4.28, 1.05), (.42, .04, .46), '9ED3EC', 0, g)
            box((-3.5 + i * .72, 4.26, 1.05), (.04, .03, .46), 'F5F1E6', 0, g)
        # tiang bendera
        cone((-1.95, 2.5, 1.5), (.05, .05, 1.5), 'DDE3E8', g)
        box((-1.80, 2.5, 2.68), (.30, .03, .20), 'D93B45', 0, g)
        box((-1.80, 2.5, 2.48), (.30, .03, .20), 'F7F5EF', 0, g)
        # gawang
        for gx in (1.75, 2.75):
            cone((gx, 3.0, .55), (.055, .055, .55), 'F2F4EE', g)
        box((2.25, 3.0, 1.12), (1.10, .07, .07), 'F2F4EE', 0, g)
        # pohon & rumput hias
        _tree(g, 3.3, 2.2, 1.0)
        _tree(g, -3.3, 2.0, .9, '5FA85A')
        _tree(g, -2.6, 4.4, .8, '6DB364')
        for i, (x, y) in enumerate(((-.8, 1.7), (.6, 2.0), (2.0, .9), (-2.0, -.6))):
            ball((x, y, .06), (.16, .12, .07), '9BCF6E', g)
        ball((.0, 3.9, 2.3), (.42, .28, .20), 'F7F1E1', g)
        # bangku cadangan
        box((-1.4, .9, .26), (.8, .26, .05), 'D9A066', .02, g)
        for sx in (-1, 1):
            box((-1.4 + sx * .32, .9, .13), (.05, .22, .26), '8B5A34', 0, g)
    return g
