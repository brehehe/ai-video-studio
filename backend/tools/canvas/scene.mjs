// Mesin gambar yang sama untuk pratinjau React dan ekspor Node.
// Parameter target hanya dibutuhkan bila sudah ada sebuah canvas di halaman.
export function createAnimation({ createCanvas, Path2D, plan, lines, bounds, art, target }) {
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
    let base = costume || (isDad ? ['#0caf97', '#027e72', '#154951'] : ['#ff6647', '#e33436', '#9e2236'])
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
        ... (costume || (dad ? ['#13a58d', '#058475', '#075b60'] : ['#ff6046', '#dd3736', '#ab2739'])),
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
        elder?vert(36,65,'#fff','#a0a1b3'):vert(36, 65, '#492737', '#2d1a29'),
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
      if(elder){
        for(const side of [-1,1])dot(73*side,4,52,'#adc9ed22',ink,7)
        line('M-21 0Q0 -16 21 0',ink,7)
      }
      end()
      gold(24 + gx * 9, 232, 19)
      if(elder)path('M-173 -91 Q-10 -246 167 -87 Q-74 -155 -173 -32Z','#f3efe2',ink,3)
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
      if(elder){
        path('M-198 12Q-245 -139 -104 -171Q-59 -229 16 -196Q98 -219 153 -152Q239 -118 199 21L158 -64Q48 -110 -54 -86L-151 -73Z',vert(-185,2,'#fff','#c6cadd','#81829a'),ink,4)
        for(const d of [-1,1]){
          line('M'+(d*134)+' 64l'+(d*21)+' 6','#af8274',3)
          line('M'+(d*129)+' 75l'+(d*19)+' 8','#af8274',3)
        }
        path('M-86 144Q-17 177 84 140Q57 215 2 220Q-61 209 -86 144',vert(145,218,'#fff','#b6b2c6'),ink,3)
        end()
        return
      }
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

  // The shot clock is absolute so a resumed chunk produces the same poses.
  let costume, elder
  const shirts = {raka:['#5bddff','#2c8ee6','#423690'],sari:['#ffadec','#ee5297','#992f75'],
    murid_1:['#f9fdff','#b1ddff','#5070b4'],murid_2:['#ffc1a8','#ff876c','#b74655'],
    dika:['#ffda41','#ff852b','#bc442b'],ketua:['#e2cf96','#b97636','#82443d'],
    bu_warung:['#fad275','#d55b56','#823b57'],bu_guru:['#a9adff','#6258bd','#383479'],
    bang_udin:['#bbe373','#72bd57','#2c6346']}
  function child(id,x,y,s,r,args) {
    tf(x,y,r,s)
    const girl = ['sari','murid_2','bu_guru','bu_warung'].includes(id)
    const hair = vert(-190,-45,id==='dika'?'#824733':'#5e3840','#301e2e')
    for (let side of [-1,1]) {
      if(girl) dot(side*144,-67,73,hair,ink,4)
      dot(side*170,32,29,'#ffd49d',ink,4)
    }
    oval(0,0,177,164,rad(-44,-58,224,'#fffee7','#ffe3b7','#ed966d'),ink,4)
    path('M-169 39 Q-207 -50 -153 -130 L-182 -136 Q-120 -199 -38 -176 Q-19 -212 26 -226 L14 -184 Q201 -173 171 24 Q140 -13 124 -86 Q64 -62 0 -77 L36 -106 Q-45 -63 -124 -84 Q-128 -15 -169 39',hair,ink,4)
    line('M-125 -121 Q-82 -157 -31 -150 M41 -148 Q85 -143 103 -122','#ffffff2d',12)
    if(girl) flower(130,-117,1.4,.23,2)
    face(false,...args)
    end()
  }
  function performer(id,index,x,scale,shot,u,f,hand) {
    const dad = ['ayah','ketua','bang_udin','kakek'].includes(id), side=index===0?1:-1
    const linesHere = lines.filter(l=>l.shot===shot.id && l.speaker===id)
    const value = n=>max(0,...linesHere.map(l=>l.envelope[n]||0))
    const lip = clamp(3*(.24*value(f-1)+.52*value(f)+.24*value(f+1)))**.75
    const active = id===(shot.focus||shot.speech[0]?.speaker)
    const actions = shot.actions.filter(a=>a.who===id && a.start_ms<=u*shot.ms && a.end_ms>=u*shot.ms)
    const doing = v=>actions.some(a=>a.verb===v)
    const last = shot===plan.shots.at(-1)
    const cue=shot.cue, emotion=shot.speech[0]?.emotion
    const acting=shot.beat && shot.speech[0]?.speaker===id
    const startled=acting && emotion==='terkejut'
    const shock = (startled || doing('kaget') || ['toss','packet','bloom','ant','sambal','open'].includes(cue))?pulse(cue==='open'?.32:.06,.51,u):0
    const laugh = (doing('tertawa') || last && !active) ? smooth(.33,.66,u) : 0
    const doubt = (active && /\?/.test(shot.speech[0]?.words)||cue==='trail')?pulse(.05,.87,u):0
    const nod=doing('mengangguk')?pulse(.21,.47,u):0
    const bob=sin(3.2*t+index)*3+lip*6+nod*11-17*shock+7*laugh*sin(t*18)
    const wave=doing('lambai')||acting && ['look','wait','trail'].includes(cue)
    const blinkNow = max(0,1-abs(((t+.73*index)%2.73)-1.39)*10)
    const r = .04*sin(t*3+index)+side*(.04+.13*doubt-.13*shock)+(doing('menggeleng')?.13*sin(t*15):0)
    const args = [side*(.45+.35*sin(t*2)), .25+.46*cos(t*1.5),blinkNow,laugh,shock,doubt,active,max(lip,.65*shock),.4+.34*sin(20*t)]
    elder=id==='kakek'||id==='nenek'
    costume=elder?(dad?['#69bef0','#365fa2','#262d60']:['#d4a9f7','#7555b9','#4a3386']):shirts[id]
    tf(x,805,0,scale)
    const inner = hand ? [(hand[0]-x)/scale,(hand[1]-805)/scale] : [side*(119+18*sin(6*t)),-69-93*pulse(0,1,u)*(active?1:.25)]
    const emphasis=acting?pulse(.14,.49,u):0
    const outer=[-side*(128+13*emphasis+12*shock), -34-10*nod-78*shock-(wave?101:31)*emphasis]
    if(!hand && shot.beat){
      inner[0]=side*(123+26*emphasis)
      inner[1]=-51-47*emphasis-86*shock-32*doubt
      if(id==='raka'&&['pour','fry','toss'].includes(cue)){
        inner[0]=-34-24*shock
        inner[1]=-118-29*emphasis-38*shock
        outer[1]=-72-96*shock
      }
      if(cue==='grin'&&id==='raka') {inner[0]=34;inner[1]=-57+7*sin(8*t)}
    }
    coat(dad,0,-235+bob*.32)
    arm(dad,side,0,-235,...inner)
    arm(dad,-side,0,-235,...outer)
    if (dad || id==='ibu' || id==='nenek') head(dad,0,-366+bob,1+.05*shock,r,...args,shot.beat?0:doubt)
    else child(id,0,-313+bob,1.06+.07*shock,r,args)
    end()
    return () => {
      tf(x,805,0,scale)
      mitten(...outer,-side*.14,wave?.9:0,-side)
      if(hand?.[2]==='point'){
        tf(...inner,-.16)
        path('M-23 -17 Q-17 -35 1 -26 L52 -26 Q72 -24 65 -9 Q63 -4 51 -4 H27 Q36 4 26 11 Q31 20 15 27 Q-13 37 -29 12Z',cream(0,0,52),ink,3)
        line('M27 -4H10M26 11H12','#c69167',2.5)
        end()
      } else mitten(...inner,side*.2,hand?0:.45,side)
      end()
    }
  }
  function backdrop(shot) {
    sky()
    if (shot.set==='kelas'||shot.set==='dapur') {
      box(-1700,-900,4200,2100,0,vert(0,800,'#fff4bc','#ffcb7c'))
      if(shot.set==='kelas') {
        box(-215,136,1150,539,21,'#ad562f',ink,5)
        box(-190,162,1100,485,12,vert(160,660,'#207164','#0a444c'),'#fff3cb',7)
        label('A  B  C     •     1 + 2 = 3',356,297,56,'#efffcb')
        box(325,627,65,13,4,white)
      } else {
        for(let j=-4;j<6;j++) {
          for(let k=0;k<6;k++) box(j*174,292+k*110,171,107,8,'#8bdfd8','#e3ffeb',3)
          box(181*j,-130,180,411,8,vert(20,290,'#ffe099','#d37035'),root,4)
          box(181*j+18,-100,144,329,14,'#ffd47f','#c36c36',6)
          gold(j*181+90,254,11)
        }
        box(199,297,322,315,12,'#a8edff',root,10)
        cloud(341,403,.53)
        line('M360 299V607M204 465H516','#fff8d6',14)
        box(178,598,362,23,8,'#f4a252',root,4)
      }
    } else if (shot.set==='lapangan') {
      box(-1500,606,3900,900,0,vert(606,1100,'#b0e64d','#48aa59'))
      box(72,387,575,311,0,null,white,16)
      for(let i=0;i<15;i++)line('M'+(80+i*40)+' 390v303','#fff9',3)
    } else if (shot.set==='gang') {
      path('M218 567H473L1422 1510H-740Z','#e5b58a')
      box(77,207,569,118,25,'#ffed99',root,6)
      label(shot.props.includes('mangkok')?'BAKSO':'KAMPUNG',360,262,63,root)
    }
    if(shot.light==='sore') box(-1600,-800,4000,2400,0,'#ff842628')
  }
  function table() {
    box(-1700,790,4200,1360,0,vert(790,1240,'#ffda8b','#eb8e46','#9a4024'),root,5)
    for(let i=0;i<10;i++){
      let y=800+110*i
      box(-1650,y,4160,5,0,'#6c252775')
      box(-1650,y+6,4160,5,0,'#fff9b881')
      for(let j=-6;j<=6;j++) oval(200*j+78*sin(i+j),y+37+15*cos(j),55+22*sin(j),6,null,'#81392335',3)
    }
  }
  function coin(x,y,s,r) {
    tf(x,y,r,s)
    gold(0,0,57)
    dot(0,0,49,null,'#fff5a4',5)
    dot(0,0,43,null,'#d87410',3)
    label('Rp',0,0,43,'#963f16')
    sparkle(-43,-38,16+7*sin(t*9),t)
    end()
  }
  function pot(x,y) {
    tf(x,y)
    oval(0,105,138,22,'#49222b55')
    path('M-114 0L-93 96Q0 135 93 96L114 0Z',lin(-110,0,100,0,'#ae4525','#ffad58','#e25d33','#8b2f27'),root,4)
    box(-130,-17,260,61,19,lin(-126,0,136,0,'#da5327','#ffbd72','#ce4124'),root,5)
    oval(0,-11,126,26,'#ffe387',root,4)
    oval(0,-8,111,20,'#603231')
    dirt(0,-7,1,1.17)
    end()
  }
  function sunflower(scale) {
    if(scale<.02)return
    tf(360,799,.067*sin(t*4),scale)
    line('M0 0Q-17 -80 0 -194','#347e2d',17)
    leaf(-7,-52,-1.18,1.37)
    leaf(-6,-88,1.25,1.2,1)
    tf(0,-187)
    for(let i=0;i<14;i++){
      tf(0,0,i*TAU/14+.09*sin(t*4))
      oval(0,-65,23,46,vert(-112,-40,'#fff174','#ffb107','#e96913'),'#bc5b14',3)
      end()
    }
    dot(0,0,61,rad(-22,-36,103,'#ffc55a','#dc6819'),root,4)
    for(let j of [-1,1]){
      dot(21*j,-4,7,ink)
      dot(21*j-2,-7,2,white)
      oval(33*j,10,10,6,'#ff8462')
    }
    line('M-14 13Q0 37 14 13',ink,5)
    end()
    end()
  }
  function carrier(x,y) {
    tf(x,y)
    oval(0,36,70,10,'#5a25263d')
    for(let j=0;j<6;j++){
      const a=j*14-40
      line('M'+a+' 0q-16 8 '+(12*sin(t*26+j*3))+' 33',ink,5)
    }
    for(let i of [-1,0,1]) dot(i*37,-6,i===0?15:27,rad(i*37-6,-17,34,'#985244','#321e2e'),ink,3)
    for(let i of [-1,1]) {
      line('M37 -20q'+(21*i)+' -33 '+(25*i)+' -28',ink,4)
      dot(37+25*i,-48,5,ink)
      dot(40+i*9,-12,8,white)
      dot(44+i*9,-12,4,ink)
    }
    line('M33 1q9 10 16 0',white,3)
    coin(-18,-77+4*sin(21*t),1.05,.08*sin(19*t))
    end()
  }
  function water(x,y,u) {
    const tilt=smooth(.06,.27,u)-smooth(.7,.92,u)
    can(x,y,.22+.55*tilt,.69)
    for(let j=0;j<27;j++){
      let a=(u-.22-j*.019)/.155
      if(a<0||a>1)continue
      const xx=mix(x+105,360,a)+12*sin(j*4), yy=mix(y+41,790,a*a)
      oval(xx,yy,5,10,'#6be4ff','#3570a9',1.4,-.27)
      dot(xx,yy-4,2,white)
    }
  }
  function stove(cue,u,hx,hy,elapsed) {
    // Three short flights timed to the dry pops. Grains accelerate on the way down.
    const toss=cue==='toss'?max(...[.02,.54,1.51].map(sec=>{
      const v=clamp((elapsed-sec)/.43)
      return 4*v*(1-v)
    })):0
    const glow=.65+.09*sin(t*15)+.06*cos(t*24)
    tf(360,797,0,1,.76)
    dot(0,0,346,rad(0,0,346,'#ffb333ab','#ff942b55','#ff832000'))
    end()
    oval(360,908,248,32,'#5321325a')
    box(149,818,422,95,26,vert(825,910,'#eff5f5','#8c8292','#44405a'),ink,5)
    box(169,871,66,21,9,ink)
    for(let x of [483,530])dot(x,876,16,'#ff7c44',ink,3)
    for(let i=0;i<12;i++)oval(244+i*21,823,13,19+7*sin(24*t+i),'#69dcff','#4966b7',2)
    tf(360,829,0,1,.22)
    alpha(glow)
    dot(0,0,260,rad(0,0,260,'#fffabb','#ff9b2d90','#ff941100'))
    end()
    // Handle towards the cook. Raka stays behind the counter.
    line('M227 775L49 716',ink,36)
    line('M227 772L49 713','#715565',21)
    path('M174 749Q200 876 460 836Q516 825 546 749Z',vert(750,844,'#cf4451','#781f3b'),ink,5)
    oval(360,751,185,54,'#423a48',ink,6)
    oval(360,755,165,39,'#786050','#c29246',3)
    line('M'+hx+' '+hy+'L'+(hx+106)+' 759',root,19)
    line('M'+hx+' '+hy+'L'+(hx+106)+' 759','#efb256',12)
    oval(hx+106,751,46,22,'#efad59',root,3,.35)
    seed=43
    for(let i=0;i<(cue==='saute'?0:172);i++) {
      let x=rand()*286-143
      const z=rand()
      let y=744+(rand()-.5)*(67-abs(x)*.33)-toss*z*142
      if(cue==='pour')y-=10*abs(sin(t*6+i))
      oval(360+x+(1-z)*13*sin(t*7+i),y,10,5,white,'#bf9058',1.3,t*2+i)
    }
    for(let i=0;i<5;i++){
      const a=(t*.6+i/5)%1
      oval(244+66*i+13*sin(6*t+i),700-a*127,16+18*a,27+17*a,'#fff7db35')
    }
  }
  function shaker(x,y,motion) {
    tf(x,y,.33*motion)
    box(-60,-92,120,184,21,lin(-60,0,65,0,'#af2e40','#ff7651','#bc2846'),ink,5)
    box(-65,-91,130,24,7,'#ffcf42',root,4)
    box(-59,-36,118,80,4,'#fff4ca')
    label('BERAS',0,4,28,root)
    end()
    if(abs(motion)<.16)return
    for(let i of [-1,1]) {
      tf(x+103*i,y-49+23*sin(t*13+i),i*.27)
      for(let j=0;j<3;j++)line('M'+(j*15*i)+' -22q'+(17*i)+' 29 0 55',ink,6)
      end()
    }
  }
  // A search changes visibility across cuts. Resolve it once, including on resume.
  const missing = new Set()
  const visibility = plan.shots.map(shot => {
    const words=shot.speech.map(line=>line.words).join(' ').toLowerCase()
    const prop=shot.props[0]
    if (!prop || shot.cue) return 'visible'
    const named=words.includes(prop) || (prop==='mangkok' && /mangkuk|bakso/.test(words))
    if(named && /\b(?:hilang|mencari|cari|nyari|kehilangan|mana|ketinggalan|lupa|tidak ada|nggak ada|gak ada)\b/.test(words)
        && !/\b(?:ketemu|ternyata|menemukan)\b/.test(words)) missing.add(prop)
    if(missing.has(prop) && (/\b(?:ketemu|menemukan|terlihat|kutemukan|nemu)\b/.test(words)
        || named && /\b(?:ternyata|ini|itu|ada di|di sini)\b/.test(words))) {
      missing.delete(prop)
      return 'reveal'
    }
    return missing.has(prop)?'search':'visible'
  })

  function generic(shot,u,state) {
    const has=k=>shot.props.includes(k)
    if(state==='search'){
      label('?',360,683+23*sin(t*6),100,yellow,'Pekat',ink,13)
      return
    }
    const reveal=state==='reveal'?back(.02,.72,u):1
    if(reveal<.01)return
    const tug=has('buku') && /berebut|rebutan/i.test(plan.idea) && shot!==plan.shots.at(-1)
    // Stationary props keep contact with their support as the camera moves.
    tf(360+(tug?57*sin(t*5):0),802+410*(1-reveal),0,reveal)
    if(has('buku')) {
      tf(0,-20,.12*sin(t*6))
      box(-151,-82,302,175,12,'#cc4945',ink,4)
      for(let d of [-1,1]){
        tf(0,0,0,d,1)
        path('M0 -63Q47 -98 138 -79V75Q73 55 0 84Z','#fffad8',root,4)
        end()
      }
      end()
    } else if(has('mangkok')||has('baskom')||has('sendok')||has('tetes')||has('gerobak')){
      if(has('gerobak')) box(-180,-70,360,183,6,'#38b794',ink,4)
      path('M-128 -20Q-110 82 0 77Q110 82 128 -20Z',vert(-30,65,white,'#9fbdf8'),ink,4)
      oval(0,-20,127,35,'#f9b339',ink,4)
      for(let j=0;j<6;j++)dot(j*33-81,-25+11*cos(j),22,'#b88360',root,2)
      tf(49,-131+.5*40*sin(6*t),-.21)
      line('M0 0L126 -28','#565369',19)
      oval(0,0,54,17,'#bdcce4',ink,3)
      end()
      if(has('tetes'))tear(12,-112+88*((t*2)%1),.46)
    } else if(has('bola')){
      const y=-50-133*abs(sin(t*4))
      tf(0,y,t)
      dot(0,0,89,white,ink,5)
      for(let j=0;j<5;j++){
        tf(0,0,j*TAU/5)
        line('M0 0L0 -81',ink,4)
        path('M-25 -75L0 -87L25 -75L16 -51H-16Z',ink)
        end()
      }
      path('M0 -38L37 -12L21 29H-21L-37 -12Z',ink)
      end()
    } else if(has('tas')||has('sepatu')||has('tali')) {
      box(-133,-130,198,182,46,'#369cec',ink,5)
      box(-119,-38,172,72,20,'#ffae44',ink,4)
      if(has('sepatu'))path('M16 -66H85Q90 -22 163 -8Q189 3 174 47H18Z','#fb5f45',ink,4)
      if(has('tali'))line('M12 10C-137 -144 -155 79 18 11C190 -148 182 46 12 10L74 88M12 10L-55 87',white,14)
    } else if(has('bel')||has('peluit')){
      gold(0,-29,63)
      box(-85,-8,170,37,12,'#faaa22',ink,4)
      gold(0,42,18)
    } else if(has('penghapus'))box(-86,-49,172,78,12,'#ff7979',ink,5)
    end()
  }
  // The button and both mounting screws share the wall's coordinate system.
  const bellX=320, bellY=620
  function porch(shot,i,u,f) {
    const family=plan.planner?.strategy==='canvas_tamu'
    const cue=shot.cue
    const event=key=>shot.sfx?.find(e=>e.sound===key)?.at_ms/shot.ms
    const ring=event('bel')
    const start=Number.isFinite(ring)?ring:cue==='ring'?.14:-2
    const push=smooth(start-.19,start,u)*(1-smooth(start+.065,start+.21,u))
    const depression=smooth(start-.024,start+.015,u)*(1-smooth(start+.055,start+.095,u))
    const elapsed=(u-start)*shot.ms
    const flashed=elapsed>=0 && elapsed<960
    const before=plan.shots.slice(0,i)
    const previous=before.flatMap(s=>s.sfx||[]).filter(e=>['buka_pintu','tutup_pintu'].includes(e.sound)).at(-1)?.sound
    const opening=event('buka_pintu'), closing=event('tutup_pintu')
    const swing=Number.isFinite(opening)?smooth(opening,opening+.24,u):Number.isFinite(closing)?1-smooth(max(0,closing-.16),closing+.02,u):previous==='buka_pintu'?1:0
    const opened=(Number.isFinite(opening)||Number.isFinite(closing)||previous)?swing:
      (family && ['search','look','grin'].includes(cue)?1:0)
    // Exterior plaster, shaded trim, verandah tiles and entrance mat.
    box(-1600,216,3900,740,0,vert(230,933,'#ffa55d','#ffe69f','#ffcf74'))
    box(-1600,213,3900,32,0,'#a3493a66')
    box(-1600,211,3900,13,0,'#963d26')
    box(-1600,859,3900,70,0,'#48a59c',root,4)
    box(-1600,922,3900,850,0,vert(922,1450,'#ffdbac','#d99161'))
    for(let k=-8;k<=8;k++)line('M'+(350+160*k)+' 924l'+(215*k)+' 800','#d58960',4)
    for(const y of [1001,1110,1250,1440])line('M-1300 '+y+'h3300','#c37c59',4)
    path('M396 935H728L793 1013H379Z','#286151',root,4)
    path('M409 946H718L752 990H398Z','#65be96')
    box(-138,310,350,421,16,'#eac07c',root,6)
    box(-121,329,317,377,8,vert(337,693,'#368c9b','#99e9d4'),root,4)
    line('M45 330V702M-128 493H190','#fff6c9',14)
    line('M99 375L157 339M91 408L175 354','#fff7',9)
    box(-156,699,392,48,12,'#fff2be',root,5)
    box(380,232,422,696,15,'#ffeac1',root,7)
    box(399,258,385,661,10,'#955337',root,6)
    box(418,274,349,639,4,vert(282,850,'#533252','#9f6a6a','#f3b570'))
    box(437,708,330,198,0,vert(708,909,'#7e4f4f','#c6825e'))
    box(504,347,150,116,8,'#ffdb9d',root,6)
    dot(610,382,23,yellow)
    path('M510 440L556 392L613 440Z','#428f79')
    if(family && opened>0){
      c.save()
      c.beginPath();c.rect(419,273,345,639);c.clip()
      const scale=.62+.14*opened
      tf(0,-35-30*(1-opened))
      oval(555,934,126,12,'#38182866')
      standing(555,scale)
      const hand=cue==='open'||cue==='shut'||Number.isFinite(opening)?[min(664,418+318*opened),686-16*opened]:null
      performer('ibu',1,555,scale,shot,u,f,hand)()
      end()
      c.restore()
    }
    // Door swings inwards on its right-hand hinges. Only the leaf moves.
    const width=350*(1-.91*opened), edge=768-width
    tf(edge,275+opened*65)
    c.transform(width/350,-.18*opened,0,1-.10*opened,0,0)
    box(0,0,350,638,6,lin(0,0,350,0,'#9d442a','#d57741','#a7492c'),root,6)
    for(const y of [26,341]){
      box(24,y,300,269,10,'#8a3827','#ffb367',5)
      box(38,y+12,272,239,8,'#c35b32')
    }
    box(108,66,138,174,53,'#91dddd',root,7)
    line('M177 70V236M111 152H242',root,7)
    box(17,341,55,94,15,'#6b3331',root,3)
    gold(45,378,23)
    box(40,366,77,18,8,'#ffcb54',root,3)
    end()
    // Recessed mounting plate, conduit, rubber gasket, metal rim and button travel.
    line('M320 226V637','#774c37',12)
    line('M318 226V637','#e0b474',7)
    for(const y of [307,412,536])box(309,y,22,11,4,'#875a39',root,2)
    box(267,450,106,61,10,'#207e78',root,4)
    label('12',320,482,38,white)
    tf(bellX,bellY)
    box(-42,-62,108,172,17,'#76362055')
    box(-52,-74,111,168,17,'#674639',ink,4)
    box(-56,-82,108,168,17,lin(-54,0,54,0,'#75909a','#fff8ce','#91a7ad'),ink,4)
    box(-47,-74,89,151,12,'#fdf0ca',root,2)
    for(const y of [-59,61]){
      dot(-2,y,6,'#9f9f91',ink,1.8)
      line('M-5 '+(y+2)+'l6 -4',ink,2)
    }
    dot(0,3,40,'#543843',ink,3)
    dot(0,0,35,flashed?'#ffef71':'#e7b560',root,3)
    dot(0,0,30,'#982d20',ink,2)
    const dy=-8+8*depression
    dot(0,dy,28-depression*3,rad(-9,dy-11,41,flashed?'#fff599':'#ffbe66','#ff5133','#bd2814'),root,2)
    oval(-7,dy-11,10,5,'#fffb')
    end()
    if(flashed){
      tf(bellX,bellY,0,1+.12*sin(26*t))
      for(const side of [-1,1]){
        tf(0,0,0,side,1)
        line('M52 -26Q72 0 52 26M68 -40Q98 0 68 40',ink,12)
        line('M52 -26Q72 0 52 26M68 -40Q98 0 68 40',yellow,6)
        end()
      }
      end()
    }
    const outside=family?['raka']:[...shot.cast]
    if(!family){
      const presser=shot.actions.find(a=>a.verb==='tekan'&&a.target==='bel')?.who
      if(presser&&outside.indexOf(presser)===1)outside.reverse()
    }
    outside.forEach((id,j)=>{
      const x=j===0?150:565
      const s=family?.72:.70
      const target=cue==='ring'||Number.isFinite(ring)
        ?[mix(x+64,bellX-42,push),mix(725,bellY+9+depression*5,push),'point']
        :cue==='look'?[mix(258,197,smooth(.04,.27,u)),mix(645,744,smooth(.04,.27,u))]:null
      oval(x,934,123,19,'#7e43274d')
      standing(x,s)
      performer(id,j,x,s,shot,u,f,j===0?target:null)()
    })
  }
  function standing(x,s){
    tf(x,805,0,s)
    for(const side of [-1,1]){
      tf(0,0,0,side,1)
      box(4,5,117,146,21,'#293f68',ink,4)
      box(11,105,101,36,10,'#42628a',ink,3)
      box(19,132,129,42,20,'#572e2b',ink,5)
      box(19,159,133,16,8,white,ink,3)
      end()
    }
    end()
  }
  function drawnProp({bentuk,warna,detail}) {
    const paint={merah:'#f14443',kuning:'#ffc01b',biru:'#3496ed',hijau:'#45c47a',ungu:'#9052cc',jingga:'#ff871b',putih:'#fffced',cokelat:'#984521','merah muda':'#ff86ad',hitam:'#424258'}[warna]
    const fill=lin(-80,0,82,0,paint,'#fffbee',paint,paint)
    const cap=vert(-105,-46,'#a0e7ef','#395173')
    if(detail==='pegangan'||bentuk==='cangkir'){
      line('M45 -31Q117 -60 98 0Q91 41 45 35',ink,24)
      line('M45 -31Q117 -60 98 0Q91 41 45 35',paint,17)
    }
    if(bentuk==='botol'){
      path('M-32 -80H32V-55Q57 -48 57 -16V83Q57 99 38 99H-38Q-57 99 -57 83V-16Q-57 -48 -32 -55Z',fill,ink,5)
      box(-40,-105,80,43,10,cap,ink,4)
      box(-54,63,108,22,6,'#465776',ink,4)
    }else if(bentuk==='buah'){
      oval(-29,6,65,78,fill,ink,4);oval(26,9,64,74,fill,ink,4)
      line('M0 -54Q-7 -77 13 -97',root,8)
    }else if(bentuk==='mangkuk'){
      path('M-99 -39Q-92 86 0 80Q92 86 99 -39Z',fill,ink,5)
      oval(0,-39,99,22,white,ink,4)
    }else if(bentuk==='tabung'||bentuk==='cangkir'){
      box(-64,-63,128,139,22,fill,ink,5)
      oval(0,-62,64,17,white,ink,4)
      if(detail==='tutup')box(-70,-81,140,35,12,cap,ink,4)
    }else{
      if(bentuk==='tas')line('M-34 -32Q0 -144 34 -32',ink,16)
      box(-96,-58,192,131,bentuk==='bantal'?46:17,fill,ink,5)
      if(bentuk==='mainan'){
        for(let s of [-1,1])dot(38*s,-6,12,ink)
        line('M-20 18Q0 47 20 18',ink,7)
      }
    }
    if(detail==='daun')leaf(0,-61,.96,.61,1)
    if(detail==='roda')for(let side of [-1,1])dot(side*57,77,23,'#454051',ink,5)
    if(detail==='garis')for(let y of [-23,0,23])box(-53,y,106,8,3,'#fff8',ink,1)
    if(detail==='pita'){
      for(let side of [-1,1])oval(side*31,-44,33,22,'#fb6771',ink,4,side*-.3)
      dot(0,-44,16,yellow,ink,4)
    }
    if(!['garis','pita'].includes(detail))gold(0,13,16)
  }

  function illustration(index,x,y,size,angle=0) {
    const item=plan.illustration.items[index]
    if(item.recipe){
      tf(x,y,angle,size/215)
      drawnProp(item.recipe)
      end()
      return
    }
    const img=art.get(item.icon)
    tf(x,y,angle,size/384)
    c.drawImage(img,-192,-192,384,384)
    end()
  }

  function waterside(v,shot) {
    box(-1800,-990,4400,2300,0,vert(-132,621,'#52bce4','#fff7cc'))
    dot(110,146,68,'#ffe88c')
    for(let i=-4;i<4;i++)cloud(i*459+9*t,125+48*sin(i*5),1)
    for(let k=-4;k<5;k++){
      oval(330*k,652,357,419+45*sin(k),vert(255,630,'#88c7ad','#4a9278'))
      oval(330*k+190,747,305,372+34*sin(k),vert(370,740,'#a5d875','#36987d'))
    }
    for(const side of [-1,1]){
      tf(361+side*334,754,.04*sin(t*1.5),side,1)
      path('M-15 50Q30 -196 39 -387L104 -373Q80 -118 70 50Z','#986346',root,4)
      for(let j=0;j<9;j++)dot(35+114*cos(j*1.9),-448+88*sin(j*1.9),98,vert(-597,-327,'#c3ec64','#389f59'), '#3b9356',3)
      end()
    }
    box(-1500,716,3600,894,0,vert(716,900,'#b7de62','#91bb50'))
    for(let j=-6;j<20;j++)oval(72*j,807,56,24,'#7d533a48')
    if(shot.light==='sore')box(-1500,-850,3900,1850,0,'#ff8a3638')
  }

  function pond(v){
    const tint=({susu:'#fffef4',cokelat:'#a8623a',coklat:'#a8623a',madu:'#ffbc32',kopi:'#885c44',teh:'#d68c32',stroberi:'#ff8699'})[v.liquid]||'#63cce5'
    const rim=v.liquid==='air'?'#2e9dbe':'#cc9761'
    box(-1230,834,3500,810,0,vert(834,1250,tint,v.liquid==='susu'?'#efdcb9':tint),rim,5)
    for(let j=0;j<49;j++){
      const x=(j*107%1090)-160+9*sin(j+t*2), y=855+(j*71%540)
      oval(x,y,11+9*cos(t+j),2.8,j%2?'#ffffffa1':'#ae703c25')
    }
    for(const side of [-1,1]){
      tf(360+346*side,861,0,side,1)
      for(let k=0;k<5;k++)oval(25*k,1,66,32,vert(-18,36,'#c59867','#674052'),root,4)
      for(let i=0;i<7;i++)leaf(29,2,-1.35+i*.39+.08*sin(t+i),.75,2)
      end()
    }
    if(v.liquid!=='air'){
      tf(106,809,0,.81)
      box(-6,-82,16,115,5,'#a8754a',root,3)
      box(-100,-90,200,74,13,'#fff4ce',root,4)
      label(v.liquid.toUpperCase(),0,-51,30,root)
      end()
    }
  }

  function fishing(v,shot,i,u,f) {
    const cue=shot.cue, thrown=cue==='action'?smooth(.03,.53,u):i?1:0
    const bite=cue==='surprise'?pulse(.03,.73,u):0
    const pull=cue==='pull'?smooth(.06,.92,u):['question','reveal'].includes(cue)?1:0
    const show=cue==='reveal'?smooth(.04,.43,u):0
    const hx=282-2*pull,hy=704-33*pull+4*sin(4*t)
    const x=348+42*thrown-20*pull+7*sin(t*3), y=639-268*(1-thrown)+260*thrown-76*pull+48*bite-191*show
    const tipX=347+41*thrown-41*pull,tipY=285+124*thrown-109*pull+53*bite+7*sin(3*t)
    const hands=shot.cast.map((id,j)=>performer(id,j,j?591:136,.738,shot,u,f,j?null:[hx,hy]))
    path('M-150 766Q365 709 899 760L900 849H-150Z',vert(730,831,'#c8de59','#8abd49'), '#598137',4)
    for(let j=0;j<23;j++)oval(j*41,826+5*sin(j),32,16,vert(811,844,'#d7b17e','#9f7044'),root,2)
    pond(v)
    const rod='M'+(hx-16)+' '+(hy+30)+' Q'+(hx+43)+' '+(tipY+38-92*bite)+' '+tipX+' '+tipY
    line(rod,ink,16)
    line(rod,'#f19a39',10)
    dot(tipX,tipY,10,'#ffbe41',ink,3)
    dot(hx-24,hy+44,19,'#de8127',ink,4)
    line('M'+tipX+' '+tipY+' Q'+(x+9*sin(t*3))+' '+((tipY+y)/2)+' '+x+' '+y,'#49384b',3)
    if(thrown>.91){
      for(let k=0;k<3;k++){
        let p=(.89*t+k/3)%1
        tf(x,903);alpha(.76*(1-p));oval(0,0,34+p*114,6+p*26,null,'#be925a',3);end()
      }
    }
    if(show>0){
      line('M'+x+' '+y+'v52',ink,3)
      tf(x,y+41)
      c.beginPath();c.rect(-180,-278,360,905-y-41+278);c.clip()
      illustration(0,0,69,161,.18*sin(5*t))
      end()
      for(let k=0;k<8;k++)sparkle(x+112*cos(k*.785),y+105+96*sin(k*.785),show*(11+4*sin(t*6+k)),t)
    }
    if(bite>0||show>0||cue==='action'){
      const p=cue==='action'?clamp((u-.43)*3):cue==='reveal'?clamp((u-.09)*2):clamp(u*2)
      for(let j=0;j<10;j++){
        const a=clamp(p*(1+j*.05))
        const h=4*a*(1-a)
        if(h>0)oval(x+(j%2?1:-1)*(41+12*j)*a,908-(65+12*j)*h,8*h,16*h,white,'#c69c62',1.6,j%2?.7:-.7)
      }
    }
    if(bite<.86){
      tf(x,y,.17*sin(t*6))
      oval(0,-8,17,26,'#fffceb',ink,3)
      path('M-17 -9Q-14 -47 9 -30Q16 -22 17 -9Z','#ef3a31',ink,2)
      end()
    }
    hands.forEach(draw=>draw())
    v.items.slice(1).forEach((a,k)=>illustration(k+1,116+460*k,885,112))
  }

  function everyday(v,shot,i,u,f) {
    const kind=v.kind, cue=shot.cue, reveal=cue==='reveal', surprise=cue==='surprise'
    const a=(i+u)/plan.shots.length
    const pass=smooth(.16,.91,a)
    const travel=kind==='ride'
    const bike=travel&&v.items[0].icon==='bicycle'
    const rideX=travel?135+(shot.cast.length===1?424:205)*a:0
    const ground=travel||['meet','find','chase','fly'].includes(kind)
    const center=shot.cast.length===1?360:168
    const handX=shot.cast.length===1?455:278+164*pass,handY=717+9*sin(5*t)
    const hands=shot.cast.map((id,j)=>{
      let point
      if(kind==='give'&&(shot.cast.length===1||j===Number(pass>=.5)))point=[handX+(j?44:-44),handY+18]
      if(bike&&!j)point=[rideX+89,734]
      if(kind==='cook'&&!j)point=[237+46*sin(t*6),673+12*cos(t*6)]
      if(kind==='fly'&&!j)point=[269,692]
      const x=travel&&!j?rideX:travel?594:j?552:center
      return performer(id,j,x,travel?j?.48:.58:.77,shot,u,f,point)
    })
    if(kind==='cook'&&hands.length>1){
      const rear=hands.pop()
      rear()
    }
    if(v.shore)pond(v)
    else if(!ground)table()
    else {
      box(-1600,785,3800,810,0,vert(785,1130,'#ffe9aa','#ce8842'),root,4)
      for(let j=-5;j<14;j++)oval(104*j,922+55*sin(j),36,6,'#ad533623')
    }
    let x=360, y=786, size=183, r=.04*sin(4*t)
    if(kind==='grow'){
      pot(360,811)
      const grow=smooth(.12,.86,a)
      line('M360 798Q377 754 360 '+(790-grow*162),'#358335',15)
      if(grow>.05)for(let d of [-1,1])leaf(360,763-grow*28,d*.93,grow*.92,1)
      size=42+133*grow;y=773-grow*189
    }else if(kind==='cook'){
      stove('saute',u,237+46*sin(t*6),673+12*cos(t*6),0)
      size=143;y=711-abs(sin(5*t))*(surprise?172:38);r=.39*sin(t*5)
    }else if(kind==='fly'){
      x=355+109*sin(t*1.39);y=671-471*smooth(.06,.42,a)+37*cos(3*t)
      line('M269 692Q327 647 '+x+' '+(y+61),'#5e3436',3)
      r=.21*sin(t*3)
    }else if(kind==='give'){
      x=handX;y=handY;size=161
    }else if(travel){
      x=rideX;y=828;size=286;r=.022*sin(12*t)
    }else if(['meet','chase','find'].includes(kind)){
      const shift=kind==='chase'?sin(t*2.5):sin(t*1.2)
      x=365+(kind==='chase'?199:56)*shift;y=842-abs(sin(6*t))*(kind==='chase'?53:13)
      r=.093*sin(t*6)
      if(kind==='find')size*=smooth(.45,.69,a)
    }
    if(!['cook','grow','give','fly'].includes(kind))oval(x,kind==='show'?857:travel?953:918,size*.54,15,'#5c273945')
    if(bike){
      tf(x,889)
      for(const side of [-1,1]){
        const hub=103*side
        dot(hub,0,60,'#eee8d699',ink,12)
        for(let k=0;k<9;k++){
          const angle=TAU*k/9+x/60
          line('M'+hub+' 0l'+(53*cos(angle))+' '+(53*sin(angle)),'#736d78',2.7)
        }
        gold(hub,0,10)
      }
      const frame='M-103 0L-27 -89L65 -101L9 0H-103M9 0L-32 -103M103 0L53 -144H91'
      line(frame,ink,18);line(frame,'#ff6544',11)
      line('M-49 -99H-2M70 -150H95',ink,16)
      for(const side of [-1,1]){
        const ex=9+side*27*cos(6*t),ey=side*27*sin(6*t)
        line('M-24 -94Q'+(51+ex)+' -71 '+ex+' '+ey,'#393968',31)
        oval(ex+10,ey,27,12,white,ink,4)
      }
      gold(9,0,15)
      end()
    }else if(size>1)illustration(0,x,y,size,r)
    if(kind==='find'&&a<.60)label('?',360,703+12*sin(t*4),87,yellow,'Pekat',ink,7)
    v.items.slice(1).forEach((obj,j)=>illustration(j+1,j?591:134,856,122))
    if(reveal||surprise)for(let j=0;j<6;j++)sparkle(x+130*cos(j*1.05),y+112*sin(j*1.05),12+6*cos(8*t+j),t)
    hands.forEach(draw=>draw())
  }

  function autoScene(v,shot,i,u,f){
    const fish=v.kind==='fish', detail=shot.camera==='detail_benda'
    const close=v.kind!=='ride'&&((shot.camera==='reaksi'&&u<.55)||(shot.cue==='wait'&&i%3===0&&u<.78))
    const focus=shot.cast.indexOf(shot.focus)
    const zoom=close?1.39:detail&&u>.33&&u<.86&&!['fly','ride','chase'].includes(v.kind)?1.39:.856
    const cx=close?(focus>0?538:!fish&&shot.cast.length===1?360:182):fish&&zoom>1?368:360
    const cy=close?522:zoom>1?fish?769:710:596
    ctx.resetTransform()
    style()
    tf(canvas.width/2,canvas.height/2,0,canvas.height/1280*(zoom+.024*u))
    c.translate(-cx,-cy)
    if(v.shore)waterside(v,shot)
    else backdrop(shot)
    if(fish)fishing(v,shot,i,u,f)
    else everyday(v,shot,i,u,f)
    end()
  }

  function frame(n) {
    t=n/plan.fps
    const i=bounds.findIndex(b=>b>n)-1, shot=plan.shots[i], f=n-bounds[i]
    const u=f/(bounds[i+1]-bounds[i]), cue=shot.cue, prev=plan.shots[i-1]?.cue
    if(plan.illustration)return autoScene(plan.illustration,shot,i,u,f)
    const has=k=>shot.props.includes(k)
    const kitchen=has('wajan') || has('beras')
    const garden=has('pot')||has('tunas')||has('uang')
    const money=has('uang')
    const visitor=plan.planner?.strategy==='canvas_tamu' || shot.layout==='porch'
    const focus=shot.focus||shot.speech[0]?.speaker
    const ids=shot.cast
    const composed=(garden||kitchen)&&shot.beat&&ids.length===2
    const px=ids.map((v,j)=>ids.length===1?360:composed?166+388*j:158+404*j/(ids.length-1))
    const fx=px[ids.indexOf(focus)]??360
    let cx=360,cy=624,z=.92
    if(['dekat','reaksi'].includes(shot.camera)){cx=mix(360,fx,.76);cy=556;z=1.17}
    if(shot.camera==='gerak_mendekat'){cx=mix(360,fx,u*.49);z=.93+.16*u}
    if(shot.camera==='detail_benda'){cy=732;z=1.32}
    if(cue==='ant'){cy=850;cx=290+194*u;z=1.95}
    if(cue==='sambal'){cy=645;z=1.23}
    if(cue==='bloom'){cx=360;cy=623;z=prev==='bloom'?.89:1.04}
    if(cue==='music'){cx=437;cy=621;z=1.22}
    if(cue==='water'){cx=318;cy=622;z=1.04}
    if(['plant','garden'].includes(cue)){
      cx=238;cy=583;z=1.04
      if(i>0&&cue===prev){cx=shot.camera==='dekat'?192:301;cy=shot.camera==='dekat'?525:689;z=1.22}
    }
    if(['bring','packet'].includes(cue)){cx=382;cy=598;z=.95}
    if(cue==='buried' && prev!=='bury' && prev!=='buried')cy=655
    if(visibility[i]==='reveal'){cx=360;cy=653;z=1.09}
    if((garden||kitchen)&&shot.beat){
      cx=360;cy=621;z=.816
      const reaction=cue==='fry'&&prev==='toss'||cue==='buried'&&prev==='bury'||cue==='trail'&&prev==='bloom'
      if(reaction && u<.64){cx=fx;cy=546;z=1.55}
      if(cue==='toss'&&u<.36){cx=353;cy=713;z=1.61}
      if(cue==='music'&&u<.28){cx=392;cy=686;z=1.82}
      if(cue==='plant'||(cue==='water'&&!money)){cx=237;cy=597;z=1.06}
      if(cue==='drop'&&u>.22){cx=355;cy=720;z=1.65}
      if(cue==='packet'&&u<.42){cx=433;cy=687;z=1.67}
      if(cue==='bury'&&u<.68){cx=372;cy=719;z=1.52}
      if(cue==='bloom'&&prev!=='bloom'&&u<.51){cx=360;cy=666;z=1.46}
      if(cue==='sambal'&&u>.34&&u<.83){cx=360;cy=707;z=1.72}
      if(cue==='ant'){cy=846;cx=295+137*u;z=1.94}
    }
    if(visitor){
      cx=360;cy=590;z=.87
      if(cue==='pass'){cx=284;cy=596;z=.99}
      if(cue==='ring'){
        if(u<.47){cx=287;cy=608;z=2.16+.15*smooth(0,.25,u)}
        else {cx=227;cy=607;z=1.19}
      }
      if(cue==='look'&&u>.38){cx=547;cy=513;z=1.54}
      if(cue==='grin'&&shot.focus==='ibu'){cx=503;cy=537;z=1.35}
      if(cue==='grin'&&shot.focus==='raka'){cx=195;cy=603;z=1.54}
      if(cue==='search'&&shot.focus==='raka'){cx=233;cy=594;z=1.11}
    }
    if(ids.length>2)z*=.85
    z+=.038*smooth(.02,.96,u)
    const shake=['sambal','toss','bloom'].includes(cue)?7*pulse(.24,.25,u):0
    ctx.resetTransform()
    style()
    const scale=canvas.height/1280
    tf(canvas.width/2,canvas.height/2,0,scale*z)
    c.translate(-cx+sin(t*57)*shake,-cy+cos(t*49)*shake)
    backdrop(shot)
    if(garden){
      // Sun through leaves. Sway is tied to world time rather than each shot.
      const morning=shot.light==='pagi'
      if(morning){
        dot(77,141,667,rad(77,141,667,'#fff8bdc2','#ffdb7344','#fff58800'))
        path('M-142 -180H124L714 897H432Z','#fffce61a')
        path('M171 -173H230L801 871H733Z','#ffffdc20')
      }
      for(const side of [-1,1]){
        tf(360+side*381,112,.082*sin(t*1.6+side),side,1)
        line('M65 -20Q-24 5 -120 86','#77532e',10)
        for(let j=0;j<6;j++)leaf(32-j*29,2+j*15,-2.6+j*.22+.109*sin(t*2+j),1.28-j*.045,j%3)
        end()
      }
    }
    if(kitchen)box(-1500,-710,3700,2400,0,vert(300,809,'#ffae570e','#ff9e4235'))
    if(visitor){porch(shot,i,u,f);end();return}
    const hands=[]
    const spatula=[221+40*sin(6*t),681+11*cos(6*t)]
    const canX=242,canY=681+5*sin(t*5)
    const age=k=>u*shot.ms*.001-(shot.sfx?.find(e=>e.sound===k)?.at_ms??0)*.001
    const phase=age('kaleng')
    const amp=max(...[.14,.69,1.28].map(a=>pulse(a,.53,phase)))
    const motion=cue==='music'?amp*sin(phase*31):0
    const jar=[396+34*motion,707-16*motion]
    const places=ids.map((id,j)=>{
      let hand
      if(money&&['bloom','trail','ant'].includes(cue))hand=[j?549:174,728+10*sin(t*5)]
      if(has('buku') && visibility[i]==='visible' && ids.length===2){
        const tug=/berebut|rebutan/i.test(plan.idea) && shot!==plan.shots.at(-1)
        hand=[360+(j?133:-133)+(tug?57*sin(t*5):0),757+14*sin(t*4+j)]
      }
      if(j===0 && kitchen && !['music','shake'].includes(cue))hand=spatula
      if(j===1 && ['music','shake'].includes(cue))hand=[jar[0]+54,jar[1]+21]
      if(j===0 && money && ['show','drop'].includes(cue))hand=[284+40*smooth(.1,.34,u),651+12*sin(t*5)]
      if(j===0 && cue==='water')hand=[canX-46,canY-38]
      if(j===1 && ['packet','bring','bury'].includes(cue))hand=[473,667+11*sin(t*4)]
      return hand
    })
    ids.forEach((id,j)=>{
      if(j===1&&(['plant','garden'].includes(cue) || cue==='water'&&!money))return
      const entry=cue==='bring'&&prev!=='bring'?410*(1-smooth(0,.45,u)):0
      hands.push(performer(id,j,px[j]+entry,ids.length>2?.65:composed?.808:.94,shot,u,f,places[j]))
    })
    // A child reacting to the pan is in the background, including both hands.
    if(kitchen && ids[1]==='raka' && ['pour','fry','toss'].includes(cue)){
      const [rearHands]=hands.splice(1,1)
      rearHands()
    }
    table()
    if(garden){
      for(let j=0;j<7;j++){
        const off=8*sin(1.5*t+j)
        oval(103*j+off,841+34*cos(j),76,23,'#7243291f',null,0,-.19)
      }
      oval(414,924,178,23,'#51253137',null,0,.03)
    }
    const behindPlant=money&&(['bloom','trail','ant'].includes(cue)||!cue)
    if(behindPlant)hands.forEach(show=>show())
    if(garden) {
      pot(360,811)
      if(money) {
        const plantIndex=plan.shots.findIndex(s=>s.actions.some(a=>a.verb==='tanam'&&a.target==='uang'))
        const planting=plantIndex<0?min(1,plan.shots.length-1):plantIndex
        if(cue==='show'||cue==='drop'||(!cue&&i<=planting)){
          const fall=cue==='drop'||(cue==='show'&&plan.shots[i+1]?.cue==='water')?smooth(.31,.64,u):!cue&&i===planting?smooth(.18,.65,u):0
          if(fall<.96)coin(mix(places[0]?.[0]??280,360,fall)+38*(1-fall),mix(610+12*sin(t*5),797,fall),1-.49*fall,.18*sin(t*4)+fall*5)
          if(fall>.91)dirt(360,800)
        }
        if(cue==='wait')dirt(360,800+5*sin(t*18))
        if(['bloom','ant','trail'].includes(cue)||(!cue&&i>planting&&i>=plan.shots.length/2)){
          const a=cue==='bloom'&&prev!=='bloom'?back(0,.59,u):1
          sunflower(a)
          for(let j=0;j<6;j++)sparkle(360+138*cos(j*1.04),611+109*sin(j*1.04),a*(10+7*sin(t*5+j)),t)
        }
        if(cue==='trail'||cue==='ant')for(let j=0;j<17;j++)dot(304+15*j,917+7*sin(j*2),3,root)
        if(cue==='ant')carrier(241+316*u,883+4*sin(t*22))
      } else {
        const sz=cue==='sambal'?1-smooth(.02,.28,u):cue==='plant' && prev!=='plant'?back(.01,.59,u):1
        if(sz>.01){plant(321,797,sz,1);chili(291,719,.5,sz*.7)}
        if(['packet','bring','bury'].includes(cue)){
          const a=cue==='bury'?smooth(.18,.69,u):0
          const entry=cue==='bring'&&prev!=='bring'?410*(1-smooth(0,.45,u)):0
          if(a<.98)terasi(409+entry,651+11*sin(t*4)+145*a,-.12+.16*sin(t*3),.83*(1-a))
        }
        if(cue==='sambal'){
          const a=back(.16,.56,u)
          if(a>.01)bowl(360,797-63*a,.92*a,.06*sin(t*5))
          for(let j=0;j<12;j++)sparkle(360+200*cos(j*PI/6),696+138*sin(j*PI/6),a*(15+8*sin(t*5+j)),t,yellow)
        }
      }
      if(cue==='water')water(canX,canY,u)
    } else if(kitchen) {
      if(['music','shake'].includes(cue))shaker(...jar,motion)
      else stove(cue,u,...spatula,age('beras_loncat'))
    } else if(has('pohon')||has('matahari')||has('bayangan')){
      let p=(i+u)/plan.shots.length
      gold(151+420*p,251-88*sin(p*PI),72)
      oval(360+(0.5-p)*193,843,38+abs(.5-p)*234,28,'#421e3980')
      box(335,569,50,276,21,'#ac6643',root,4)
      for(let j=0;j<6;j++)dot(360+70*cos(j),561+60*sin(j),69,rad(341,489,198,'#c7e841','#23873b'),ink,3)
    } else generic(shot,u,visibility[i])
    if(!behindPlant)hands.forEach(show=>show())
    end()
    if(garden&&canvas.width/canvas.height<.7){
      tf(0,0,0,scale);foreground();end()
    }
  }
  return {canvas,draw:frame}
}
