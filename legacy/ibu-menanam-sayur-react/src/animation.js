// Mesin gambar yang sama untuk pratinjau React dan ekspor Node.
// Parameter target hanya dibutuhkan bila sudah ada sebuah canvas di halaman.
export function createAnimation({ createCanvas, Path2D, envelope, episode, target }) {
  const { PI, sin, cos, abs, min, max, pow, sqrt, floor, atan2, exp, hypot } = Math,
    TAU = PI * 2
  const W = 720,
    H = 1280,
    canvas = target ?? createCanvas(W, H),
    ctx = canvas.getContext('2d')
  let c = ctx,
    t = 0
  const ink = '#291c32',
    dink = '#241931',
    white = '#fffbeb',
    yellow = '#ffe23e',
    root = '#613e37'
  const clamp = (v, l = 0, h = 1) => min(h, max(l, v)),
    mix = (a, b, k) => a + (b - a) * k
  function smooth(a, b, v = t) {
    let f = clamp((v - a) / (b - a))
    return f * f * (3 - 2 * f)
  }
  const pulse = (a, d, v = t) => sin(PI * clamp((v - a) / d)),
    win = (a, b, d, e) => smooth(a, b) - smooth(d, e)
  function back(a, b, v = t, k = 1.8) {
    let u = clamp((v - a) / (b - a)) - 1
    return 1 + (1 + k) * u ** 3 + k * u * u
  }
  let seed = 99
  function rand() {
    seed = (1664525 * seed + 1013904223) >>> 0
    return seed / 4294967296
  }
  function gradient(g, cs) {
    cs.forEach((z, i) =>
      typeof z === 'string' ? g.addColorStop(i / (cs.length - 1), z) : g.addColorStop(z[0], z[1]),
    )
    return g
  }
  const lin = (a, b, x, y, ...cs) => gradient(c.createLinearGradient(a, b, x, y), cs),
    vert = (y, e, ...cs) => lin(0, y, 0, e, ...cs),
    rad = (x, y, r, ...cs) => gradient(c.createRadialGradient(x, y, 0, x, y, r), cs)
  function tf(x = 0, y = 0, r = 0, s = 1, sy = s) {
    c.save()
    c.translate(x, y)
    if (r) c.rotate(r)
    c.scale(s, sy)
  }
  const end = () => c.restore()
  function alpha(a) {
    c.globalAlpha *= clamp(a)
  }
  function style() {
    c.lineJoin = 'round'
    c.lineCap = 'round'
    c.imageSmoothingQuality = 'high'
    c.textAlign = 'center'
    c.textBaseline = 'middle'
  }
  function finish(f, s, w = 2) {
    if (f) {
      c.fillStyle = f
      c.fill()
    }
    if (s) {
      c.strokeStyle = s
      c.lineWidth = w
      c.stroke()
    }
  }
  function oval(x, y, w, h, f, s, l = 2, r = 0) {
    c.beginPath()
    c.ellipse(x, y, Math.abs(w), Math.abs(h), r, 0, TAU)
    finish(f, s, l)
  }
  function dot(x, y, r, f, s, l = 2) {
    oval(x, y, r, r, f, s, l)
  }
  function box(x, y, w, h, r, f, s, l = 2) {
    c.beginPath()
    if (r) c.roundRect(x, y, w, h, r)
    else c.rect(x, y, w, h)
    finish(f, s, l)
  }
  function path(d, f, s, w = 2) {
    let p = new Path2D(d)
    if (f) {
      c.fillStyle = f
      c.fill(p)
    }
    if (s) {
      c.lineWidth = w
      c.strokeStyle = s
      c.stroke(p)
    }
    return p
  }
  const line = (d, s, w) => path(d, null, s, w)
  function label(str, x, y, size, color, font = 'Pekat', stroke, sw = 3) {
    c.font = size + 'px ' + font
    c.textAlign = 'center'
    c.textBaseline = 'middle'
    if (stroke) {
      c.strokeStyle = stroke
      c.lineWidth = sw
      c.strokeText(str, x, y)
    }
    c.fillStyle = color
    c.fillText(str, x, y)
  }
  function sparkle(x, y, s, r = 0, color = '#fffdd1') {
    if (s <= 0) return
    tf(x, y, r, s)
    path('M0 -1.45 Q.08 -.11 1 0 Q.09 .11 0 1.45 Q-.08 .1 -1 0 Q-.08 -.12 0 -1.45', color)
    end()
  }
  function leaf(x, y, r, s, col = 0) {
    tf(x, y, r, s)
    const palette = [
      ['#d8ed58', '#85c83f', '#388f47', '#336d3b'],
      ['#b0eb61', '#60b94c', '#278050', '#175c40'],
      ['#8adf8a', '#34ac78', '#158269', '#175947'],
      ['#f3f679', '#b9d938', '#80b42f', '#467733'],
      ['#85d59a', '#258969', '#11735e', '#124f40'],
    ][col]
    path(
      'M0 0 Q-45 -28 -14 -76 Q-6 -88 5 -103 C11 -83 40 -77 29 -38 Q24 -16 0 0Z',
      lin(-26, -20, 18, -85, palette[2], palette[1], palette[0]),
      palette[3],
      2.2,
    )
    path('M0 -1 C-4 -33 4 -62 6 -93 Q13 -40 0 -1Z', '#faffb974')
    path('M0 -2 Q1 -35 6 -90 Q38 -45 0 -2', '#11543e20')
    line('M1 -30 Q10 -46 21 -50 M2 -49 Q-6 -64 -12 -66', '#ffffc57a', 2.7)
    end()
  }
  function flower(x, y, s, r = 0, p = 0) {
    tf(x, y, r, s)
    for (let i = 0; i < 5; i++) {
      c.rotate(TAU / 5)
      oval(
        0,
        -13,
        10.5,
        14.5,
        vert(
          -28,
          -2,
          ...[
            ['#ffffff', '#fff0aa'],
            ['#ffc772', '#ff713c'],
            ['#ffb49a', '#fa4360'],
          ][p],
        ),
        '#7b4d322d',
        1.3,
      )
    }
    dot(0, 0, 9, rad(-2, -4, 12, '#ffff6d', '#ffae03', '#e46f18'), '#e69929', 1.5)
    end()
  }
  function cloud(x, y, s) {
    tf(x, y, 0, s)
    path(
      'M-170 0 C-180 -25 -144 -46 -110 -43 C-97 -85 -45 -91 -14 -74 C20 -153 130 -110 120 -44 C216 -36 178 12 119 9 L-115 12 Q-153 11 -170 0',
      vert(-95, 16, '#fffef0', '#fff3d6'),
    )
    end()
  }
  function roof(x, y) {
    tf(x, y)
    box(-800, 70, 2800, 67, 6, vert(78, 136, '#943634', '#632e34'))
    box(-800, 60, 2800, 52, 5, vert(60, 112, '#e67143', '#ffab60', '#dc6737'), '#8b4736', 2)
    box(-800, -205, 2800, 291, 0, '#b3402b')
    for (let j = 0; j < 3; j++)
      for (let i = -8; i <= 16; i++) {
        tf(i * 114 - 13 + j * 6, -220 + j * 98)
        box(0, 0, 115, 104, 7, vert(0, 104, '#ff8b46', '#ee5d2e', '#d54725'), '#b94728', 2)
        box(13, 11, 6, 71, 3, '#ffac61')
        box(78, 7, 26, 78, 4, '#af3d27a0')
        path(
          'M-26 7Q0 -6 26 7L33 101Q24 126 0 125Q-26 124 -33 101Z',
          lin(-31, 0, 30, 0, '#ce4927', '#fa7437', '#ff8646', '#e54d23'),
          '#b34028',
          2,
        )
        oval(0, 100, 33, 20, vert(81, 120, '#ff9752', '#f4793c', '#c0452b'), '#b84226', 2)
        line('M-16 93 Q-5 87 10 91', '#ffaf6855', 5)
        end()
      }
    end()
  }
  function building() {
    box(-1500, 280, 3600, 940, 0, vert(280, 970, '#f2b26c', '#ffe7a6', '#ffe6a0'))
    box(-1500, 250, 3600, 127, 0, '#ac594559')
    for (let i of [-570, -150, 280, 716, 1144]) {
      tf(i, 390)
      box(-26, -26, 383, 520, 6, '#ffc577', '#cf834c', 5)
      box(-16, -19, 360, 500, 7, '#a25038', '#853e30', 6)
      box(-2, -3, 330, 470, 2, '#205961', '#753733', 5)
      for (let j = 0; j < 2; j++) {
        tf(j * 161 + 6, 5)
        box(0, 0, 156, 500, 1, lin(0, 0, 156, 0, '#2b9185', '#329e92', '#237774'), '#195d60', 3)
        for (let k = 0; k < 2; k++) {
          let u = k * 237 + 16
          box(17, u, 123, 209, 4, '#19565c')
          box(25, u + 9, 113, 200, 2, vert(u, u + 209, '#1c6a70', '#248283'))
          if (!k) path('M25 138 L139 39 L139 79 L25 178 M25 194 L139 95 L139 106 L25 205', '#93e9dc1b')
        }
        box(10, 3, 136, 4, 1, '#55b7a7')
        end()
      }
      box(145, 204, 51, 13, 5, '#b86b38')
      dot(152, 211, 9, '#ffc154')
      dot(185, 211, 9, '#ffc154')
      end()
    }
    tf(0, 76, 0, 1, 0.79)
    roof(0, 221)
    end()
  }
  function bushes(y, seed0, close = false) {
    seed = seed0
    for (let i = -17; i < 34; i++) {
      let x = i * 48 + rand() * 12,
        q = y + 42 * rand()
      oval(x, q + 29, 90, 88, vert(q - 55, q + 78, close ? '#77b744' : '#65b251', '#317849'))
      for (let k = -2; k <= 2; k++)
        leaf(
          x,
          q + 48,
          k * 0.58 + 0.23 * rand(),
          0.7 + rand() * (close ? 0.85 : 1.57),
          [0, 1, 2, 4, 3][floor(rand() * 5)],
        )
      if (i % 2 === 0)
        flower(x + rand() * 50, q - 57 - rand() * 28, 0.5 + 0.4 * rand(), rand(), floor(rand() * 3))
    }
  }
  function fence() {
    for (let i = -11; i < 19; i++) {
      tf(i * 83, 578)
      box(0, 0, 74, 299, 20, lin(0, 0, 74, 0, '#d98a51', '#ffca7c', '#fdac66'), '#984630', 2)
      dot(37, 80, 6, '#ba6733')
      end()
    }
    box(-1100, 692, 3100, 52, 3, vert(690, 752, '#ffc672', '#e88442'), '#9f4c38')
  }
  function layer(fn, x = -810, y = -240, w = 2140, h = 1400, k = 1) {
    let buf = createCanvas(Math.ceil(w * k), Math.ceil(h * k))
    c = buf.getContext('2d')
    c.scale(k, k)
    c.translate(-x, -y)
    style()
    fn()
    c = ctx
    return () => c.drawImage(buf, x, y, w, h)
  }
  const bg = layer(() => {
    building()
    fence()
    bushes(761, 77)
  })
  function sky() {
    box(-1600, -800, 3600, 2250, 0, vert(-300, 413, '#42bdda', '#a8e3ec', '#ffefc5'))
    for (let i = -3; i <= 3; i++) cloud(459 * i + 13 * t, 10 + 55 * cos(i * 2), 1.11)
    bg()
  }
  function gold(x, y, r) {
    dot(
      x,
      y,
      r,
      rad(x - r * 0.35, y - r * 0.5, 1.43 * r, '#fff889', '#ffbe15', '#dc6708'),
      '#934029',
      1.6,
    )
    oval(x - r * 0.32, y - r * 0.43, r * 0.27, r * 0.19, '#ffffe8', null, 0, -0.49)
  }
  function coat(isDad, x, y) {
    tf(x, y)
    let base = isDad ? ['#0caf97', '#027e72', '#154951'] : ['#ff6647', '#e33436', '#9e2236']
    path(
      'M-153 268 Q-152 115 -126 58 Q-117 25 -68 17 L74 17 Q123 24 134 68 Q156 140 153 272 Z',
      rad(-72, 72, 287, ...base),
      ink,
      3,
    )
    path('M-112 39 Q-64 124 77 115 Q125 102 124 47 Q58 1 -112 39', '#571a2b3b')
    if (isDad) {
      box(-9, 58, 29, 212, 9, '#02484738')
      line('M-7 79L-7 255', '#5fe2be70', 2)
      for (let j = 0; j < 3; j++) gold(5, 117 + 46 * j, 9.5)
      path('M-107 131L-44 131L-45 182Q-76 207 -105 182Z', '#077267', '#055d5e', 2)
      box(-110, 126, 69, 9, 2, '#ffcc5e')
      box(-105, 136, 58, 4, 2, '#06494040')
    } else {
      for (let j = 0; j < 2; j++) gold(0, 168 + 54 * j, 8)
      line('M-1 130 L-1 272', '#8c1d3037', 4)
    }
    end()
  }
  function arm(dad, side, ax, ay, hx, hy, bow = 0) {
    let x = ax + side * 114,
      y = ay + 99,
      dx = hx - x,
      dy = hy - y
    let ex = x + dx * 0.42 + side * 34 + bow,
      ey = y + dy * 0.48 + 52
    let a = atan2(hy - ey, hx - ex),
      x1 = hx - 22 * cos(a),
      y1 = hy - 22 * sin(a)
    let d = 'M' + x + ' ' + y + ' Q' + ex + ' ' + ey + ' ' + x1 + ' ' + y1
    line(d, ink, 64)
    line(
      d,
      lin(
        x,
        y - 18,
        ex + 9,
        ey + 18,
        ...(dad ? ['#13a58d', '#058475', '#075b60'] : ['#ff6046', '#dd3736', '#ab2739']),
      ),
      59,
    )
    tf(hx, hy, a)
    box(-48, -28, 42, 56, 13, vert(-29, 27, '#473249', '#21192f'), ink, 2)
    box(-44, -20, 6, 40, 3, '#fff3d917')
    end()
  }
  const cream = (x, y, s) =>
    rad(x - s * 0.38, y - s * 0.5, s * 1.54, '#fffff5', '#fff8e9', [0.79, '#efe4d2'], '#c4b3a8')
  function mitten(x, y, r = 0, p = 0, flip = 1, s = 1) {
    tf(x, y, r, s * flip, s)
    if (p > 0.05)
      box(
        -3,
        -30 - 41 * p,
        28,
        50 + 41 * p,
        14,
        lin(-4, 0, 25, 0, '#fff6e3', '#fffef5', '#e4cbb4'),
        ink,
        2.5,
      )
    oval(0, 0, 34, 33, cream(0, 0, 34), ink, 2.6)
    path('M-23 14C-38 8 -47 -12 -35 -19Q-22 -25 -14 -9', vert(-18, 12, '#fffdf0', '#eddbc5'), ink, 2.2)
    end()
  }
  function blink(arr) {
    let b = 0
    for (let v of arr) b = max(b, pulse(v, 0.146))
    return b
  }
  function tear(x, y, s) {
    if (s < 0.01) return
    tf(x, y, 0.21, s)
    path(
      'M0 -34 C-14 -14 -31 2 -19 23 C-8 42 22 34 22 12 Q22 -4 0 -34Z',
      vert(-31, 33, '#b8ffff', '#45cbff', '#1797e7'),
      '#174970',
      2.8,
    )
    oval(-9, 6, 5.8, 9.8, 'white', null, 0, 0.32)
    end()
  }
  function eye(x, y, side, gx, gy, bl, gig, shock, dad) {
    tf(x, y)
    let a = 1 - clamp(bl + gig),
      width = (dad ? 22.8 : 24) + shock * 2.5
    if (a > 0.16) {
      tf(0, 0, 0, 1, a)
      oval(0, 0, width, 36 + shock * 5, vert(-32, 35, '#302037', '#201427', '#442136'), ink, 1.8)
      oval(0, 20 + shock * 4, width * 0.62, 8, '#ff966e38')
      dot(-6.5, -13 - shock * 4, 8.3, '#fff')
      dot(8, 7, 3.8, '#ffefe4')
      end()
    } else line('M-22 3 Q-1 ' + (-2 - 31 * gig) + ' 22 3', ink, 11)
    if (!dad && gig < 0.5 && a > 0.2) {
      tf(0, 0, 0, side, a)
      line('M15 -19 Q26 -21 28 -30', ink, 5.2)
      end()
    }
    end()
  }
  function face(dad, gx, gy, bl, gig, shock, troubled, speak, open, round) {
    let w = dad ? 74 : 66
    for (let s of [-1, 1]) {
      let x = s * w
      oval(s * (w + 21), 50, 25, 11, vert(40, 63, '#ffceac', '#ff9d83'), '#a95f513d', 2)
      oval(s * (w + 27), 47, 8, 3, '#fff4ca90')
      eye(x + gx * 10, 9 + gy * 8, s, gx, gy, bl, gig, shock, dad)
      tf(
        x,
        -(dad ? 69 : 51) - shock * 22 - troubled * (s === 1 ? 24 : -5),
        s * (0.09 + troubled * 0.32 - shock * 0.04),
      )
      line('M-26 3Q-1 -14 26 3', '#3b2130', dad ? 13 : 11)
      end()
    }
    if (dad) {
      line(
        'M' + (-196 - 29 * gx) + ' -30 L-123 0 M124 0 L' + (196 - 29 * gx) + ' -29 M-21 7 Q0 -5 21 7',
        ink,
        12,
      )
      for (let s of [-1, 1]) {
        dot(s * w, 6, 54, '#ffffef0e', '#302231', 12.8)
        line('M' + (s * w - 34) + ' -21 l13 -10', '#fffdf5', 7.5)
        line('M' + (s * w - 16) + ' -35 l3 -1', '#fffdf5', 4)
      }
      path(
        'M0 45 C-29 20 -48 61 -71 43 Q-69 72 -26 63 Q-5 61 0 55 Q28 72 55 61 Q71 55 71 43 C44 60 34 24 0 45Z',
        vert(36, 65, '#492737', '#2d1a29'),
        '#271924',
        2.4,
      )
    }
    tf(0, dad ? 82 : 70)
    let h = open,
      k = round
    if (h < 0.105) {
      if (troubled > 0.5) line('M-22 6 Q-1 -4 22 4', ink, 9.5)
      else line('M-23 -1 Q0 23 23 -1', ink, 10)
    } else {
      let height = 8 + h * (dad ? 34 : 43),
        width = mix(33, 15, k) * (1 + 0.05 * h),
        bh = height * 0.6,
        top = -height * 0.42
      tf(0, 0, 0, width / 33, height / 48)
      const shape =
        'M-33 -12 C-30 ' +
        (-14 - 9 * k) +
        ' 30 ' +
        (-14 - 9 * k) +
        ' 33 -12 C36 4 24 30 0 30 C-24 30 -36 4 -33 -12Z'
      let p = path(shape, vert(-18, 31, '#251729', '#491b32'), ink, 4)
      c.clip(p)
      oval(1, 28, 23, 13, '#ff6570')
      oval(-7, 22, 8, 2.4, '#ff9e84')
      if ((!speak || dad) && k < 0.34) box(-28, -23, 56, 16, 7, '#fff9e3')
      end()
    }
    end()
  }
  function head(dad, x, y, s, angle, gx, gy, bl, gig, shock, trouble, speak, h, k, sweat = 0) {
    tf(x, y, angle, s, s)
    let turn = gx * 23
    if (!dad) {
      path(
        'M-118 88 C-168 130 -192 218 -121 236 Q-24 260 15 234 Q128 260 169 206 Q179 144 118 91Z',
        lin(-93, 107, 74, 254, '#f7423a', '#c52839', '#971f37'),
        ink,
        3,
      )
      path('M-140 162 Q-56 231 135 188 Q61 253 -86 215Z', '#94183163')
      oval(
        0,
        -1,
        224,
        219,
        rad(-95, -160, 420, '#ff6851', [0.4, '#fb383a'], [0.74, '#d72738'], '#9e1e35'),
        ink,
        3.5,
      )
      path('M-177 -117 Q-123 -205 -20 -201 Q-120 -189 -177 -117', '#ff988255')
      oval(turn * 0.82, 24, 200, 185, vert(-167, 181, '#ff7541', '#ff5228', '#d92831'), '#dc3d33', 2)
      oval(
        turn,
        45,
        185,
        160,
        rad(-48, -44, 278, '#fffff4', [0.5, '#fff9e6'], [0.79, '#f2e6d1'], '#cbbcae'),
        '#ae493d',
        2.3,
      )
      tf(turn * 1.5, 47 + gy * 13)
      face(false, gx, gy, bl, gig, shock, trouble, speak, h, k)
      end()
      gold(24 + gx * 9, 232, 19)
      flower(151 + turn * 0.54, -114, 1.15, 0.18, 0)
      gold(150 + turn * 0.54, -114, 11)
      tear(-154, 45 + 12 * sweat, sweat)
    } else {
      for (let dir of [-1, 1])
        oval(201 * dir, 24, 28, 34, rad(201 * dir, 7, 46, '#fff8d6', '#f0b27c'), '#683137', 2.5)
      oval(
        0,
        6,
        209,
        195,
        rad(-71, -110, 360, '#fffef1', '#fff8e6', [0.77, '#f3e7d4'], '#ccbbab'),
        ink,
        3.3,
      )
      path('M-179 -89Q9 -53 180 -89L172 -142L-180 -142Z', '#5132432b')
      tf(turn * 1.28, 23 + gy * 12)
      face(true, gx, gy, bl, gig, shock, trouble, speak, h, k)
      end()
      tf(0, -109 + 3 * sin(t * 5), -0.025)
      path(
        'M-196 -5L-186 -106Q-185 -127 -151 -132Q0 -153 152 -131Q187 -126 188 -105L196 -5Q196 19 172 24Q0 37 -172 24Q-196 19 -196 -5Z',
        lin(-186, -95, 185, 38, '#36283e', '#241e32', '#1b1527'),
        ink,
        4,
      )
      path('M-188 -15 Q0 2 189 -15L192 2Q192 20 168 21Q-6 32 -172 21Q-190 19 -190 0Z', '#120e2166')
      line('M-163 -112Q-103 -125 -56 -122', '#fff7ef15', 10)
      gold(-81 + turn, -32, 14.5)
      end()
      tear(148, 36, sweat)
    }
    end()
  }
  // Kebun
  const X = 500,
    plantX = 78,
    blockX = X - 68
  function ground() {
    seed = 828
    box(-910, 796, 2550, 242, 0, '#7b4530', '#492c32', 4)
    box(-910, 800, 2550, 42, 0, vert(800, 842, '#ffba63', '#bd5b34'), '#653034', 3)
    box(-910, 824, 2550, 159, 0, vert(824, 958, '#572d29', '#885139', '#6c362c'))
    for (let i = 0; i < 680; i++) {
      let x = rand() * 2090 - 790,
        y = rand() * 117 + 824,
        r = 3 + rand() * 10
      oval(
        x,
        y,
        r,
        r * 0.55,
        ['#78412f', '#9c5d3a', '#b8764a', '#57302b', '#4b2925', '#643324'][floor(rand() * 6)],
        null,
        0,
        0.4 - rand(),
      )
    }
    for (let j = 0; j < 4; j++) {
      let y = 978 + j * 123
      box(-900, y, 2500, 123, 0, vert(y, y + 123, '#e28c4b', '#cf7340', '#b95a32'), '#7d382a', 4)
      box(-900, y + 4, 2500, 4, 0, '#ffbf6595')
      for (let i = 0; i < 23; i++) {
        tf(rand() * 2200 - 820, y + 24 + rand() * 74, 0, rand() + 0.35, rand() + 0.2)
        path('M-73 -1 Q-10 -8 91 1 Q2 0 -73 3', ['#74332636', '#ffb87f51'][i % 2])
        end()
      }
      for (let i = -2; i <= 3; i++) {
        let x = i * 491 + 248
        line('M' + x + ' ' + y + 'v123', '#8f4029', 5)
        line('M' + (x + 4) + ' ' + y + 'v123', '#ffb966', 2)
        for (let q of [-26, 26]) {
          dot(x + q, y + 47, 9, '#fcaa69')
          dot(x + q, y + 44, 9, vert(y + 38, y + 51, '#793b32', '#a65430'))
        }
      }
    }
    box(
      -880,
      928,
      2390,
      55,
      4,
      vert(928, 983, '#ffdc8e', [0.25, '#ffac54'], [0.31, '#ec8c41'], [0.9, '#d16730'], '#a54929'),
      '#662f26',
      4,
    )
    box(-880, 942, 2390, 5, 0, '#ffe4a6')
    for (let i = -1; i <= 2; i++) {
      let x = i * 500 - 253
      box(
        x - 17,
        951,
        34,
        526,
        5,
        lin(x - 17, 0, x + 17, 0, '#184654', '#498581', '#23616b'),
        '#322033',
        3,
      )
      for (let y of [969, 1121, 1275])
        dot(x, y, 7, rad(x - 2, y - 3, 10, '#f9dc88', '#be6633'), ink, 1.8)
    }
  }
  const bed = layer(ground, -780, 770, 2060, 660, 1.33)
  function dirt(x, y, amt = 1, w = 1) {
    tf(x, y, 0, w, amt)
    seed = 41
    path(
      'M-88 1 Q-69 -18 -46 -15Q-30 -29 -9 -21Q4 -33 21 -21Q48 -24 62 -12Q78 -13 90 3Q35 14 -88 1',
      '#77402d',
    )
    for (let i = 0; i < 28; i++) {
      let x = rand() * 158 - 79,
        y = rand() * 19 - 23 + abs(x) * 0.18
      oval(x, y, 3 + rand() * 10, 3 + rand() * 5, ['#492425', '#673627', '#a05531', '#b47749'][i % 4])
    }
    end()
  }
  function soilFX(x, y, when) {
    let k = t - when
    if (k <= 0 || k > 0.6) return
    seed = 66
    for (let i = 0; i < 21; i++) {
      let s = i % 2 == 0 ? -1 : 1,
        f = k / (0.245 + 0.285 * rand()),
        xx = x + s * ((when === 5.817 ? 79 : 33) + f * (47 + 85 * rand())),
        yy = y - (40 + 80 * rand()) * (4 * f * (1 - f))
      if (f < 1)
        oval(
          xx,
          yy,
          5 + 5 * rand(),
          4 + 3 * rand(),
          ['#954f32', '#cf7948', '#633224'][i % 3],
          root,
          1.5,
          s * f * 6,
        )
    }
  }
  function chili(x, y, r, s) {
    tf(x, y, r, s)
    path('M-6 -18 Q-2 -39 15 -41', null, '#286631', 10)
    line('M-6 -18 Q-2 -39 15 -41', '#72b036', 5)
    path(
      'M-14 -11 C-34 20 -4 69 35 81 Q49 86 36 68 C5 26 30 8 15 -11 Q5 -23 -14 -11Z',
      lin(-14, 4, 27, 0, '#ff7a28', '#ff3022', '#c81f28'),
      '#88212b',
      2.8,
    )
    path('M-20 -7 Q-11 -35 15 -18 L22 -7 Q13 -13 5 0 L-5 -9 L-13 -2Z', '#7bbf30', '#2c6625', 2.4)
    line('M-8 6 Q-10 19 -4 29', '#ffc288', 5)
    dot(0, 37, 2.6, '#ffb78c')
    end()
  }
  function marker(x, y) {
    tf(x, y, -0.14, 0.92)
    box(-10, -120, 20, 120, 4, '#edab57', '#73372a', 3)
    box(-62, -171, 124, 106, 14, vert(-171, -66, '#fffce0', '#fce591'), '#73382a', 3.3)
    box(-55, -164, 110, 92, 11, null, '#eba64d', 3)
    chili(-4, -142, -0.58, 0.86)
    chili(-27, -126, -0.22, 0.68)
    end()
  }
  function plant(x, y, s, landed) {
    tf(x, y, 0.025 * sin(4 * t) + 0.11 * sin(15 * (t - 1.4)) * exp(-max(0, t - 1.4) * 6) * landed, s)
    let stem = 'M0 0 Q11 -46 -5 -77 Q-19 -115 -5 -151'
    line(stem, '#276330', 14)
    line(stem, '#9ac339', 8)
    leaf(-5, -138, -0.6 + sin(t * 3) * 0.055, 0.78, 3)
    leaf(-4, -133, 0.65 + sin(4 * t) * 0.055, 0.85, 1)
    leaf(-4, -94, -1.37 + sin(t * 3.1) * 0.05, 0.94, 0)
    leaf(-2, -85, 1.36 + sin(t * 4.1) * 0.06, 0.87, 1)
    leaf(3, -41, -0.87 + sin(t * 3.7) * 0.045, 0.7, 2)
    leaf(3, -56, 0.83 + sin(t * 3.6) * 0.036, 0.61, 0)
    flower(-23, -129, 0.47, t * 0.2)
    end()
  }
  function can(x, y, r, scale = 1) {
    tf(x, y, r, scale)
    const metal = lin(-60, -45, 43, 68, '#fff168', '#ffc01c', '#ee7019'),
      edge = '#974127'
    const hook = 'M-50 -42 C-142 -55 -121 66 -45 50'
    line(hook, edge, 25)
    line(hook, '#ffb522', 19)
    path('M36 -11L132 -59 L143 -42 L43 43Z', vert(-55, 39, '#ffe64d', '#ffbb10', '#e77322'), edge, 3)
    tf(136, -51, -0.53)
    box(-7, -28, 22, 56, 8, vert(-30, 30, '#ffef64', '#ff9e05'), edge, 3)
    box(10, -30, 10, 60, 4, '#096d78', ink, 2)
    end()
    box(-66, -56, 128, 123, 21, metal, edge, 3.5)
    oval(-2, -54, 65, 14, '#ffd843', edge, 3)
    oval(-2, -54, 50, 9, '#9d501d')
    box(-68, 45, 132, 16, 6, '#ffb018', edge, 2)
    line('M-48 -27l0 37', '#ffec8c', 8)
    flower(7, -2, 0.93, -0.4)
    end()
  }
  function sprinkle(x, y, u, v) {
    for (let i = 0; i < 5; i++)
      for (let n = 0; n < 10; n++) {
        let f = (t - 2.14 - n * 0.078 - i * 0.019 - 0.014 * sin(i * 0.78 + n * 7)) / 0.335
        if (f >= 0 && f <= 1) {
          let dx = u - x + (i - 2) * 15 + sin(i + n) * 9,
            dy = v - y
          let xx = x + dx * f + sin(i * 7 + n * 3) * 5,
            yy = y + dy * (0.34 * f + 0.66 * f * f) + (i - 2) * 2
          oval(xx, yy, 4.85, 10.3, '#60dcff', '#277b9c', 1, -atan2(dx, dy * (0.18 + 1.64 * f)))
          dot(xx - 1, yy - 2, 2.1, '#ddffff')
        } else if (f > 1 && f < 1.41) {
          let q = (f - 1) / 0.41
          dot(u + (i - 2) * 16 + q * cos(n * 3) * 30, v - 28 * sin(q * PI), 4.8 * (1 - q), '#a0efff')
        }
      }
  }
  function shrimp(x, y, s) {
    tf(x, y, -0.12, s)
    path(
      'M-30 -7 Q-28 -35 5 -31C49 -25 42 24 6 26Q-9 25 -11 11 Q23 14 12 -4Q1 7 -30 -7Z',
      '#ff7142',
      '#8d2d23',
      3,
    )
    path('M-9 10Q-36 6 -25 22L-33 31Q-10 34 -9 10Z', '#ff7142', '#972f23', 3)
    dot(-14, -15, 3.8, ink)
    line('M14 -27L11 -12M31 -10L20 -6M29 12L21 7M7 20L7 14', '#ffdab2', 3.5)
    line('M-24 -16Q-39 -38 -49 -16', '#a42924', 2.5)
    end()
  }
  function terasi(x, y, rot, scale = 1) {
    tf(x, y, rot, scale)
    box(-94, -67, 188, 131, 12, lin(-91, -63, 22, 61, '#c96a45', '#904033', '#6a3029'), '#482226', 3.5)
    seed = 33
    for (let i = 0; i < 113; i++)
      dot(rand() * 174 - 86, rand() * 115 - 58, rand() * 3.5 + 0.8, i % 3 ? '#401a253a' : '#f7af7166')
    path('M-86 -31L-86 -57L79 -57L87 -47', '#ffb27756')
    box(-95, -42, 190, 83, 6, vert(-40, 42, '#ffbe28', '#ffea68', '#ffc223'), '#77312a', 2.6)
    box(-95, -38, 190, 67, 4, '#fff1b3', '#ffd146', 3)
    dot(0, -37, 25, '#fff3c1', '#a82b20', 3)
    shrimp(1, -35, 0.55)
    label('TERASI', 0, 7, 37, '#982c28', 'Pekat')
    end()
  }
  function bowl(x, y, s, r) {
    tf(x, y, r, s)
    seed = 19
    oval(0, 55, 95, 20, '#322a3b')
    path(
      'M-149 -1 Q-146 30 -93 59 Q4 86 93 59Q145 28 149 -1Z',
      lin(-130, 0, 130, 56, '#595161', '#342d40', '#261f32'),
      ink,
      4,
    )
    for (let i = 0; i < 110; i++) {
      let x = rand() * 213 - 105,
        y = rand() * 37 + 13
      dot(x, y, rand() * 3.8 + 0.5, i % 3 ? '#18122363' : '#b5a29835')
    }
    oval(0, -4, 150, 48, '#766678', ink, 4)
    oval(0, -5, 130, 35, '#3b2432')
    tf(49, -27, 0.342)
    box(
      -28,
      -141,
      57,
      162,
      27,
      lin(-26, 0, 28, 0, '#474055', '#7c7480', '#43394b', '#262032'),
      ink,
      3.7,
    )
    end()
    for (let i = 0; i < 60; i++) {
      let a = rand() * 6.28,
        r = sqrt(rand())
      oval(
        cos(a) * 104 * r,
        -11 + sin(a) * 21 * r - 33 * (1 - r),
        18,
        15,
        i % 3 ? '#bc2c20' : '#db3921',
      )
    }
    for (let i = 0; i < 95; i++) {
      let a = rand() * 6.28,
        r = sqrt(rand())
      oval(
        cos(a) * 110 * r,
        -11 + sin(a) * 25 * r - 32 * (1 - r),
        rand() * 6 + 2,
        rand() * 4 + 1,
        ['#f53f20', '#fc6134', '#ffb431', '#992021', '#f03a18'][i % 5],
        null,
        0,
        a,
      )
    }
    leaf(-29, -38, -1.04, 0.82, 0)
    leaf(-34, -38, -0.35, 0.62, 3)
    tf(52, -35, 0.33, 0.83)
    dot(0, 0, 37, '#98bd28', '#255c28', 3)
    dot(0, 0, 31, '#dcf24e', '#fffdc9', 3)
    for (let i = 0; i < 8; i++) {
      c.rotate(PI / 4)
      line('M0 0V-29', '#fff7bb', 3)
    }
    end()
    chili(-70, -66, -1.23, 1.04)
    end()
  }

  function lips() {
    let f = Math.round(t * 30),
      e = 0.27 * (envelope[f - 1] || 0) + 0.48 * (envelope[f] || 0) + 0.25 * (envelope[f + 1] || 0)
    return clamp((e - 0.012) * 6.3) ** 0.7 * (0.92 + 0.08 * sin(t * 42))
  }
  function ray(x, y, rot, len, w = 11) {
    tf(x, y, rot)
    box(-w / 2, -len, w, len, w * 0.49, '#fff588', ink, 2)
    end()
  }
  function rays(x, y, arm, s, dirs = 7, col = false) {
    if (s < 0.01) return
    tf(x, y, 0, s)
    for (let j = 0; j < dirs; j++) {
      let a = -1.38 + (j * 2.76) / (dirs - 1)
      ray(sin(a) * arm, -cos(a) * arm, a, j % 2 ? 40 : 56, 12)
    }
    end()
  }
  function mother() {
    let bend = win(0.77, 1.45, 1.64, 2.02),
      pour = win(1.77, 2.21, 2.95, 3.53),
      look = win(3.42, 3.77, 4.28, 4.92) + win(6, 6.32, 12.22, 12.55)
    let react = pulse(6.16, 0.47),
      tilt = win(6.87, 7.58, 9.5, 10.1),
      big = win(5.74, 6.15, 6.72, 7.4) + win(12.21, 12.57, 13.43, 14.02)
    let happy = win(13.79, 14.06, 14.57, 14.85),
      surprise = pulse(12.19, 0.55),
      gig = happy + win(1.4, 1.57, 1.78, 1.89)
    let jump = 47 * react + 37 * surprise + 14 * pulse(14.05, 0.3) + 15 * pulse(14.35, 0.32)
    let silly = win(6, 6.4, 12.17, 12.52),
      talk = t > 6.25 && t < 10.12,
      open = talk ? lips() : max(0.64 * big, 0.45 * gig, 0.2 * silly)
    let nod =
      7 * sin(3.7 * t) + 27 * bend - 11 * pour - jump + (talk ? 4 * sin(11 * t) : 0) + 4 * sin(1.8 * t)
    let x = 9 + 17 * bend + 15 * pour - 19 * look + 10 * tilt - 29 * big - 19 * happy
    let y = 471 + nod
    let tiltH =
      -0.047 +
      0.058 * sin(t * 2.75) +
      0.096 * bend +
      0.12 * look -
      0.24 * tilt -
      0.15 * big -
      0.1 * happy
    let gaze = clamp(0.45 + 0.31 * look + 0.32 * smooth(3.35, 3.8) - 0.4 * happy, 0, 0.95),
      gy = 0.84 - 0.93 * look + 0.07 * sin(4 * t)
    let rise = win(1.56, 2.13, 2.96, 3.63),
      r = -0.06 + 0.83 * pour,
      wx = -176 - 14 * rise,
      wy = 825 - 214 * rise
    let ax = 2 + 9 * bend,
      ay = 603 + 0.59 * nod
    let aHand = win(6.14, 6.56, 9.43, 10.02),
      qHand = win(7.07, 7.73, 9.15, 9.91)
    let lx = wx - 84 * cos(r) + 14 * sin(r),
      ly = wy - 84 * sin(r) - 14 * cos(r)
    let leave = smooth(3.38, 3.92)
    lx = mix(lx, -132 + 56 * aHand, leave)
    ly = mix(ly, 847 - 177 * aHand + 12 * sin(t * 8), leave)
    let set = smooth(0.72, 1.42),
      release = smooth(1.45, 1.83)
    let xx = plantX + 22 * (1 - set) + 8 * sin(4 * t) * (1 - set),
      yy = 744 + 130 * set + 7 * sin(3 * t) * (1 - set)
    let rx = mix(xx + 51, 127 + 9 * sin(4 * t), release) + aHand * 89 + 21 * qHand
    let ry =
      mix(yy + 11, 809 + 6 * sin(5 * t), release) -
      153 * aHand +
      34 * qHand -
      8 * tilt -
      12 * sin(11 * t) * aHand
    let eh = win(12.28, 12.72, 14.56, 15.6)
    rx += eh * 2
    ry -= eh * 147
    coat(false, ax, ay)
    arm(false, -1, ax, ay, lx, ly, -8)
    arm(false, 1, ax, ay, rx, ry, 0)
    head(
      false,
      x,
      y,
      1 - 0.025 * react,
      tiltH,
      gaze,
      gy,
      blink([0.4, 2.27, 3.35, 5.32, 6.87, 8.42, 9.85, 11.52, 13.5]),
      gig,
      big,
      silly,
      talk,
      open,
      talk ? clamp(0.51 + 0.48 * sin(19 * t)) : big,
      win(6.46, 6.8, 9.61, 9.87) * 0.93 + win(13.66, 13.93, 14.91, 15.06),
    )
    return () => {
      tf()
      c.beginPath()
      c.rect(-450, 797, 860, 180)
      c.clip()
      if (ly > 780) arm(false, -1, ax, ay, lx, ly, -8)
      if (ry > 780) arm(false, 1, ax, ay, rx, ry, 0)
      end()
      oval(-173, 889, 101, 18, '#31192178')
      oval(plantX, 874, 82, 17, '#3d1e22ac')
      marker(221, 864)
      can(wx, wy, r, 0.91)

      mitten(lx, ly, 0.55 * aHand, 0, -1)
      if (set < 1) {
        tf(xx, yy, 0, 1, 1 - 0.73 * set)
        path('M-43 -6 L42 -6 L34 53 Q0 73 -34 53Z', vert(-5, 60, '#9b6544', '#562f2a'), '#432029', 3)
        oval(0, -6, 44, 13, '#70402d', root)
        seed = 10
        for (let j = 0; j < 15; j++) dot(rand() * 61 - 32, rand() * 44, 2 + rand() * 3, '#d78a4f79')
        end()
      }
      plant(xx, yy - 4, 0.74 + 0.21 * smooth(1.44, 1.83) + 0.07 * smooth(2.57, 3.16), set)
      if (t > 2 && t < 3.6)
        sprinkle(
          wx + 0.91 * (157 * cos(r) + 51 * sin(r)),
          wy + 0.91 * (157 * sin(r) - 51 * cos(r)),
          plantX - 15,
          865,
        )
      dirt(plantX, 886, 0.15 + 0.85 * set, 0.94)
      soilFX(xx, 862, 1.405)
      mitten(rx, ry, qHand * 2.03 - 0.4 * aHand + 0.2, qHand, 1)
      if (t > 2.6 && t < 3.8) {
        for (let j = 0; j < 4; j++)
          sparkle(
            xx - 127 + j * 71,
            yy - 109 - 90 * sin(j * 1.04),
            19 * pulse(2.74 + j * 0.13, 0.46),
            t * 0.8,
          )
      }
      if (t > 6.05 && t < 7.65) {
        let scale = back(6.08, 6.34) - smooth(7.14, 7.44)
        if (scale > 0.01) {
          tf(x + 202, y - 213, 0.17 + 0.055 * sin(12 * t), scale)
          label('?!', 0, 0, 83, '#ffdd32', 'Pekat', ink, 15)
          end()
        }
      }
    }
  }
  function father() {
    let enter = 1 - smooth(3.38, 4.11),
      x = X + 168 * enter,
      steps = abs(sin(t * 13)) * 24 * enter
    let show = win(4.1, 4.66, 5.22, 5.86),
      drop = smooth(5.28, 5.84),
      release = smooth(5.96, 6.29)
    let nod = 6 * sin(3.8 * t + 0.8) - 5 + 32 * pulse(5.36, 0.87) - 13 * pulse(4.36, 0.58) + steps
    let talk = t > 10.12 && t < 14.67,
      proud = win(10.35, 10.81, 11.93, 12.35),
      turn = win(6.12, 6.52, 11.48, 12.1) + win(13.73, 14.15, 14.48, 15.2)
    let gig =
      win(4.46, 4.64, 4.99, 5.12) + win(10.2, 10.41, 10.71, 10.92) + win(13.85, 14.08, 14.51, 14.72)
    let surprise = pulse(12.22, 0.48),
      bounce = 19 * pulse(14.06, 0.35) + 18 * pulse(14.45, 0.34)
    nod += talk ? 7 * sin(8.5 * t) - 11 * proud : 0
    nod -= 43 * surprise + bounce
    let gx = -0.55 - 0.33 * turn + 0.22 * proud,
      gy = 0.9 - 1.03 * turn - 0.76 * proud - 0.49 * smooth(12.2, 12.58)
    let a = 0.027 * sin(t * 4) - 0.071 * show + 0.11 * proud + 0.13 * surprise + 0.085 * turn
    let hx = x - 7 - 19 * show + 18 * proud + 22 * surprise + 20 * smooth(12.2, 12.74)
    let hy = 476 + nod,
      ax = x + 5,
      ay = 605 + 0.64 * nod
    let tx = x - 23 - 45 * drop + 9 * show * sin(t * 5),
      ty = 773 + 96 * drop - 51 * show + 91 * (1 - smooth(4.16, 4.61)) + 7 * (1 - drop) * sin(t * 6)
    let rot = 0.12 * show * sin(t * 7) - 0.04 * (1 - drop)
    let lx = mix(tx - 115, ax - 157 + 20 * sin(t * 4), release),
      ly = mix(ty - 9 - 95 * rot, 840 - 137 * turn + 7 * sin(4 * t), release)
    let rx = mix(tx + 115, ax + 156 + 23 * proud, release),
      ry = mix(ty - 9 + 95 * rot, 845 - 266 * proud + 5 * sin(t * 7), release)
    let ta = win(12.3, 12.83, 14.65, 15.2)
    ly = mix(ly, 710, ta)
    lx = mix(lx, ax - 174, ta)
    ry -= 90 * ta
    coat(true, ax, ay)
    arm(true, -1, ax, ay, lx, ly)
    arm(true, 1, ax, ay, rx, ry)
    head(
      true,
      hx,
      hy,
      1,
      a,
      gx,
      gy,
      blink([3.85, 5.7, 6.53, 7.62, 9.03, 11.29, 12.61]),
      gig,
      surprise,
      0,
      talk,
      talk ? lips() : 0.33 * gig,
      talk ? clamp(0.51 + 0.48 * sin(18 * t)) : 0,
    )
    return () => {
      tf()
      c.beginPath()
      c.rect(200, 797, 780, 165)
      c.clip()
      if (ly > 780) arm(true, -1, ax, ay, lx, ly)
      if (ry > 780) arm(true, 1, ax, ay, rx, ry)
      end()
      oval(blockX, 884, 131, 20, '#32182983')
      tf()
      c.beginPath()
      c.rect(-400, -200, 1800, 1105)
      c.clip()
      tf(tx, ty, rot)
      terasi(0, 0, 0, 1.035)
      end()
      end()
      dirt(blockX, 914, 0.28 + 0.75 * drop, 1.42)
      if (t > 5.8) soilFX(blockX, 886, 5.817)
      mitten(lx, ly, -0.32, -0, -1)
      mitten(rx, ry, 0.25 + 0.09 * proud, proud, 1)
      if (t >= 4.4 && t < 5.3) rays(tx, ty, 116, win(4.39, 4.62, 4.95, 5.22), 6)
      if (t > 10.44 && t < 11.61)
        for (let j = 0; j < 3; j++)
          sparkle(
            rx + 64 * sin(2.1 * j),
            ry - 61 - 60 * cos(2.1 * j),
            21 * pulse(10.55 + j * 0.15, 0.5),
            t * 0.8,
          )
    }
  }
  function magic() {
    let tm = t - 12.235
    if (tm < 0) return
    const f = back(12.25, 13.22, t, 1.12)
    let x = 250 + sin(t * 5) * 8,
      y = 892 - 225 * f + 6 * cos(t * 6)
    let k = back(12.88, 13.43, t, 1.72)
    tf(x, y)
    dot(0, 0, 333, rad(0, 0, 333, '#fff390da', '#ffd96376', '#ffd96300'))
    if (k > 0) {
      tf(0, 0, tm * 0.39, k)
      for (let i = 0; i < 16; i++) {
        c.rotate(TAU / 16)
        path('M0 0L-24 -311L24 -311Z', vert(-311, -25, '#fff99000', '#fff9a760'))
      }
      end()
    }
    end()
    let stem = 'M255 895 Q227 ' + mix(890, y, 0.52) + ' ' + x + ' ' + (y + 42 * f)
    line(stem, '#225938', 27)
    line(stem, '#83be2f', 20)
    line(stem, '#bbdc47', 6)
    for (let d of [-1, 1]) {
      if (f > 0.04) {
        leaf(249, 892 - 102 * f, d * (1.15 + 0.12 * sin(t * 6)), 1.16 * f, d > 0 ? 3 : 0)
        leaf(253, 898 - 81 * f, d * 1.72, 0.87 * f, 1)
      }
      if (f > 0.025) leaf(x, y + 64 * f, d * (1.09 + 0.07 * sin(t * 7)), f * 1.37, 1)
    }
    dirt(255, 904, 0.95, 1.01)
    soilFX(250, 878, 12.33)
    if (k > 0.002) {
      bowl(x, y, k * 1.01, 0.07 * cos(t * 5))
      seed = 778
      for (let j = 0; j < 17; j++) {
        let a = j * 2.4,
          r = 175 + 72 * rand(),
          h = 0.5 + 0.5 * sin(11 * tm + 17 * rand())
        sparkle(
          x + cos(a) * r,
          y + sin(a) * r * 0.82,
          k * (8 + 15 * h),
          t * 0.75,
          j % 2 ? '#fffbd2' : '#ffdf37',
        )
      }
      if (t >= 12.98 && t < 13.8) {
        let p = back(12.98, 13.21) - smooth(13.5, 13.78)
        if (p > 0.02) {
          tf(x - 63, y - 167, -0.19, p)
          label('POP!', 0, 0, 48, '#ffeb4c', 'Laju', ink, 9)
          end()
        }
      }
      rays(x, y, 202, win(13.09, 13.28, 13.42, 13.73) * 0.98, 5)
    }
  }
  function headline() {
    let out = smooth(1.68, 1.95)
    if (out >= 1) return
    let s = (1 - out) * (0.91 + 0.09 * back(0, 0.28))
    tf(360, 134 - 35 * out, -0.075 - 0.025 * sin(t * 3.5), s)
    for (let [str, y, sz, col] of [
      [episode.title[0], -34, 62, '#fffdf4'],
      [episode.title[1], 42, 58, '#ffdf2b'],
    ]) {
      tf(0, y, 0, 1, 1.11)
      label(str, 5, 10, sz, '#773329', 'Laju', '#75262d99', 24)
      label(str, 2, 4, sz, ink, 'Laju', '#190e20', 21)
      label(str, 0, -2, sz, col, 'Laju', ink, 13)
      end()
    }
    end()
  }
  const subs = episode.subtitles
  function subtitle() {
    for (let [a, b, what] of subs)
      if (t >= a && t < b) {
        let s = 1 - 0.065 * (1 - back(a, a + 0.115)),
          size = what.length < 13 ? 50 : 44
        tf(360, 1000 + 94 * win(3.43, 3.47, 4.14, 4.37) + 5 * (1 - s), 0, s)
        let parts = what.split('*')
        c.font = size + 'px Pekat'
        let dims = parts.map((s) => c.measureText(s).width),
          wid = dims.reduce((a, b) => a + b, 0)
        for (let step = 0; step <= 2; step++) {
          let x = -wid * 0.5
          for (let i = 0; i < parts.length; i++) {
            label(
              parts[i],
              x + dims[i] / 2 + (step ? 0 : 3),
              step ? 0 : 6,
              size,
              i % 2 ? yellow : '#fffefb',
              'Pekat',
              step === 0 ? '#28142696' : step === 1 ? '#1b1020' : null,
              step ? 10 : 12,
            )
            x += dims[i]
          }
        }
        end()
      }
  }
  function camera() {
    let q = sin(t * 2),
      shake = (a, d, v) => v * sin(59 * (t - a)) * pulse(a, d)
    if (t < 2.045) return [9 + 8 * q, 612 + 10 * t, 1.028 + 0.045 * t]
    if (t < 3.46) return [-43 + 20 * (t - 2), 689 + 7 * q, 1.29 + 0.105 * (t - 2.045)]
    if (t < 5.23) {
      let r = smooth(4.07, 4.58)
      return [
        mix(499 + 139 * (1 - smooth(3.38, 4.11)), 451, r),
        mix(408, 562, r),
        mix(1.636 - 0.1 * (t - 3.46), 1.11 + 0.066 * (t - 4.58), r),
      ]
    }
    if (t < 6.18)
      return [
        432,
        759 + 24 * smooth(5.3, 5.97) + shake(5.81, 0.25, 9),
        1.73 + 0.19 * smooth(5.21, 5.89),
      ]
    if (t < 7.56)
      return [-11 + 8 * q, 523 + 8 * q + shake(6.18, 0.33, 8), 1.254 + 0.092 * smooth(6.08, 7.21)]
    if (t < 10.075) return [115 + 11 * q, 557 - 15 * (t - 7.55), 0.986 + 0.063 * (t - 7.55)]
    if (t < 12.23) return [502 + q * 7, 529 - 14 * (t - 10.075), 1.105 + 0.072 * (t - 10.075)]
    if (t < 13.71)
      return [
        252 + q * 6,
        807 - 151 * smooth(12.27, 13.09) + shake(13.01, 0.34, 9),
        1.62 + 0.13 * smooth(12.23, 12.84) - 0.23 * smooth(13.08, 13.48),
      ]
    return [248 + 4 * q, 607 + 3 * q, 0.766 + 0.021 * (t - 13.45)]
  }
  function foreground() {
    for (let dir of [-1, 1]) {
      for (let i = 0; i < 4; i++) {
        let x = dir < 0 ? 14 + 39 * i : 714 - 36 * i,
          y = 1365 - i * 3
        leaf(x, y, dir * (-0.05 + 0.47 * i) + 0.067 * sin(4 * t + i), 3.3 - 0.53 * i, [4, 1, 0, 2][i])
      }
      flower(dir < 0 ? 86 : 633, 1258, 1.42, 0.3 * sin(t * 2), dir < 0 ? 1 : 0)
      flower(dir < 0 ? 38 : 690, 1217, 0.95, 0.5 + sin(t * 2) * 0.2, 2)
    }
  }
  function frame(f) {
    t = f / 30
    ctx.resetTransform()
    style()
    tf(360, 640)
    let [cx, cy, z] = camera()
    c.scale(z, z)
    c.translate(-cx, -cy)
    tf(cx * 0.16, cy * 0.05 - 36)
    sky()
    end()
    let mum = mother(),
      pop = father()
    bed()
    mum()
    pop()
    magic()
    end()
    foreground()
    headline()
    subtitle()
  }

  return { canvas, draw: frame }
}
