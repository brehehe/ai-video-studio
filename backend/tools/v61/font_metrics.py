"""Pengukur lebar teks TTF sederhana (tanpa dependensi) untuk tata letak ASS V6.2."""
import struct
from pathlib import Path
from functools import lru_cache


class TTF:
    def __init__(self, path):
        with open(path, 'rb') as fh:
            self.data = fh.read()
        d = self.data
        num = struct.unpack('>H', d[4:6])[0]
        tables = {}
        for i in range(num):
            off = 12 + i * 16
            tag = d[off:off + 4].decode('latin1')
            toff, tlen = struct.unpack('>II', d[off + 8:off + 16])
            tables[tag] = (toff, tlen)
        self.tables = tables
        self.upem = struct.unpack('>H', d[tables['head'][0] + 18:tables['head'][0] + 20])[0]
        self.n_hmetrics = struct.unpack('>H', d[tables['hhea'][0] + 34:tables['hhea'][0] + 36])[0]
        self.hmtx = tables['hmtx'][0]
        self.cmap = self._find_cmap()

    def _find_cmap(self):
        d = self.data
        base = self.tables['cmap'][0]
        n = struct.unpack('>H', d[base + 2:base + 4])[0]
        best = None
        for i in range(n):
            pid, eid, off = struct.unpack('>HHI', d[base + 4 + i * 8:base + 12 + i * 8])
            sub = base + off
            fmt = struct.unpack('>H', d[sub:sub + 2])[0]
            if fmt == 4 and (pid == 3 and eid in (1, 0)) or (pid == 0 and eid >= 3):
                best = sub
                if pid == 3 and eid == 1:
                    break
            elif fmt == 4 and best is None:
                best = sub
        if best is None:
            raise ValueError('cmap format 4 tidak ditemukan')
        seg_x2 = struct.unpack('>H', d[best + 6:best + 8])[0]
        seg = seg_x2 // 2
        end_o = best + 14
        start_o = end_o + seg_x2 + 2
        delta_o = start_o + seg_x2
        range_o = delta_o + seg_x2
        ends = struct.unpack('>%dH' % seg, d[end_o:end_o + seg_x2])
        starts = struct.unpack('>%dH' % seg, d[start_o:start_o + seg_x2])
        deltas = struct.unpack('>%dh' % seg, d[delta_o:delta_o + seg_x2])
        ranges = struct.unpack('>%dH' % seg, d[range_o:range_o + seg_x2])
        return {'best': best, 'seg': seg, 'ends': ends, 'starts': starts, 'deltas': deltas,
                'ranges': ranges, 'range_o': range_o}

    def glyph(self, ch):
        cp = ord(ch)
        if cp > 0xFFFF:
            return 0
        c = self.cmap
        d = self.data
        for i in range(c['seg']):
            if c['ends'][i] >= cp:
                if c['starts'][i] > cp:
                    return 0
                if c['ranges'][i] == 0:
                    return (cp + c['deltas'][i]) & 0xFFFF
                addr = c['range_o'] + i * 2 + c['ranges'][i] + (cp - c['starts'][i]) * 2
                g = struct.unpack('>H', d[addr:addr + 2])[0]
                if g == 0:
                    return 0
                return (g + c['deltas'][i]) & 0xFFFF
        return 0

    def advance(self, glyph):
        idx = min(glyph, self.n_hmetrics - 1)
        return struct.unpack('>H', self.data[self.hmtx + idx * 4:self.hmtx + idx * 4 + 2])[0]

    def width(self, text, size):
        total = 0
        for ch in str(text):
            g = self.glyph(ch)
            if g == 0:
                # fallback lebar rata-rata
                total += self.advance(32) or self.upem * .5
            else:
                total += self.advance(g)
        return total / float(self.upem) * float(size)


FONT_FILES = {
    'Open Sans Extrabold': Path(__file__).resolve().parent.parent/'canvas/fonts/OpenSans-ExtraBold.ttf',
    'DejaVu Sans': '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
    'DejaVu Sans Condensed': '/usr/share/fonts/truetype/dejavu/DejaVuSansCondensed-Bold.ttf',
}


@lru_cache(maxsize=8)
def font(name='DejaVu Sans'):
    return TTF(FONT_FILES.get(name, FONT_FILES['DejaVu Sans']))


def text_width(text, size, name='DejaVu Sans'):
    return font(name).width(text, size)
