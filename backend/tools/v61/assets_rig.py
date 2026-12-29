"""Rig karakter kartun 3D V6.1 (gaya A4) — versi ekspresif:
kepala bulat putih gading, mata oval hitam besar, alis terpisah, mulut sederhana, badan pendek berwarna,
lengan & kaki ramping hitam, telapak membulat. Pose/gestur bervariasi + emosi tegas + simbol reaksi 3D."""
from math import sin, cos, pi, sqrt, atan2

from mathutils import Vector

from geometry import ball, box, cone, tube, group
from cast import control, span, cap_lid

IVORY = 'F7E8CE'
IVORY_D = 'E7D2B0'
INK = '211D26'
MOUTH = '3A1B23'
SHOE = '1B1820'
BLUSH = 'F29C8E'
CREAM = 'F2E3C2'


def shade(hex6, f):
    h = str(hex6 or '888888').lstrip('#!')
    if len(h) != 6:
        h = '888888'
    return ''.join('%02X' % max(0, min(255, int(round(int(h[i:i+2], 16) * f)))) for i in (0, 2, 4))


def ease(x):
    x = max(0.0, min(1.0, x))
    return x * x * (3 - 2 * x)


def smooth(a, b, x):
    return ease((x - a) / (b - a)) if b != a else (1.0 if x >= b else 0.0)


def pulse(u, a=0.22, b=0.78):
    u = max(0.0, min(1.0, u))
    return smooth(0.0, a, u) * (1.0 - smooth(b, 1.0, u))


def hold(u, a=0.16, b=0.84):
    """Envelope untuk gestur yang dipegang (naik cepat, tahan, turun di akhir)."""
    u = max(0.0, min(1.0, u))
    return smooth(0.0, a, u) * (1.0 - smooth(b, 1.0, u))


EMO = {
    #          eye   brow_z  brow_in mouth_z mouth_x head_p  roll  body   shock sweat blush
    'netral':  (1.00, .000,  .00,    .00,   1.00,  .00,    .00,   .00,   0.0,  0.0,  0.0),
    'kaget':   (1.30, .075, -.18,    .58,    .82, -.09,    .00,   .045,  1.0,  0.0,  0.0),
    'heran':   (1.12, .045, -.05,    .14,    .90, -.03,    .00,   .010,  0.0,  0.0,  0.0),
    'bingung': (1.04, .032,  .26,    .12,    .90,  .02,    .18,   .00,   0.0,  1.0,  0.0),
    'kesal':   (.70, -.028, -.36,    .02,    .86,  .05,    .00,  -.01,   0.0,  0.0,  0.0),
    'malu':    (.86, -.014,  .28,    .00,    .80,  .26,    .10,  -.02,   0.0,  0.35, 1.0),
    'senang':  (.56, .020,   .04,    .14,   1.34, -.03,    .00,   .014,  0.0,  0.0,  0.7),
    'curiga':  (.80, .035,   .30,    .00,    .84,  .02,    .06,   .00,   0.0,  0.0,  0.0),
    'sedih':   (.86, -.012,  .32,    .00,    .86,  .18,    .04,  -.02,   0.0,  0.4,  0.0),
    'datar':   (.90, .000,   .00,    .00,    .78,  .04,    .00,   .00,   0.0,  0.0,  0.0),
    'takut':   (1.20, .052,  .20,    .26,    .78, -.02,    .00,  -.01,   0.0,  1.0,  0.0),
}


class Actor:
    def __init__(self, spec, variant=0):
        self.spec = spec
        self.id = spec['id']
        self.variant = variant
        self.child = spec.get('rig') == 'anak'
        self.s = s = float(spec.get('scale',.72 if self.child else 1.0))
        self.human = (spec.get('style_type') == 'human_realistic')
        self.skin = (spec.get('skin') or 'E3B088') if (self.human or spec.get('locked')) else IVORY
        self.skin_d = shade(self.skin, .87)
        self.shirt = spec.get('shirt') or '3A8FB7'
        self.pants = spec.get('pants') or '28364A'
        self.hair_col = spec.get('hair_color') or '231D1C'
        self.hair_style = spec.get('hair') or 'pendek'
        self.hat = spec.get('hat') or ''
        self.face_style = spec.get('face') or ''
        self.apron = spec.get('apron') or ''
        self.batik = bool(spec.get('batik') or (spec.get('id') == 'ketua' and not self.apron)) and not self.human
        self.controls = []
        self.sm = {k: 0.0 for k in ('eye', 'brow', 'in', 'mz', 'mx', 'hp', 'roll', 'body', 'shock', 'sweat', 'blush', 'jump')}
        self.sm.update({'eye': 1.0, 'mx': 1.0})
        self.root = root = control(spec['id'])
        self.hip = hip = .84 * s
        self.chest = chest = control(self.id + '.badan', (0, 0, hip), root)
        self.head = head = control(self.id + '.kepala', (0, 0, .38 * s), chest)
        self.hs = hs = (.225 if self.human else .26) * s * ((1.08 if self.human else 1.16) if self.child else 1.0)
        self.hc = (0, 0, .05 * s)
        self._build_head(head)
        self._build_fx(head)
        self._build_body(chest)
        self._build_limbs(root, chest)
        self.controls += [root, chest, head, self.mouth, self.brow_l, self.brow_r,
                          self.hand[1], self.hand[-1], self.foot[1], self.foot[-1],
                          self.eye_objs[1], self.eye_objs[-1], self.fx_shock, self.fx_sweat,
                          self.blush[1], self.blush[-1]]

    # ------------------------------------------------------------------ kepala
    def _build_head(self, head):
        s, hs = self.s, self.hs
        hc = Vector((0, 0, .05 * s))
        ball(hc, (hs, hs * .96, hs), self.skin, head)
        for sg in (-1, 1):
            ball((sg * hs * .95, .02 * s, .04 * s), (.07 * hs, .11 * hs, .15 * hs), self.skin_d, head)
        # mata oval hitam besar + kilau
        self.eye_objs, self.eye_base, self.eye_loc = {}, {}, {}
        for sg in (-1, 1):
            loc = (sg * .345 * hs, -hs * .875, hc.z + .105 * hs)
            if self.human:
                e = ball(loc, (.120 * hs, .060 * hs, .165 * hs), '2B1D16', head)
                ball((0, -.55, -.10), (.52, .42, .62), '4A2C20', e)
                ball((0, -.85, .02), (.30, .30, .40), '1B1310', e)
            else:
                e = ball(loc, (.178 * hs, .075 * hs, .255 * hs), INK, head)
            self.eye_objs[sg] = e
            self.eye_base[sg] = tuple(e.scale)
            self.eye_loc[sg] = loc
            # Kilau mengikuti posisi dan skala mata, termasuk ketika berkedip.
            if self.human:
                ball((-.42, -1.05, .45), (.24, .32, .24), '!FFFFFF', e)
            else:
                ball((-.309, -1.067, .294), (.309, .40, .282), '!FFFFFF', e)
                ball((.253, -1.067, -.255), (.146, .267, .118), '!FFF3E0', e)
        # pipi merona (muncul saat malu/senang)
        self.blush_base = {}
        self.blush = {}
        for sg in (-1, 1):
            b = ball((sg * .585 * hs, -hs * .80, hc.z - .155 * hs), (.135 * hs, .032 * hs, .075 * hs), '!' + BLUSH, head)
            self.blush_base[sg] = tuple(b.scale)
            b.scale = (.0001, .0001, .0001)
            self.blush[sg] = b
        # alis terpisah (lebih tebal & ekspresif)
        self.brow_base_z = hc.z + .43 * hs
        self.brow_l = control('alis.L', (-.345 * hs, -hs * .90, self.brow_base_z), head)
        self.brow_r = control('alis.R', (.345 * hs, -hs * .90, self.brow_base_z), head)
        for b, sg in ((self.brow_l, -1), (self.brow_r, 1)):
            if self.human:
                box((0, 0, 0), (.20 * hs, .045 * hs, .038 * hs), self.hair_col, .010 * hs, b)
            else:
                box((0, 0, 0), (.27 * hs, .06 * hs, .053 * hs), INK, .014 * hs, b)
            b.rotation_euler.y = sg * .10
        # mulut (kontrol rahang)
        self.mouth = control('mulut', (0, -hs * .90, hc.z - .25 * hs), head)
        if self.human:
            ball((0, -hs * .99, hc.z - .02 * hs), (.050 * hs, .075 * hs, .085 * hs), self.skin_d, head)
            ball((0, 0, 0), (.145 * hs, .060 * hs, .052 * hs), '9C4A42', self.mouth)
            ball((0, .008 * hs, -.032 * hs), (.075 * hs, .04 * hs, .028 * hs), 'C06A5E', self.mouth)
        else:
            ball((0, 0, 0), (.205 * hs, .085 * hs, .075 * hs), MOUTH, self.mouth)
            ball((0, .01 * hs, -.045 * hs), (.10 * hs, .05 * hs, .035 * hs), 'B9584F', self.mouth)
        self.mouth.scale = (1, 1, .55)
        for sg in (-1, 1):
            ball((sg * .56 * hs, -hs * .78, hc.z - .14 * hs), (.11 * hs, .03 * hs, .055 * hs), '!F3C9A8', head)
        if self.face_style == 'kumis':
            for sg in (-1, 1):
                ball((sg * .125 * hs, -hs * .93, hc.z - .175 * hs), (.15 * hs, .055 * hs, .06 * hs), '2A211E', head, (0, 0, sg * .25))
        if self.face_style == 'kacamata':
            for sg in (-1, 1):
                tube([(sg * .345 * hs + .235 * hs * cos(i * pi / 12), -hs * .955, hc.z + .105 * hs + .265 * hs * sin(i * pi / 12))
                      for i in range(25)], .036 * hs, '1E1B24', head)
            box((0, -hs * .955, hc.z + .105 * hs), (.15 * hs, .03 * hs, .032 * hs), '1E1B24', 0, head)
        # rambut / penutup kepala
        st = self.hair_style
        hc_col = self.hair_col
        if st == 'hijab':
            ball((0, .20 * hs, hc.z + .02 * hs), (1.10 * hs, 1.04 * hs, 1.08 * hs), hc_col, head)
            ball((0, .05 * hs, hc.z - hs * .78), (.86 * hs, .55 * hs, .62 * hs), hc_col, head)
            ball((0, -.52 * hs, hc.z - hs * .58), (.60 * hs, .40 * hs, .30 * hs), hc_col, head)
        else:
            ball((0, .06 * hs, hc.z + .30 * hs), (1.01 * hs, .96 * hs, .76 * hs), hc_col, head)
            if st == 'jambul':
                for i in (-1, 0, 1):
                    ball((i * .30 * hs, -.45 * hs, hc.z + .72 * hs - abs(i) * .10 * hs), (.20 * hs, .22 * hs, .36 * hs), hc_col, head, (.35, i * .25, 0))
            elif st == 'kuncir':
                for sg in (-1, 1):
                    ball((sg * .92 * hs, .10 * hs, hc.z + .46 * hs), (.24 * hs, .24 * hs, .30 * hs), hc_col, head)
                    ball((sg * .80 * hs, .08 * hs, hc.z + .54 * hs), (.11 * hs, .11 * hs, .11 * hs), 'E4574F', head)
            elif st == 'cepak':
                ball((0, -.30 * hs, hc.z + .52 * hs), (.72 * hs, .45 * hs, .24 * hs), hc_col, head)
            elif st == 'sanggul':
                ball((0, .59 * hs, hc.z + .94 * hs), (.36 * hs, .34 * hs, .36 * hs), hc_col, head)
            elif st == 'pendek':
                ball((0, -.25 * hs, hc.z + .50 * hs), (.72 * hs, .42 * hs, .22 * hs), hc_col, head)
        if self.hat == 'peci':
            cone((0, .02 * hs, hc.z + .88 * hs), (.74 * hs, .72 * hs, .17 * hs), '1B1B25', head, (1.03, .92))

    def _build_fx(self, head):
        """Simbol ekspresi 3D: garis kaget & keringat bingung."""
        hs, s = self.hs, self.s
        self.fx_shock = group((0, .02 * hs, self.hc[2] + hs * 1.18), head)
        for dx, rot in ((-.50, .55), (0.0, 0.0), (.50, -.55)):
            box((dx * hs, 0, .07 * hs), (.063 * hs, .045 * hs, .24 * hs), '!FFD34D', .018 * hs, self.fx_shock, (0, rot, 0))
        self.fx_shock.scale = (.0001, .0001, .0001)
        self.fx_sweat = group((hs * .86, -hs * .42, self.hc[2] + .46 * hs), head)
        ball((0, 0, 0), (.075 * hs, .05 * hs, .11 * hs), '!8FD8F2', self.fx_sweat)
        ball((0, 0, .10 * hs), (.04 * hs, .035 * hs, .05 * hs), '!B9E7F7', self.fx_sweat)
        self.fx_sweat.scale = (.0001, .0001, .0001)

    # ------------------------------------------------------------------ badan
    def _build_body(self, ch):
        s = self.s
        c = self.shirt
        self.torso_z = .19 * s
        cone((0, 0, self.torso_z), (.205 * s, .148 * s, .19 * s), c, ch, (.92, 1))
        ball((0, 0, .365 * s), (.195 * s, .132 * s, .075 * s), c, ch)
        cone((0, 0, .40 * s), (.062 * s, .062 * s, .055 * s), self.skin_d, ch)
        ball((0, -.075 * s, .395 * s), (.10 * s, .045 * s, .03 * s), 'F4EFE2', ch)
        if self.human:
            box((-.075 * s, -.132 * s, .30 * s), (.028 * s, .02 * s, .085 * s), shade(self.shirt, .78), .008 * s, ch, (0, 0, .25))
            box((.075 * s, -.132 * s, .30 * s), (.028 * s, .02 * s, .085 * s), shade(self.shirt, .78), .008 * s, ch, (0, 0, -.25))
        cone((0, 0, -.02 * s), (.175 * s, .125 * s, .085 * s), self.pants, ch)
        if self.apron:
            box((0, -.142 * s, .17 * s), (.135 * s, .016 * s, .155 * s), self.apron, .012 * s, ch)
            box((0, -.142 * s, .04 * s), (.15 * s, .02 * s, .055 * s), self.apron, .012 * s, ch)
            box((0, -.132 * s, .335 * s), (.028 * s, .012 * s, .07 * s), self.apron, .006 * s, ch)
        elif self.batik:
            # motif batik sederhana: belah ketupat krem di dada + lis bawah
            for rz in (.105, .195, .285):
                for rx in ((-.115, 0, .115) if rz != .195 else (-.06, .06)):
                    box((rx * s, -.146 * s, rz * s), (.032 * s, .014 * s, .032 * s), CREAM, .008 * s, ch, (0, 0, pi / 4))
            box((0, -.146 * s, .035 * s), (.15 * s, .012 * s, .022 * s), CREAM, .006 * s, ch)
        else:
            box((.105 * s, -.138 * s, .17 * s), (.048 * s, .012 * s, .05 * s), self.pants, .01 * s, ch)
            if self.spec.get('rig') == 'dewasa' and self.face_style != 'kumis':
                box((0, -.147 * s, .24 * s), (.022 * s, .01 * s, .10 * s), 'F4EFE2', .006 * s, ch)
        if self.spec.get('id') == 'bu_guru':
            # kerah & kancing guru
            for rz in (.14, .22, .30):
                ball((0, -.150 * s, rz * s), (.018 * s, .012 * s, .018 * s), 'F4EFE2', ch)

    # ------------------------------------------------------------------ anggota gerak
    def _build_limbs(self, root, ch):
        s = self.s
        self.sh = .205 * s
        self.arm_len = .235 * s
        self.leg_len = .395 * s
        self.foot, self.hand, self.links = {}, {}, {}
        for sg in (-1, 1):
            foot = control(self.id + '.kaki' + ('L' if sg > 0 else 'R'), (sg * .095 * s, 0, 0), root)
            self.foot[sg] = foot
            ball((0, -.045 * s, .052 * s), (.078 * s, .135 * s, .052 * s), SHOE, foot)
            box((0, -.045 * s, .014 * s), (.085 * s, .15 * s, .014 * s), 'F4EFE2', .01 * s, foot)
            leg_col = self.pants if self.human else INK
            arm_col = self.skin_d if self.human else INK
            thigh = cone((0, 0, 0), (.042 * s, .042 * s, 1), leg_col, root, (.92, 1.06))
            calf = cone((0, 0, 0), (.038 * s, .038 * s, 1), leg_col, root, (.9, 1.04))
            knee = ball((0, 0, 0), (.046 * s, .046 * s, .046 * s), leg_col, root)
            self.links[('leg', sg)] = (thigh, calf, knee)
            hand = control(self.id + '.tangan' + ('L' if sg > 0 else 'R'), (sg * .235 * s, 0, 0), ch)
            self.hand[sg] = hand
            ball((0, 0, 0), ((.050 if self.human else .062) * s, (.043 if self.human else .052) * s, (.055 if self.human else .066) * s), self.skin, hand)
            upper = cone((0, 0, 0), ((.032 if self.human else .036) * s, (.032 if self.human else .036) * s, 1), arm_col, ch, (1, .94))
            fore = cone((0, 0, 0), ((.029 if self.human else .033) * s, (.029 if self.human else .033) * s, 1), arm_col, ch, (1, .92))
            elbow = ball((0, 0, 0), ((.035 if self.human else .039) * s,) * 3, arm_col, ch)
            if self.human:
                ball((sg * .205 * s, 0, .285 * s), (.080 * s, .084 * s, .086 * s), self.shirt, ch)
            self.links[('arm', sg)] = (upper, fore, elbow)
            self.controls += [foot, hand, thigh, calf, knee, upper, fore, elbow]

    # ------------------------------------------------------------------ pose
    def pose(self, f, st):
        s, hs = self.s, self.hs
        root, ch, head = self.root, self.chest, self.head
        pos = st.get('pos') or (0, 0, 0)
        yaw = st.get('yaw', 0.0)
        root.location = Vector(pos)
        root.rotation_euler = (0, 0, yaw)
        walk = st.get('walk')
        run = bool(walk and walk.get('kind') == 'lari')
        ph = walk.get('phase', 0.0) if walk else 0.0
        amp_w = 1.0 if walk else 0.0
        stride = (.25 if run else .17) * s * amp_w
        lift = (.105 if run else .062) * s * amp_w
        bob = (.024 if run else .017) * amp_w * abs(sin(ph))
        lean_w = (.17 if run else .055) * amp_w
        gest = {g['verb']: g for g in (st.get('gestures') or [])}
        # ---------- emosi target (dari build) + halus
        emo = st.get('emotion') or 'netral'
        tgt = EMO.get(emo, EMO['netral'])
        sm = self.sm
        keys = ('eye', 'brow', 'in', 'mz', 'mx', 'hp', 'roll', 'body', 'shock', 'sweat', 'blush')
        k = .30 if st.get('emo_fast') else .38
        for i, key in enumerate(keys):
            sm[key] += (tgt[i] - sm[key]) * k
        if 'kaget' in gest:
            a_k = pulse(gest['kaget']['u'], .08, .70)
            sm['jump'] += (a_k - sm['jump']) * .48
        else:
            sm['jump'] *= .78
        if walk:
            sm['brow'] += (0.0 - sm['brow']) * .25
        # bicara: alis ikut naik-turun sedikit & mulut mengikuti envelope suara
        talk = max(0.0, min(1.0, st.get('talk', 0.0)))
        # ---------- tubuh
        chest_z = self.hip + bob + sm['body'] + .012 * abs(sin(f * .62)) * (1.0 if 'tertawa' in gest else 0.0)
        chest_z += sm['jump'] * .075 * s
        ch.location = (0, 0, chest_z)
        ch.rotation_euler = (lean_w + .02 * sm['hp'], .025 * sin(ph) * amp_w, 0)
        # ---------- arah pandang (aim_local: vektor root-local dari kepala ke fokus)
        aim = st.get('aim_local')
        aim_yaw, aim_pitch = 0.0, 0.0
        if aim is not None:
            ax, ay, az = aim
            flat = sqrt(ax * ax + ay * ay) + 1e-5
            aim_yaw = max(-.70, min(.70, atan2(ax, -ay))) * .78
            aim_pitch = max(-.42, min(.42, -atan2(az, flat))) * .55
        head_pitch = -.02 + aim_pitch + sm['hp'] + .015 * sin(f * .06 + self.variant)
        head_yaw = aim_yaw + .04 * sin(f * .045 + self.variant)
        head_roll = sm['roll']
        # gestur kepala
        if 'mengangguk' in gest:
            u = gest['mengangguk']['u']
            head_pitch += sin(u * pi * 3) * .16 * pulse(u, .08, .92)
        if 'menggeleng' in gest:
            u = gest['menggeleng']['u']
            head_yaw += sin(u * pi * 4) * .26 * pulse(u, .05, .95)
        if 'tatap' in gest:
            head_yaw += .18 * pulse(gest['tatap']['u'])
        if 'tertawa' in gest:
            head_pitch -= .11 * pulse(gest['tertawa']['u'], .12, .92)
            head_roll += .07 * sin(f * .29) * pulse(gest['tertawa']['u'], .1, .9)
        if 'garuk_kepala' in gest:
            head_roll += .10 * sin(f * .18) * hold(gest['garuk_kepala']['u'])
        head.location = (0, 0, .38 * s)
        head.rotation_euler = (head_pitch, head_roll + .02 * sin(f * .05 + self.variant), head_yaw)
        # ---------- mata, alis, mulut, pipi, simbol
        blink = .12 if ((f + 23 * self.variant) % 83) < 3 else 1.0
        if 'tertawa' in gest or 'kaget' in gest:
            blink = 1.0
        ez = sm['eye'] * blink
        ex = 1.0 + (sm['eye'] - 1.0) * .45
        look_dx = max(-.03, min(.03, aim_yaw * .035)) * hs
        for sg in (-1, 1):
            e = self.eye_objs[sg]
            bx, by, bz = self.eye_base[sg]
            e.scale = (bx * ex, by, bz * ez)
            lx, ly, lz = self.eye_loc[sg]
            e.location = (lx + look_dx, ly, lz + (aim_pitch * .02 * hs))
        talk_brow = .012 * s * min(1.0, talk * 3) * (0.5 + 0.5 * sin(f * .47 + self.variant))
        for b, sg in ((self.brow_l, -1), (self.brow_r, 1)):
            extra = 0.0
            if emo in ('bingung', 'curiga') and sg > 0:
                extra = .05 * s
            b.location = (sg * .345 * hs, -hs * .90, self.brow_base_z + sm['brow'] + extra + talk_brow)
            b.rotation_euler = (0, sg * (.10 + sm['in'] * .7), 0)
        mouth_x = sm['mx'] * (1.0 - .06 * talk)
        mouth_z = .40 + 1.55 * talk + sm['mz'] + .08 * sin(f * .33 + self.variant) * talk
        if 'tertawa' in gest:
            mouth_z = max(mouth_z, .45 + 1.15 * pulse(gest['tertawa']['u'], .15, .9) + .25 * abs(sin(f * .5)))
            mouth_x *= 1.08
        if 'makan' in gest:
            a_m = hold(gest['makan']['u'], .12, .92)
            chew = .5 + .5 * sin(f * .55 + self.variant)
            mouth_z = max(mouth_z, (.34 + .62 * chew) * a_m)
            mouth_x *= 1.0 + .06 * chew * a_m
        self.mouth.scale = (mouth_x, 1.0, mouth_z)
        self.mouth.location = (0, -hs * .90, .05 * s - .25 * hs)
        # pipi merona & simbol
        for sg in (-1, 1):
            bx, by, bz = self.blush_base[sg]
            v = max(.001, sm['blush'])
            self.blush[sg].scale = (bx * v, by, bz * v)
        sv = max(.0001, sm['shock'])
        self.fx_shock.scale = (sv, sv, sv)
        sw = max(.0001, sm['sweat'])
        self.fx_sweat.scale = (sw, sw, sw)
        # ---------- kaki (IK 2 ruas, langkah punya berat)
        for sg in (-1, 1):
            foot = self.foot[sg]
            if walk:
                p = ph + (0 if sg > 0 else pi)
                fy = -cos(p) * stride
                fz = max(0.0, sin(p)) * lift
                fx = sg * .095 * s
                pitch_f = -.18 * max(0.0, sin(p))
            else:
                fy, fz, fx, pitch_f = 0.0, 0.0, sg * .095 * s, 0.0
            fz += sm['jump'] * .075 * s
            foot.rotation_euler = (pitch_f, 0, 0)
            hip_j = Vector((sg * .092 * s, 0, ch.location.z))
            ankle = Vector((fx, fy + .012 * s, fz + .072 * s))
            L = self.leg_len
            line = ankle - hip_j
            d = max(1e-5, line.length)
            if d > 2 * L - .002:
                ankle = hip_j + line * ((2 * L - .002) / d)
                line = ankle - hip_j
                d = line.length
            foot.location = (ankle.x, ankle.y - .012 * s, ankle.z - .072 * s)
            ln = line.normalized()
            pole = Vector((0, -1, 0))
            pole = pole - ln * pole.dot(ln)
            pole = pole.normalized() if pole.length > 1e-5 else Vector((0, -1, 0))
            mid = (hip_j + ankle) / 2 + pole * sqrt(max(0.0, L * L - d * d / 4))
            thigh, calf, knee = self.links[('leg', sg)]
            span(thigh, hip_j, mid)
            span(calf, mid, ankle)
            knee.location = mid
        # ---------- tangan (IK 2 ruas) + gestur
        base_hand = {}
        for sg in (-1, 1):
            if walk:
                sw = (.23 if run else .105) * s
                hy = -sg * cos(ph) * sw
                hz = .02 * s + (.16 if run else .035) * s * (0.5 + 0.5 * sin(ph * 2 + (0 if sg > 0 else pi)))
                hx = sg * (.248 if not run else .228) * s
            else:
                hx = sg * .247 * s
                hy = -.025 * s
                hz = .015 * s + .007 * s * sin(f * .09 + self.variant + sg)
            base_hand[sg] = Vector((hx, hy, hz))
        hand_target = {1: Vector(base_hand[1]), -1: Vector(base_hand[-1])}
        arm_max = 1.86 * self.arm_len

        def aim_point(scale=.86, lift_z=0.0):
            """Titik sasaran tangan dari arah aim (chest-local), dibatasi jangkauan."""
            if aim is None:
                return None
            v = Vector((aim[0], aim[1], aim[2] + chest_z - .30 * s * 0))  # aim relatif kepala; perkiraan chest
            v = Vector((aim[0], aim[1], aim[2] - .40 * s + .05 * s + lift_z))
            if v.length < 1e-4:
                return None
            return v.normalized() * min(arm_max * scale, max(.25 * s, v.length * .82))

        # gestur dengan properti / menunjuk: arahkan ke benda
        if 'tekan' in gest:
            a = pulse(gest['tekan']['u'])
            tgt_p = aim_point(.92) or Vector((.36 * s, -.46 * s, -.04 * s))
            hand_target[1] = hand_target[1].lerp(tgt_p, a)
            ch.rotation_euler.x += .07 * a
        if 'tunjuk' in gest:
            a = hold(gest['tunjuk']['u'], .16, .82)
            tgt_p = aim_point(.98, lift_z=.12 * s) or Vector((.52 * s, -.34 * s, .26 * s))
            tgt_p.z = max(tgt_p.z, .10 * s)
            hand_target[1] = hand_target[1].lerp(tgt_p, a)
            ch.rotation_euler.x += .04 * a
        if 'angkat' in gest:
            a = hold(gest['angkat']['u'], .18, .86)
            hand_target[1] = hand_target[1].lerp(Vector((.245 * s, -.315 * s, .215 * s)), a)
            if aim is not None:
                hand_target[1].y -= .03 * a
        if 'pegang' in gest:
            a = hold(gest['pegang']['u'], .18, .9)
            hand_target[1] = hand_target[1].lerp(Vector((.24 * s, -.285 * s, .06 * s)), a)
        if 'sodorkan' in gest:
            a = hold(gest['sodorkan']['u'], .2, .86)
            tgt_p = aim_point(.9, lift_z=.14 * s) or Vector((.44 * s, -.38 * s, .15 * s))
            tgt_p.z = max(tgt_p.z, .08 * s)
            hand_target[1] = hand_target[1].lerp(tgt_p, a)
        if 'taruh' in gest:
            a = pulse(gest['taruh']['u'])
            hand_target[1] = hand_target[1].lerp(Vector((.34 * s, -.36 * s, -.04 * s)), a)
        if 'lambai' in gest:
            a = pulse(gest['lambai']['u'])
            hand_target[1] = hand_target[1].lerp(Vector((.37 * s + .075 * s * sin(f * .52), -.05 * s, .54 * s)), a)
        if 'tepuk_dahi' in gest:
            a = pulse(gest['tepuk_dahi']['u'], .14, .72)
            hand_target[1] = hand_target[1].lerp(Vector((.085 * s, -.305 * s, .475 * s)), a)
            head_pitch += .10 * a
        if 'garuk_kepala' in gest:
            u = gest['garuk_kepala']['u']
            a = hold(u, .16, .84)
            hand_target[1] = hand_target[1].lerp(Vector(((.275 + .035 * sin(f * .5)) * s, -.12 * s, .505 * s)), a)
        if 'tepuk_tangan' in gest:
            u = gest['tepuk_tangan']['u']
            a = pulse(u, .12, .9)
            sep = (.035 + .055 * abs(sin(f * .85))) * s
            hand_target[1] = hand_target[1].lerp(Vector((sep, -.31 * s, .225 * s)), a)
            hand_target[-1] = hand_target[-1].lerp(Vector((-sep, -.31 * s, .225 * s)), a)
        if 'kaget' in gest:
            a = pulse(gest['kaget']['u'], .06, .66)
            hand_target[1] = hand_target[1].lerp(Vector((.36 * s, -.17 * s, .255 * s)), a)
            hand_target[-1] = hand_target[-1].lerp(Vector((-.36 * s, -.17 * s, .255 * s)), a)
        if 'angkat_bahu' in gest:
            a = pulse(gest['angkat_bahu']['u'], .2, .8)
            hand_target[1] = hand_target[1].lerp(Vector((.335 * s, -.08 * s, .115 * s)), a)
            hand_target[-1] = hand_target[-1].lerp(Vector((-.335 * s, -.08 * s, .115 * s)), a)
        if 'menunduk' in gest:
            a = pulse(gest['menunduk']['u'], .18, .86)
            hand_target[1] = hand_target[1].lerp(Vector((.222 * s, .015 * s, -.012 * s)), a)
            hand_target[-1] = hand_target[-1].lerp(Vector((-.222 * s, .015 * s, -.012 * s)), a)
        if 'tertawa' in gest:
            a = pulse(gest['tertawa']['u'], .14, .9)
            hand_target[1] = hand_target[1].lerp(Vector((.275 * s, -.235 * s, .07 * s)), a)
            hand_target[-1] = hand_target[-1].lerp(Vector((-.275 * s, -.235 * s, .07 * s)), a)
        if 'sedikit' in gest:
            a = hold(gest['sedikit']['u'], .16, .86)
            wob = .018 * s * sin(f * .5 + self.variant)
            hand_target[-1] = hand_target[-1].lerp(Vector((-.095 * s + .02 * s * abs(sin(f * .4)), -.335 * s, .27 * s + wob)), a)
        if 'teteskan' in gest:
            a = hold(gest['teteskan']['u'], .12, .88)
            hand_target[1] = hand_target[1].lerp(Vector((.33 * s, -.33 * s, .37 * s + .015 * s * sin(f * .12))), a)
        if 'sembunyi' in gest:
            a = hold(gest['sembunyi']['u'], .26, .92)
            hand_target[1] = hand_target[1].lerp(Vector((.215 * s, .17 * s, .13 * s)), a)
        if 'buka_tas' in gest:
            a = hold(gest['buka_tas']['u'], .15, .9)
            hand_target[1] = hand_target[1].lerp(Vector((.225 * s, -.365 * s, -.14 * s + .03 * s * sin(f * .8))), a)
        if 'makan' in gest:
            a = hold(gest['makan']['u'], .12, .92)
            hand_target[1] = hand_target[1].lerp(Vector((.205 * s, -.325 * s, .17 * s)), a)
            cyc = .5 + .5 * sin(f * .46 + self.variant)
            hand_target[-1] = hand_target[-1].lerp(Vector((-.06 * s, -.345 * s, (.16 + .255 * cyc) * s)), a)
        if st.get('grip'):
            hand_target[1]=Vector(st['grip'])

        head.rotation_euler = (head_pitch, head_roll + .02 * sin(f * .05 + self.variant), head_yaw)
        self.hand_local = {}
        for sg in (-1, 1):
            hand = self.hand[sg]
            sh = Vector((sg * self.sh, 0, .285 * s))
            tgt = Vector(hand_target[sg])
            if st.get('carry_basin'):
                tgt = Vector((sg*.332*s, -.405*s, .204*s))
            L = self.arm_len
            line = tgt - sh
            d = max(1e-5, line.length)
            if d > 2 * L - .004:
                tgt = sh + line * ((2 * L - .004) / d)
                line = tgt - sh
                d = line.length
            ln = line.normalized()
            pole = Vector((sg * .22, .55, -.25))
            pole = pole - ln * pole.dot(ln)
            pole = pole.normalized() if pole.length > 1e-5 else Vector((sg * .3, .3, -.2))
            mid = (sh + tgt) / 2 + pole * sqrt(max(0.0, L * L - d * d / 4))
            upper, fore, elbow = self.links[('arm', sg)]
            span(upper, sh, mid)
            span(fore, mid, tgt)
            elbow.location = mid
            hand.location = tgt
            hand.rotation_euler = (0, 0, sg * .25)
            self.hand_local[sg] = Vector(tgt)

    def hand_world(self, sign=1):
        return self.last_root @ (self.hand_local[sign] + Vector((0, 0, self.chest.location.z)))

    def bind_root(self, pos, yaw):
        from mathutils import Matrix
        self.last_root = Matrix.Translation(Vector(pos)) @ Matrix.Rotation(yaw, 4, 'Z')
