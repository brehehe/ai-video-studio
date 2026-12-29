'use strict';
/**
 * Generator aset ekstensi prosedural KRIUKARTA.
 * Menjaga desain & warna asli (payung-kecil: hijau #87bf40 + krem #fff9eb + garis #211c2c)
 * sambil membuat variasi kondisi yang dibutuhkan cerita (tertutup, membuka, terbuka,
 * berlubang, bocor, menutup). Hasil PNG transparan 480×480 disimpan di storage privat.
 */
const fs = require('node:fs');
const path = require('node:path');
const { createCanvas, loadImage } = require('@napi-rs/canvas');

const [assetRoot, outRoot, family] = process.argv.slice(2);
if (!assetRoot || !outRoot || !family) {
  console.error('ERROR ARGS');
  process.exit(1);
}
const INK = '#211c2c';
const GREEN = '#87bf40';
const CREAM = '#fff9eb';
const WATER = '#63bfe0';

function stroke(ctx, w = 8) {
  ctx.strokeStyle = INK;
  ctx.lineWidth = w;
  ctx.lineJoin = 'round';
  ctx.lineCap = 'round';
  ctx.stroke();
}
function cutHole(ctx, cx, cy, r) {
  const pts = [];
  const n = 11;
  for (let i = 0; i < n; i++) {
    const a = (Math.PI * 2 * i) / n;
    const rr = r * (0.82 + ((i * 37) % 13) / 40);
    pts.push([cx + Math.cos(a) * rr, cy + Math.sin(a) * rr]);
  }
  // cut transparent hole
  ctx.save();
  ctx.globalCompositeOperation = 'destination-out';
  ctx.beginPath();
  pts.forEach(([x, y], i) => (i ? ctx.lineTo(x, y) : ctx.moveTo(x, y)));
  ctx.closePath();
  ctx.fillStyle = '#000';
  ctx.fill();
  ctx.restore();
  // jagged rim
  ctx.beginPath();
  pts.forEach(([x, y], i) => (i ? ctx.lineTo(x, y) : ctx.moveTo(x, y)));
  ctx.closePath();
  stroke(ctx, 7);
  // inner shade line
  ctx.beginPath();
  pts.forEach(([x, y], i) => {
    const nx = cx + (x - cx) * 0.72, ny = cy + (y - cy) * 0.72;
    i ? ctx.lineTo(nx, ny) : ctx.moveTo(nx, ny);
  });
  ctx.closePath();
  ctx.strokeStyle = 'rgba(255,249,235,0.65)';
  ctx.lineWidth = 3;
  ctx.stroke();
  return pts;
}
function droplet(ctx, x, y, s = 1) {
  ctx.save();
  ctx.translate(x, y);
  ctx.scale(s, s);
  ctx.beginPath();
  ctx.moveTo(0, -24);
  ctx.bezierCurveTo(18, -2, 16, 18, 0, 22);
  ctx.bezierCurveTo(-16, 18, -18, -2, 0, -24);
  ctx.closePath();
  ctx.fillStyle = WATER;
  ctx.fill();
  stroke(ctx, 4);
  ctx.beginPath();
  ctx.arc(-4, 4, 4, 0, Math.PI * 2);
  ctx.fillStyle = 'rgba(255,249,235,0.8)';
  ctx.fill();
  ctx.restore();
}

async function payung(outDir) {
  fs.mkdirSync(outDir, { recursive: true });
  const basePath = path.join(assetRoot, '05_Properti/aksesori/payung-kecil.png');
  const base = await loadImage(fs.readFileSync(basePath));
  const out = {};
  const save = (state, canvas) => {
    const p = path.join(outDir, state + '.png');
    fs.writeFileSync(p, canvas.toBuffer('image/png'));
    out[state] = p;
  };
  // open: aset asli dipertahankan warna & bentuknya
  {
    const c = createCanvas(480, 480);
    const x = c.getContext('2d');
    x.drawImage(base, 0, 0, 480, 480);
    save('open', c);
  }
  // open_hole
  let holeCanvas = null;
  {
    const c = createCanvas(480, 480);
    const x = c.getContext('2d');
    x.drawImage(base, 0, 0, 480, 480);
    cutHole(x, 250, 156, 25);
    holeCanvas = c;
    save('open_hole', c);
  }
  // leaking: lubang + tetesan air
  {
    const c = createCanvas(480, 480);
    const x = c.getContext('2d');
    x.drawImage(holeCanvas, 0, 0);
    droplet(x, 248, 226, 0.72);
    droplet(x, 222, 286, 0.58);
    droplet(x, 272, 332, 0.66);
    droplet(x, 244, 396, 0.52);
    ctxSplash(x);
    save('leaking', c);
  }
  // opening: payung setengah terbuka (sumbu memanjang)
  {
    const c = createCanvas(480, 480);
    const x = c.getContext('2d');
    x.save();
    x.translate(240, 258);
    x.rotate(-0.1);
    x.scale(0.56, 1);
    x.drawImage(base, -240, -258, 480, 480);
    x.restore();
    save('opening', c);
  }
  // closing: hampir menutup
  {
    const c = createCanvas(480, 480);
    const x = c.getContext('2d');
    x.save();
    x.translate(246, 258);
    x.rotate(0.16);
    x.scale(0.34, 1);
    x.drawImage(base, -246, -258, 480, 480);
    x.restore();
    save('closing', c);
  }
  // closed: payung terlipat, tetap warna & garis yang sama
  {
    const c = createCanvas(480, 480);
    const x = c.getContext('2d');
    x.save();
    x.translate(240, 236);
    x.rotate(-0.36);
    // handle stem + hook
    x.beginPath();
    x.moveTo(0, -120);
    x.lineTo(0, 176);
    x.quadraticCurveTo(0, 218, 40, 210);
    x.quadraticCurveTo(52, 198, 46, 186);
    x.strokeStyle = INK;
    x.lineWidth = 12;
    x.lineCap = 'round';
    x.stroke();
    // folded canopy
    x.beginPath();
    x.moveTo(0, -168);
    x.quadraticCurveTo(-62, -70, -42, 86);
    x.quadraticCurveTo(-20, 112, 0, 112);
    x.quadraticCurveTo(20, 112, 42, 86);
    x.quadraticCurveTo(62, -70, 0, -168);
    x.closePath();
    x.fillStyle = GREEN;
    x.fill();
    stroke(x, 8);
    // panel lipatan krem di tengah
    x.beginPath();
    x.moveTo(0, -166);
    x.quadraticCurveTo(-14, -50, -10, 102);
    x.lineTo(10, 102);
    x.quadraticCurveTo(14, -50, 0, -166);
    x.closePath();
    x.fillStyle = CREAM;
    x.fill();
    stroke(x, 5);
    // ikat/tali krem
    x.save();
    x.rotate(0.05);
    x.beginPath();
    x.roundRect(-46, 44, 92, 18, 8);
    x.fillStyle = CREAM;
    x.fill();
    stroke(x, 5);
    x.restore();
    // ujung atas krem
    x.beginPath();
    x.arc(0, -168, 10, 0, Math.PI * 2);
    x.fillStyle = CREAM;
    x.fill();
    stroke(x, 5);
    x.restore();
    save('closed', c);
  }
  return out;
}
function ctxSplash(x) {
  x.save();
  x.strokeStyle = WATER;
  x.lineWidth = 5;
  x.lineCap = 'round';
  for (const [dx, dy] of [[-26, -3], [-18, -9], [20, -8], [28, -2]]) {
    x.beginPath();
    x.moveTo(244 + dx * 0.3, 420);
    x.lineTo(244 + dx, 420 + dy);
    x.stroke();
  }
  x.restore();
}

function permen(outDir) {
  fs.mkdirSync(outDir, { recursive: true });
  const c = createCanvas(480, 480);
  const x = c.getContext('2d');
  const colors = ['#ef4937', '#ffcb34', '#18ada2', '#348ac0', '#9b5fc7', '#ff7337', '#ef4937', '#ffcb34'];
  const centers = [[240, 120], [145, 190], [335, 195], [190, 285], [300, 290], [240, 380], [110, 330], [370, 335]];
  centers.forEach(([cx, cy], i) => {
    const col = colors[i % colors.length];
    x.save();
    x.translate(cx, cy);
    x.rotate(((i * 47) % 50 - 25) * 0.012);
    x.fillStyle = col;
    x.strokeStyle = INK;
    x.lineWidth = 6;
    x.beginPath(); x.moveTo(-40, 0); x.lineTo(-70, -22); x.lineTo(-64, 22); x.closePath(); x.fill(); x.stroke();
    x.beginPath(); x.moveTo(40, 0); x.lineTo(70, -22); x.lineTo(64, 22); x.closePath(); x.fill(); x.stroke();
    x.beginPath(); x.roundRect(-48, -30, 96, 60, 26); x.fillStyle = col; x.fill(); x.stroke();
    x.save();
    x.beginPath(); x.roundRect(-48, -30, 96, 60, 26); x.clip();
    x.strokeStyle = 'rgba(255,249,235,0.88)';
    x.lineWidth = 10;
    for (let k = -50; k <= 50; k += 28) {
      x.beginPath(); x.moveTo(k - 18, -36); x.lineTo(k + 18, 36); x.stroke();
    }
    x.restore();
    x.restore();
  });
  const p = path.join(outDir, 'cluster.png');
  fs.writeFileSync(p, c.toBuffer('image/png'));
  return { cluster: p };
}

(async () => {
  const outDir = path.join(outRoot, family);
  let files;
  if (family === 'payung') files = await payung(outDir);
  else if (family === 'permen') files = await permen(outDir);
  else { console.error('ERROR FAMILY'); process.exit(1); }
  process.stdout.write(JSON.stringify({ family, dir: outDir, states: files }) + '\n');
})().catch((e) => {
  console.error('ERROR ' + (e.message || e));
  process.exit(1);
});
