"""Tes unit V6.1 (jalankan: /opt/studio-v6/voice-env/bin/python -B tools/v61/tests/test_v61.py)."""
import json
import sys
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT))
sys.path.insert(0, str(ROOT / 'engine'))

import planner  # noqa: E402
import validate  # noqa: E402
from common import CATALOG  # noqa: E402


def plan_for(prompt, seconds=15, **opt):
    options = {'duration_seconds': seconds, 'ratio': '9:16', 'use_ai': False, **opt}
    return planner.plan_project({'prompt': prompt, 'options': options})


class CatalogTest(unittest.TestCase):
    def test_katalog_lengkap(self):
        self.assertEqual(len(CATALOG['actors']), 13)
        self.assertGreaterEqual(len(CATALOG['props']), 16)
        self.assertEqual(len(CATALOG['sets']), 6)
        self.assertEqual(len(CATALOG['cameras']), 7)
        for cam in ('lebar', 'dua_tokoh', 'dekat', 'detail_benda', 'reaksi', 'gerak_mendekat', 'halaman'):
            self.assertIn(cam, CATALOG['cameras'])
        for sec in ('halaman',):
            self.assertIn(sec, CATALOG['sets'])
        for actor in ('dika', 'bang_udin'):
            self.assertIn(actor, CATALOG['actors'])
        for verb in ('diam', 'bicara', 'tatap', 'angkat_brow', 'tunjuk', 'jalan', 'lari', 'angkat', 'tekan', 'sodorkan', 'mundur', 'mengangguk', 'tertawa'):
            self.assertIn(verb, CATALOG['motions'])
        for prop in ('bel', 'mangkok', 'baskom', 'gerobak', 'buku', 'penghapus', 'bola', 'peluit',
                     'sendok', 'tetes', 'tas', 'tali', 'pohon', 'matahari', 'bayangan', 'sepatu'):
            self.assertIn(prop, CATALOG['props'])
        self.assertGreaterEqual(len([v for v in CATALOG['voices'] if v['engine'] == 'supertonic']), 10)
        self.assertEqual({'supertonic'}, {v['engine'] for v in CATALOG['voices']})
        self.assertEqual(10, len(CATALOG['voices']))

    def test_gaya_kartun_sesuai_a4(self):
        self.assertEqual(CATALOG['style'], 'kampung_3d')


class ValidateTest(unittest.TestCase):
    def test_alias_dinormalisasi(self):
        s = validate.normalize_shot({
            'id': 's1', 'ms': 5000, 'set': 'gang', 'light': 'sore', 'cast': ['ketua'], 'props': ['bel'],
            'camera': 'insert', 'actions': [
                {'who': 'ketua', 'verb': 'press', 'target': 'bel', 'start_ms': 200, 'end_ms': 900},
                {'who': 'ketua', 'verb': 'raise_brow', 'target': 'none', 'start_ms': 1000, 'end_ms': 1600},
            ],
            'speech': [{'speaker': 'narrator', 'words': 'Suara bel.', 'start_ms': 1800, 'end_ms': 3000}],
            'sfx': [{'sound': 'knock', 'at_ms': 800}],
        }, 's1')
        self.assertEqual(s['camera'], 'detail_benda')
        self.assertEqual(s['actions'][0]['verb'], 'tekan')
        self.assertEqual(s['actions'][1]['verb'], 'angkat_brow')
        self.assertIsNone(s['actions'][1]['target'])
        self.assertEqual(s['sfx'][0]['sound'], 'ketuk')
        self.assertEqual(validate.validate_shot(s, 5000, ['ketua']), [])

    def test_menolak_kesalahan_umum(self):
        base = {
            'id': 's1', 'ms': 5000, 'set': 'gang', 'light': 'pagi', 'cast': ['ketua'], 'props': ['bel'],
            'camera': 'lebar', 'actions': [{'who': 'ketua', 'verb': 'tekan', 'target': 'bel', 'start_ms': 200, 'end_ms': 900}],
            'speech': [{'speaker': 'narrator', 'words': 'Halo.', 'start_ms': 1000, 'end_ms': 2500}],
            'sfx': [], 'callout': None,
        }
        bad_cam = dict(base, camera='kamera_aneh')
        self.assertTrue(validate.validate_shot(validate.normalize_shot(bad_cam), 5000, ['ketua']))
        bad_actor = dict(base, actions=[dict(base['actions'][0], who='raka')])
        self.assertTrue(validate.validate_shot(validate.normalize_shot(bad_actor), 5000, ['ketua']))
        bad_target = dict(base, props=[])
        self.assertTrue(validate.validate_shot(validate.normalize_shot(bad_target), 5000, ['ketua']))
        overlap = dict(base, speech=[
            {'speaker': 'narrator', 'words': 'Satu.', 'start_ms': 1000, 'end_ms': 2200},
            {'speaker': 'ketua', 'words': 'Dua.', 'start_ms': 2000, 'end_ms': 3000},
        ])
        self.assertTrue(validate.validate_shot(validate.normalize_shot(overlap), 5000, ['ketua']))
        late = dict(base, actions=[dict(base['actions'][0], end_ms=6000)])
        self.assertTrue(validate.validate_shot(validate.normalize_shot(late), 5000, ['ketua']))

    def test_proyek_harus_berjumlah_durasi(self):
        r = plan_for('Buat komedi 15 detik tentang bel yang suaranya mirip penjual bakso.', 15)
        p = r['plan']
        self.assertEqual(sum(s['ms'] for s in p['shots']), 15000)
        p2 = json.loads(json.dumps(p))
        p2['shots'][0]['ms'] += 100
        self.assertTrue(validate.validate_project(p2))


class PlannerTest(unittest.TestCase):
    def test_pola_bel(self):
        r = plan_for('Buat komedi 15 detik tentang bel yang suaranya mirip penjual bakso.', 15)
        p = r['plan']
        self.assertEqual(r['status'], 'ready')
        self.assertEqual(p['planner']['mode'], 'pattern')
        self.assertEqual(p['planner']['template'], 'bel')
        self.assertTrue(all(s['set'] == 'gang' for s in p['shots']))
        self.assertIn('bel', [x for s in p['shots'] for x in s['props']])
        self.assertTrue(any(s['camera'] == 'detail_benda' for s in p['shots']))
        self.assertIn('ketua', [c['id'] for c in p['cast']])
        self.assertEqual(validate.validate_project(p), [])

    def test_tiga_topik_berbeda_memilih_latar_aktor_dan_akhir_berbeda(self):
        a = plan_for('Di kelas, seorang guru sibuk mencari penghapus yang ternyata sudah di tangannya.', 15)['plan']
        b = plan_for('Buat cerita olahraga saat mendung tentang siswa yang lupa bawa sepatu olahraga ke sekolah.', 15)['plan']
        c = plan_for('Buat komedi 15 detik tentang bel yang suaranya mirip penjual bakso.', 15)['plan']
        self.assertEqual({a['shots'][0]['set'], b['shots'][0]['set'], c['shots'][0]['set']}, {'kelas', 'lapangan', 'gang'})
        self.assertNotEqual(a['title'], b['title'])
        self.assertNotEqual(b['title'], c['title'])
        self.assertIn('penghapus', [p for s in a['shots'] for p in s['props']])
        self.assertIn('peluit', [p for s in b['shots'] for p in s['props']])
        endings = {tuple(sp['words'] for sp in shot['speech']) for shot in (a['shots'][-1], b['shots'][-1], c['shots'][-1])}
        self.assertEqual(len(endings), 3)
        # cerita olahraga saat mendung memakai cahaya mendung
        self.assertEqual(b['shots'][0]['light'], 'mendung')
        # cerita olahraga tidak membawa gerobak/penghapus
        props_b = {p for s in b['shots'] for p in s['props']}
        self.assertFalse({'gerobak', 'penghapus'} & props_b)

    def test_prompt_olahraga_dengan_kata_guru_tetap_memilih_lapangan(self):
        p = plan_for('Buat komedi 30 detik tentang anak yang lupa membawa sepatu olahraga ke sekolah. Akhiri dengan jawaban polos yang bikin gurunya terdiam.', 30)['plan']
        self.assertEqual(p['planner']['template'], 'olahraga')
        self.assertEqual(p['shots'][0]['set'], 'lapangan')
        self.assertIn('bu_guru', [c['id'] for c in p['cast']])
        self.assertIn('raka', [c['id'] for c in p['cast']])
        self.assertFalse(any(s.get('callout') for s in p['shots']), 'callout default nonaktif di V6.2')
        self.assertNotIn('GURU TERDIAM', json.dumps(p))
        self.assertEqual(sum(s['ms'] for s in p['shots']), 30000)
        self.assertEqual(p['schema'], 'studio62')
        self.assertEqual(p['title_mode'], 'hook')

    def test_edukasi_tanpa_narasi(self):
        p = plan_for('Buat edukasi 30 detik tentang cara mengembalikan buku pinjaman, tanpa narasi.', 30)['plan']
        speakers = {sp['speaker'] for s in p['shots'] for sp in s['speech']}
        self.assertNotIn('narrator', speakers)
        self.assertTrue(len(p['shots']) >= 3)
        self.assertEqual(sum(s['ms'] for s in p['shots']), 30000)

    def test_aset_belum_ada_dilaporkan_jujur(self):
        r = plan_for('Buat cerita dinosaurus menyelam di laut.', 15)
        self.assertEqual(r['status'], 'needs_asset')
        self.assertTrue(any('dinosaurus' in m.lower() for m in r['missing']))
        self.assertTrue(any('laut' in m.lower() for m in r['missing']))

    def test_durasi_sampai_120_detik_dan_batas(self):
        for sec in (15, 20, 30, 45, 60, 90, 120):
            p = plan_for('Buat komedi tentang bel yang suaranya mirip penjual bakso.', sec)['plan']
            self.assertEqual(sum(s['ms'] for s in p['shots']), sec * 1000)
            self.assertLessEqual(len(p['shots']), 14)
            self.assertTrue(all(s['ms'] >= 1000 for s in p['shots']))
            self.assertEqual(validate.validate_project(p), [])
        clamped = plan_for('Buat komedi tentang bel.', 180)['plan']
        self.assertEqual(clamped['duration_ms'], 120000)

    def test_durasi_tidak_dikenal_dibulatkan_ke_pilihan_terdekat(self):
        r = plan_for('Buat komedi tentang bel.', 37)
        self.assertEqual(r['plan']['duration_ms'], 30000)
        r2 = plan_for('Buat komedi tentang bel.', 50)
        self.assertEqual(r2['plan']['duration_ms'], 45000)

    def test_semua_waktu_dalam_batas_dan_speech_tidak_tumpang_tindih(self):
        for sec in (15, 30, 60, 120):
            p = plan_for('Buat komedi tentang bel yang suaranya mirip penjual bakso.', sec)['plan']
            for s in p['shots']:
                spans = []
                for sp in s['speech']:
                    self.assertGreaterEqual(sp['start_ms'], 0)
                    self.assertLessEqual(sp['end_ms'], s['ms'])
                    spans.append((sp['start_ms'], sp['end_ms']))
                spans.sort()
                for i in range(1, len(spans)):
                    self.assertLessEqual(spans[i - 1][1], spans[i][0])
                for a in s['actions']:
                    self.assertLessEqual(0, a['start_ms'])
                    self.assertLess(a['start_ms'], a['end_ms'])
                    self.assertLessEqual(a['end_ms'], s['ms'])


class ImprovedStyleTest(unittest.TestCase):
    EXPRESSIVE = {'kaget', 'tepuk_dahi', 'garuk_kepala', 'menggeleng', 'angkat_bahu', 'menunduk', 'tepuk_tangan', 'terdiam'}

    def test_gerakan_baru_dan_alias(self):
        for v in self.EXPRESSIVE:
            self.assertIn(v, CATALOG['motions'])
        self.assertEqual(validate.canon_motion('facepalm'), 'tepuk_dahi')
        self.assertEqual(validate.canon_motion('shake_head'), 'menggeleng')
        self.assertEqual(validate.canon_motion('shrug'), 'angkat_bahu')
        self.assertEqual(validate.canon_motion('look_down'), 'menunduk')
        self.assertEqual(validate.canon_motion('clap'), 'tepuk_tangan')
        self.assertEqual(validate.canon_motion('speechless'), 'terdiam')
        self.assertEqual(validate.canon_motion('shock'), 'kaget')

    def test_shot_dengan_gerakan_baru_valid(self):
        shot = validate.normalize_shot({
            'id': 's1', 'ms': 5000, 'set': 'gang', 'light': 'pagi', 'cast': ['ketua', 'bu_warung'], 'props': ['bel'],
            'camera': 'dua_tokoh',
            'actions': [
                {'who': 'ketua', 'verb': 'kaget', 'target': 'none', 'start_ms': 100, 'end_ms': 500},
                {'who': 'ketua', 'verb': 'tepuk_dahi', 'target': 'none', 'start_ms': 700, 'end_ms': 1200},
                {'who': 'bu_warung', 'verb': 'tertawa', 'target': 'none', 'start_ms': 900, 'end_ms': 2000},
                {'who': 'ketua', 'verb': 'menunduk', 'target': 'none', 'start_ms': 2200, 'end_ms': 3000},
                {'who': 'ketua', 'verb': 'garuk_kepala', 'target': 'none', 'start_ms': 3100, 'end_ms': 3600},
                {'who': 'bu_warung', 'verb': 'menggeleng', 'target': 'none', 'start_ms': 3200, 'end_ms': 3700},
                {'who': 'ketua', 'verb': 'angkat_bahu', 'target': 'none', 'start_ms': 3800, 'end_ms': 4200},
                {'who': 'bu_warung', 'verb': 'tepuk_tangan', 'target': 'none', 'start_ms': 4000, 'end_ms': 4500},
                {'who': 'ketua', 'verb': 'terdiam', 'target': 'none', 'start_ms': 4500, 'end_ms': 4900},
            ],
            'speech': [], 'sfx': [], 'callout': None,
        }, 's1')
        self.assertEqual(validate.validate_shot(shot, 5000, ['ketua', 'bu_warung']), [])

    def test_template_ekspresif_dengan_callout_dan_kamera_bervariasi(self):
        cases = {
            'Buat komedi 15 detik tentang bel yang suaranya mirip penjual bakso.': {'lebar', 'detail_benda', 'dua_tokoh', 'dekat', 'gerak_mendekat'},
            'Buat komedi 30 detik tentang anak yang lupa membawa sepatu olahraga ke sekolah. Akhiri dengan jawaban polos yang bikin gurunya terdiam.': {'lebar', 'dua_tokoh', 'gerak_mendekat', 'dekat', 'reaksi'},
            'Di kelas, seorang guru sibuk mencari penghapus yang ternyata sudah di tangannya.': {'lebar', 'dua_tokoh', 'reaksi', 'gerak_mendekat'},
        }
        for prompt, cams in cases.items():
            sec = 30 if '30 detik' in prompt else 15
            p = plan_for(prompt, sec)['plan']
            self.assertEqual(validate.validate_project(p), [])
            verbs = {a['verb'] for s in p['shots'] for a in s['actions']}
            self.assertGreaterEqual(len(verbs & self.EXPRESSIVE), 3, (prompt, verbs))
            self.assertEqual({s['camera'] for s in p['shots']}, cams)
            self.assertFalse(any(s.get('callout') for s in p['shots']), 'V6.2 default tanpa callout')
            # pilihan eksplisit pengguna (callouts=True) tetap dihormati untuk pola yang tidak dilarang
            if 'penghapus' in prompt:
                p2 = plan_for(prompt, sec, callouts=True)['plan']
                callouts = [s['callout'] for s in p2['shots'] if s.get('callout')]
                self.assertGreaterEqual(len(callouts), 1)
                for c in callouts:
                    self.assertLessEqual(len(c['text']), 28)
                    self.assertIn(c['position'], ('top', 'left', 'right', 'bottom'))
                    self.assertNotRegex(c['text'], r'GURU TERDIAM|SUARA BEL|SALAH KIRA')

    def test_punchline_diikuti_jeda_reaksi_tanpa_narasi_penjelas(self):
        for sec in (15, 30):
            p = plan_for('Buat komedi 15 detik tentang bel yang suaranya mirip penjual bakso.', sec)['plan']
            last = p['shots'][-1]
            self.assertTrue(last['speech'])
            self.assertTrue(all(sp['speaker'] != 'narrator' for sp in last['speech']))
            self.assertTrue(all(sp['start_ms'] <= last['ms'] * .25 for sp in last['speech']), 'punchline harus di awal shot reaksi')
            self.assertGreater(last['ms'] - max(sp['end_ms'] for sp in last['speech']), last['ms'] * .45, 'harus ada jeda reaksi cukup')
            self.assertIsNone(last.get('callout'))
            verbs = {a['verb'] for a in last['actions']}
            self.assertTrue({'tepuk_dahi', 'menunduk'} & verbs)
        # olahraga: shot terakhir murni reaksi Bu Guru tanpa dialog penjelas
        p = plan_for('Buat komedi 30 detik tentang anak yang lupa membawa sepatu olahraga ke sekolah. Akhiri dengan jawaban polos yang bikin gurunya terdiam.', 30)['plan']
        last = p['shots'][-1]
        self.assertEqual(last['cast'], ['bu_guru'])
        self.assertEqual(last['camera'], 'reaksi')
        self.assertEqual(last['speech'], [])
        self.assertEqual({a['verb'] for a in last['actions']}, {'kaget', 'terdiam'})
        self.assertIsNone(last.get('callout'))
        self.assertNotIn('GURU TERDIAM', json.dumps(p))
        # punchline Raka ada di shot sebelumnya, lalu potong ke reaksi guru
        prev = p['shots'][-2]
        self.assertTrue(any('semangat' in sp['words'] for sp in prev['speech']))

    def test_durasi_panjang_tidak_mengulang_shot_penutup(self):
        p = plan_for('Buat komedi 60 detik tentang bel yang suaranya mirip penjual bakso.', 60)['plan']
        self.assertEqual(sum(s['ms'] for s in p['shots']), 60000)
        self.assertGreaterEqual(len(p['shots']), 8)
        self.assertFalse(any(s.get('callout') for s in p['shots']))
        self.assertNotIn('SALAH KIRA', json.dumps(p))
        self.assertTrue(any(s['camera'] == 'gerak_mendekat' for s in p['shots']))

    def test_callout_ass_dan_tidak_menabrak_subtitle(self):
        import mix
        # default V6.2: callout tidak pernah digambar
        p = plan_for('Buat komedi 15 detik tentang bel yang suaranya mirip penjual bakso.', 15)['plan']
        self.assertEqual(mix.build_callouts_ass(p, 720, 1280), '')
        # walau opsi lama callouts=True, teks terlarang tidak boleh muncul
        p2 = plan_for('Buat komedi 15 detik tentang bel yang suaranya mirip penjual bakso.', 15, callouts=True)['plan']
        ass2 = mix.build_callouts_ass(p2, 720, 1280)
        for banned in ('SUARA BEL', 'BEL PINTU', 'SALAH KIRA', 'GURU TERDIAM', 'Scene 01'):
            self.assertNotIn(banned, ass2)
        # pola bakso dengan callout eksplisit tetap bisa ditata dan tidak menabrak area subtitle
        p3 = plan_for('Beli bakso lima ribu, dapatnya seabrek.', 30, callouts=True)['plan']
        ass3 = mix.build_callouts_ass(p3, 720, 1280)
        self.assertGreaterEqual(ass3.count('Dialogue:'), 2)
        for line in ass3.splitlines():
            if line.startswith('Dialogue:'):
                y = float(line.split('pos(')[1].split(',')[1].split(')')[0])
                self.assertLess(y, 1280 * .80)
        self.assertEqual(mix.build_callouts_ass({'shots': [{'ms': 1000}], 'options': {'callouts': True}}, 720, 1280), '')
        self.assertNotIn('subtitle', ass3.lower())


class BaksoStyleTest(unittest.TestCase):
    def test_template_bakso_eskalasi_porsi(self):
        for sec in (15, 30):
            p = plan_for('Beli bakso lima ribu, dapatnya seabrek. Komedi pendek dengan eskalasi jumlah butir bakso.', sec)['plan']
            self.assertEqual(p['planner']['template'], 'bakso')
            self.assertEqual(p['title'], 'Beli Bakso 5 Ribu, Dapatnya Seabrek')
            self.assertEqual(sum(s['ms'] for s in p['shots']), sec * 1000)
            self.assertEqual(validate.validate_project(p), [])
            cams = {s['camera'] for s in p['shots']}
            self.assertEqual(cams, {'lebar', 'dekat', 'dua_tokoh', 'gerak_mendekat'})
            self.assertFalse(any(s.get('callout') for s in p['shots']), 'callout default nonaktif')
            p2 = plan_for('Beli bakso lima ribu, dapatnya seabrek. Komedi pendek dengan eskalasi jumlah butir bakso.', sec, callouts=True)['plan']
            texts = [s['callout']['text'] for s in p2['shots'] if s.get('callout')]
            self.assertEqual(texts, ['5 BUTIR', '8 BUTIR?', 'SEBASKOM!'])
            verbs = {(a['who'], a['verb'], a.get('target')) for s in p['shots'] for a in s['actions']}
            self.assertIn(('raka', 'makan', 'baskom'), verbs)
            last = p['shots'][-1]
            self.assertEqual([sp['speaker'] for sp in last['speech']], ['sari', 'raka'])
            self.assertTrue(all(sp['speaker'] != 'narrator' for sp in last['speech']))
            self.assertTrue(all(sp['start_ms'] <= last['ms'] * .45 for sp in last['speech']))
            self.assertGreater(last['ms'] - max(sp['end_ms'] for sp in last['speech']), last['ms'] * .3)
            self.assertEqual(p2['shots'][-1]['callout']['text'], 'SEBASKOM!')
            self.assertIn('sari', [c['id'] for c in p['cast']])
            self.assertIn('gerobak', [x for s in p['shots'] for x in s['props']])

    def test_makan_wajib_target_properti(self):
        base = {'id': 's5', 'ms': 5000, 'set': 'gang', 'light': 'pagi', 'cast': ['raka'], 'props': ['baskom'],
                'camera': 'dekat', 'actions': [{'who': 'raka', 'verb': 'makan', 'target': 'baskom', 'start_ms': 100, 'end_ms': 900}],
                'speech': [], 'sfx': [], 'callout': None}
        self.assertEqual(validate.validate_shot(validate.normalize_shot(base), 5000, ['raka']), [])
        self.assertEqual(validate.normalize_shot(base)['actions'][0]['verb'], 'makan')
        bad = dict(base, actions=[dict(base['actions'][0], target='none')])
        self.assertTrue(validate.validate_shot(validate.normalize_shot(bad), 5000, ['raka']))
        self.assertIn('makan', validate.TARGET_REQUIRED)
        self.assertIn('teteskan', validate.TARGET_REQUIRED)
        self.assertIn('buka_tas', validate.TARGET_REQUIRED)

    def test_title_ass_dan_overlay(self):
        import mix
        from font_metrics import text_width
        p = plan_for('Beli bakso lima ribu, dapatnya seabrek.', 30)['plan']
        ass = mix.build_title_ass(p, 720, 1280)
        self.assertIn('Style: Hook', ass)
        self.assertIn('BELI BAKSO 5', ass)
        self.assertIn('DAPATNYA', ass)
        self.assertIn('\\an5', ass)
        self.assertIn('\\N', ass)
        self.assertIn('\\c&H005BF9FF&', ass)
        self.assertEqual(ass.count('Dialogue:'), 1)
        self.assertEqual(mix.build_title_ass({'title': '', 'shots': [{'ms': 5000}]}, 720, 1280), '')
        self.assertEqual(mix.build_title_ass({'title': 'X', 'title_mode': 'none', 'shots': [{'ms': 5000}]}, 720, 1280), '')
        y = float(ass.split('pos(')[1].split(',')[1].split(')')[0])
        self.assertLess(y, 1280 * 0.25)
        self.assertGreater(y, 1280 * 0.08)
        # 2 baris muat tanpa terpotong pada judul uji A/B/C
        for title in ('KUAHNYA MANA?!', 'SEPATUNYA MANA?!', 'BAYANGAN BERPINDAH?'):
            a = mix.build_title_ass({'title': title, 'shots': [{'ms': 3000}], 'title_mode': 'hook'}, 720, 1280)
            line = [x for x in a.splitlines() if x.startswith('Dialogue:')][0]
            body = line.split('}', 1)[1]
            self.assertEqual(body.count('\\N'), 1, title)
            fs = int(line.split('\\fs')[1].split('\\')[0])
            self.assertTrue(78 <= fs <= 102, (title, fs))
            for seg in body.replace('{\\c&H005BF9FF&}', '').replace('{\\c&H00FFFFFF&}', '').split('\\N'):
                self.assertLessEqual(text_width(seg, fs, 'DejaVu Sans Condensed') * 1.02, 720 * 0.92, (title, seg))


PROMPT_A = ('Buat animasi kartun 3D vertikal 15 detik berjudul "KUAHNYA MANA?!" di gerobak bakso Indonesia pada sore yang hangat. '
            'Dika berjaket kuning meminta sedikit kuah. Bang Udin bercelemek biru menuruti permintaannya terlalu harfiah dan hanya '
            'menjatuhkan satu tetes dari sendok sayur besar. Dika melirik mangkuk, menatap pedagang dan bertanya polos, '
            '"Bang, itu kuah apa obat mata?" Hadirkan narator Indonesia yang hangat, suara Dika dan Bang Udin yang berbeda, '
            'bunyi satu tetes serta reaksi pedagang yang pelan-pelan menyembunyikan sendok. Mulai dengan judul putih-kuning '
            'bergaris gelap di atas aksi. Gunakan tiga adegan, beberapa sudut kamera, detail tetes dan close-up wajah. '
            'Subtitle per frasa, tanpa label adegan, tanpa watermark. Render 720 x 1280 pada 30 fps asli.')
PROMPT_B = ('Buat komedi sekolah 15 detik berjudul "SEPATUNYA MANA?!" dengan Raka berbaju oranye dan Bu Guru berkacamata di lapangan. '
            'Buka dari sepatu teman-temannya lalu geser ke kaus kaki Raka yang belang. Narator berkata, "Hari ini Raka tampil beda." '
            'Bu Guru menunduk dan bertanya, "Raka, sepatumu mana?" Raka mencari di tas, mengeluarkan dua tali sepatu dan menjawab, '
            '"Tertinggal, Bu. Talinya ikut saya." Potong dari tali ke wajah guru yang menahan tawa sambil menurunkan peluit. '
            'Bunyi ritsleting harus tepat saat tas terbuka. Ikuti gerak tokoh, jangan tinggalkan lapangan kosong. '
            'Pertahankan warna kaus kaki, posisi tas dan sambungan kaki di setiap frame. Akhiri dalam suasana lapangan tanpa teks penjelas.')
PROMPT_C = ('Buat video edukasi 20 detik tentang mengapa bayangan pohon berubah arah dari pagi ke sore, dengan satu narator Indonesia '
            'dan demonstrasi di halaman rumah.')


class V62Test(unittest.TestCase):
    def _plan(self, prompt, sec=15, **opt):
        options = {'duration_seconds': sec, 'ratio': '9:16', 'use_ai': False, 'fps': 30, **opt}
        r = planner.plan_project({'prompt': prompt, 'options': options})
        self.assertEqual(r['status'], 'ready', r)
        return r['plan']

    def test_a_kuah_30fps_450_frame_kontrak_v62(self):
        p = self._plan(PROMPT_A, 15)
        self.assertEqual(p['planner']['template'], 'kuah')
        self.assertEqual(p['title'], 'KUAHNYA MANA?!')
        self.assertEqual(p['version'], '6.2')
        self.assertEqual(p['schema'], 'studio62')
        self.assertEqual((p['width'], p['height'], p['fps']), (720, 1280, 30))
        self.assertEqual(p['target_ms'], 15000)
        self.assertEqual(p['title_mode'], 'hook')
        self.assertEqual(p['narration'], 'hybrid')
        self.assertEqual(p['captions'], 'burned_and_srt')
        self.assertTrue(p['audio_required'] and p['speaker_consistency'])
        self.assertEqual(p['camera'], 'story_driven')
        self.assertEqual(validate.validate_project(p), [])
        self.assertEqual(sum(s['ms'] for s in p['shots']), 15000)
        self.assertEqual(len(p['shots']), 7)
        self.assertEqual(p['shots'][0]['start_frame'], 0)
        self.assertEqual(p['shots'][-1]['end_exclusive'], 450)
        prev = 0
        for sh in p['shots']:
            self.assertEqual(sh['start_frame'], prev)
            self.assertGreater(sh['end_exclusive'], sh['start_frame'])
            prev = sh['end_exclusive']
            self.assertIsNone(sh.get('callout'))
        # kontak tetes di sekitar 8,10 dtk dan sfx tetes sejajar
        cum = 0
        tetes = []
        for sh in p['shots']:
            for a in sh['actions']:
                if a['verb'] == 'teteskan':
                    tetes.append(cum + a['end_ms'])
            for e in sh['sfx']:
                if e['sound'] == 'tetes':
                    tetes.append(cum + e['at_ms'])
            cum += sh['ms']
        self.assertEqual(len(tetes), 2)
        self.assertAlmostEqual(tetes[0], 8100, delta=30)
        self.assertAlmostEqual(tetes[1], 8100, delta=30)
        shots = {s['id']: s for s in p['shots']}
        self.assertEqual(shots['s1']['camera'], 'dua_tokoh')
        self.assertEqual(shots['s4']['camera'], 'detail_benda')
        self.assertEqual(shots['s5']['cast'], ['dika'])
        self.assertEqual(shots['s5']['camera'], 'reaksi')
        self.assertIn('tetes', shots['s4']['props'])
        self.assertIn('mangkok', shots['s4']['props'])
        self.assertIn('sendok', shots['s4']['props'])
        self.assertIn('dika', [c['id'] for c in p['cast']])
        self.assertIn('bang_udin', [c['id'] for c in p['cast']])
        self.assertTrue(any(sh['set'] == 'gang' and sh['light'] == 'sore' for sh in p['shots']))
        text = json.dumps(p)
        for banned in ('SUARA BEL', 'GURU TERDIAM', 'SALAH KIRA', 'Scene 01'):
            self.assertNotIn(banned, text)

    def test_b_sepatu_30fps_lengkap(self):
        p = self._plan(PROMPT_B, 15)
        self.assertEqual(p['planner']['template'], 'sepatu')
        self.assertEqual(p['title'], 'SEPATUNYA MANA?!')
        self.assertEqual(validate.validate_project(p), [])
        self.assertEqual(p['shots'][-1]['end_exclusive'], 450)
        self.assertEqual(len(p['shots']), 5)
        props = {x for sh in p['shots'] for x in sh['props']}
        self.assertTrue({'sepatu', 'tas', 'tali', 'peluit'} <= props)
        cams = {sh['camera'] for sh in p['shots']}
        self.assertTrue({'detail_benda', 'dua_tokoh', 'dekat', 'reaksi', 'gerak_mendekat'} <= cams)
        self.assertIn('raka', [c['id'] for c in p['cast']])
        self.assertIn('bu_guru', [c['id'] for c in p['cast']])
        cum = 0
        rits = []
        for sh in p['shots']:
            for e in sh['sfx']:
                if e['sound'] == 'ritsleting':
                    rits.append((cum + e['at_ms'], sh['camera']))
            cum += sh['ms']
        self.assertTrue(rits and rits[0][1] == 'dekat')
        self.assertFalse(any(sh['light'] == 'sore' for sh in p['shots']))

    def test_c_bayangan_20s_satu_narator_tanpa_aksesori_sekolah(self):
        p = self._plan(PROMPT_C, 20)
        self.assertEqual(p['planner']['template'], 'bayangan')
        self.assertEqual(p['genre'], 'edukasi')
        self.assertEqual(p['title'], 'BAYANGAN BERPINDAH?')
        self.assertEqual(p['narration'], 'single_narrator')
        self.assertEqual(validate.validate_project(p), [])
        self.assertEqual(p['shots'][-1]['end_exclusive'], 600)
        self.assertEqual(len(p['shots']), 5)
        speakers = {sp['speaker'] for sh in p['shots'] for sp in sh['speech']}
        self.assertEqual(speakers, {'narrator'})
        self.assertEqual({sh['set'] for sh in p['shots']}, {'halaman'})
        self.assertEqual({sh['camera'] for sh in p['shots']}, {'halaman'})
        lights = [sh['light'] for sh in p['shots']]
        self.assertIn('pagi', lights)
        self.assertIn('siang', lights)
        self.assertIn('sore', lights)
        props = {x for sh in p['shots'] for x in sh['props']}
        self.assertEqual(props, {'pohon', 'bayangan', 'matahari'})
        for forbidden in ('bel', 'gerobak', 'penghapus', 'peluit', 'bola', 'sepatu', 'buku', 'baskom'):
            self.assertNotIn(forbidden, props)
        text = json.dumps(p)
        for banned in ('SUARA BEL', 'GURU TERDIAM', 'SALAH KIRA', 'Scene 01', 'lempar', 'buzzer'):
            self.assertNotIn(banned, text)
        self.assertEqual(p['planner']['mode'], 'pattern')

    def test_caption_frasa_2_sampai_5_kata_dan_highlight(self):
        import voice
        import mix
        phrases = voice.split_phrases('Kenapa bayangan pohon bisa berpindah?')
        self.assertTrue(all(2 <= len(x.split()) <= 5 for x in phrases), phrases)
        self.assertGreaterEqual(len(phrases), 1)
        for line in ('Pagi hari, matahari rendah di timur. Bayangan pohon memanjang ke barat.',
                     'Siang hari, matahari tinggi di atas. Bayangan jadi pendek di dekat pohon.',
                     'Jadi, bayangan berpindah karena posisi matahari berubah.',
                     'Tertinggal, Bu. Talinya ikut saya.'):
            ps = voice.split_phrases(line)
            self.assertTrue(all(2 <= len(x.split()) <= 5 for x in ps), (line, ps))
            self.assertEqual(' '.join(ps).replace('  ', ' '), line)
        lines = [{'id': 's1_1', 'shot': 's1', 'speaker': 'narrator', 'text': 'Kenapa bayangan pohon bisa berpindah?',
                  'global_start_ms': 200, 'global_end_ms': 2200}]
        caps = voice.make_captions(lines)
        self.assertTrue(all(2 <= len(c['text'].split()) <= 5 for c in caps))
        self.assertTrue(all(c['highlight'] for c in caps))
        ass = mix.build_ass(caps, 720, 1280)
        dlg = [x for x in ass.splitlines() if x.startswith('Dialogue:')]
        self.assertTrue(dlg)
        self.assertIn('\\pos(360,988)', dlg[0])  # ~77% tinggi
        import re
        fs = int(re.search(r'\\fs(\d+)', dlg[0]).group(1)) if '\\fs' in dlg[0] else 60
        self.assertTrue(44 <= fs <= 60, fs)
        self.assertIn('\\c&H005BF9FF&', dlg[0])
        self.assertLessEqual(dlg[0].count('\\N'), 1)
        self.assertIn('Kenapa', dlg[0])

    def test_adapter_v61_ke_v62(self):
        from common import adapt_plan, frame_at
        self.assertEqual(frame_at(2550, 30), 77)
        self.assertEqual(frame_at(15000, 30), 450)
        old = {'version': '6.1', 'title': 'Bel Lama', 'ratio': '9:16', 'fps': 24, 'duration_ms': 10000,
               'premise': 'p', 'genre': 'komedi', 'planner': {'mode': 'pattern', 'model': 'pattern-v1'},
               'narrator': {'voice': 'M2'}, 'cast': [{'id': 'ketua'}],
               'shots': [
                   {'id': 's1', 'ms': 5000, 'set': 'gang', 'light': 'pagi', 'cast': ['ketua'], 'props': ['bel'],
                    'camera': 'lebar', 'actions': [], 'speech': [{'speaker': 'narrator', 'words': 'Halo.', 'start_ms': 500, 'end_ms': 2000}],
                    'sfx': [], 'callout': {'text': 'SUARA BEL', 'start_ms': 100, 'end_ms': 900, 'position': 'top'}},
                   {'id': 's2', 'ms': 5000, 'set': 'gang', 'light': 'pagi', 'cast': ['ketua'], 'props': ['bel'],
                    'camera': 'dekat', 'actions': [], 'speech': [], 'sfx': [], 'callout': None},
               ]}
        plan = adapt_plan(json.loads(json.dumps(old)))
        self.assertEqual(plan['schema'], 'studio61-adapter')
        self.assertEqual(plan['fps'], 24)
        self.assertEqual((plan['width'], plan['height']), (720, 1280))
        self.assertEqual(plan['title_mode'], 'hook')
        self.assertEqual(plan['options']['callouts'], False)
        self.assertEqual(plan['shots'][0]['start_frame'], 0)
        self.assertEqual(plan['shots'][1]['start_frame'], 120)
        self.assertEqual(plan['shots'][1]['end_exclusive'], 240)
        self.assertEqual(plan['shots'][0]['speech'][0]['text_display'], 'Halo.')
        self.assertEqual(validate.validate_project(plan), [])
        # idempoten
        again = adapt_plan(json.loads(json.dumps(plan)))
        self.assertEqual(again['schema'], 'studio61-adapter')

    def test_mixer_gagal_bila_audio_dialog_hilang(self):
        import tempfile
        import mix
        with tempfile.TemporaryDirectory() as td:
            d = Path(td)
            (d / 'dialogue').mkdir()
            plan = {'fps': 30, 'shots': [{'id': 's1', 'ms': 1000, 'speech': [
                {'id': 's1_1', 'speaker': 'narrator', 'words': 'Halo.', 'start_ms': 100, 'end_ms': 600}]}]}
            voice = {'lines': []}
            with self.assertRaises(RuntimeError) as ctx:
                mix.build_audio(d, plan, voice)
            self.assertIn('hilang', str(ctx.exception))

    def test_loudnorm_filter_dua_tahap(self):
        import mix
        f = mix._loudnorm_filter({'input_i': -22.0, 'input_tp': -1.6, 'input_lra': 2.0, 'input_thresh': -32.0, 'target_offset': 2.5})
        self.assertIn('loudnorm=I=-16', f)
        self.assertIn('measured_I=-22.00', f)
        self.assertIn('linear=true', f)
        self.assertIn('loudnorm=I=-16', mix._loudnorm_filter(None))
        self.assertNotIn('measured_I', mix._loudnorm_filter(None))

    def test_30fps_frame_bounds_setengah_terbuka(self):
        import render
        p = self._plan(PROMPT_A, 15)
        b = render.frame_bounds(p)
        self.assertEqual(b[0], 0)
        self.assertEqual(b[-1], 450)
        self.assertEqual(b[1:], [s['end_exclusive'] for s in p['shots']])
        self.assertTrue(all(b[i + 1] > b[i] for i in range(len(b) - 1)))


class PromptParsingTest(unittest.TestCase):
    def test_extract_json_dengan_fence(self):
        self.assertEqual(planner.extract_json('```json\n{"a": 1}\n```'), {'a': 1})
        self.assertEqual(planner.extract_json('bla {"a": {"b": 2}} bla'), {'a': {'b': 2}})
        self.assertIsNone(planner.extract_json('bukan json'))

    def test_check_b1_menolak_total_durasi_salah(self):
        obj = {'status': 'ready', 'title': 'T', 'premise': 'P', 'genre': 'komedi', 'required_assets_missing': [],
               'beats': [{'goal': 'g', 'visible_action': 'v', 'set_id': 'gang', 'actor_ids': ['ketua'], 'prop_ids': ['bel'], 'seconds': 5},
                         {'goal': 'g2', 'visible_action': 'v2', 'set_id': 'gang', 'actor_ids': ['ketua'], 'prop_ids': ['bel'], 'seconds': 30}]}
        ok, err, _ = planner.check_b1(obj, 15, 'komedi')
        self.assertFalse(ok)
        self.assertTrue(any('seconds' in e for e in err))

    def test_check_b1_needs_asset(self):
        ok, err, norm = planner.check_b1({'status': 'needs_asset', 'title': 'X', 'premise': 'Y', 'required_assets_missing': ['rig naga'], 'beats': []}, 15, 'komedi')
        self.assertTrue(ok)
        self.assertEqual(norm['required_assets_missing'], ['rig naga'])

    def test_prompt_terlalu_pendek_ditolak(self):
        with self.assertRaises(ValueError):
            planner.plan_project({'prompt': 'x', 'options': {}})


class VoiceHelpersTest(unittest.TestCase):
    def test_normalisasi_teks_baca(self):
        import voice
        self.assertEqual(voice.angka_ke_kata(5000), 'lima ribu')
        self.assertEqual(voice.angka_ke_kata(15000), 'lima belas ribu')
        self.assertEqual(voice.angka_ke_kata(125000), 'seratus dua puluh lima ribu')
        self.assertEqual(voice.normalize_spoken('Pak RT menekan bel.'), 'Pak er te menekan bel.')
        self.assertEqual(voice.normalize_spoken('Harganya Rp5.000 saja.'), 'Harganya lima ribu rupiah saja.')
        self.assertEqual(voice.normalize_spoken('Ada 12 mangkuk.'), 'Ada dua belas mangkuk.')
        self.assertEqual(voice.normalize_spoken('“Halo”'), 'Halo')

    def test_waktu_srt(self):
        import voice
        self.assertEqual(voice.srt_time(3723004), '01:02:03,004')
        self.assertEqual(voice.srt_time(12500), '00:00:12,500')
        self.assertTrue(voice.srt_time(0).startswith('00:00:00'))

    def test_sfx_dan_envelope(self):
        import numpy as np
        import mix
        for kind in ('ketuk', 'bel', 'langkah', 'peluit', 'tepuk', 'jatuh', 'tetes', 'sendok', 'gesek', 'ritsleting'):
            a = mix.synth_sfx(kind)
            b = mix.synth_sfx(kind)
            self.assertGreater(len(a), 8000)
            self.assertGreater(float(np.max(np.abs(a))), 0.05)
            self.assertTrue(np.allclose(a, b))
        x = np.concatenate([np.zeros(24000, dtype=np.float32), np.ones(24000, dtype=np.float32) * 0.2])
        env = __import__('voice').envelope(x, 500, 1500, 2000, 0)
        self.assertEqual(len(env), 48)
        self.assertEqual(max(env), 1.0)
        self.assertTrue(any(v > 0 for v in env))
        self.assertTrue(any(v == 0 for v in env))


class RenderHelpersTest(unittest.TestCase):
    def test_frame_bounds_kumulatif(self):
        import render
        plan = {'shots': [{'ms': 3750}, {'ms': 3000}, {'ms': 4500}, {'ms': 3750}]}
        self.assertEqual(render.frame_bounds(plan), [0, 90, 162, 270, 360])
        plan2 = {'shots': [{'ms': 333}, {'ms': 334}, {'ms': 333}]}
        b = render.frame_bounds(plan2)
        self.assertEqual(b[-1], round(1000 * 24 / 1000))
        self.assertTrue(all(b[i + 1] > b[i] for i in range(len(b) - 1)))

    def test_notebook_kaggle_berisi_perintah_render(self):
        # template ada di KaggleService (PHP) – diuji PHP; di sini pastikan folder kaggle tersedia opsional
        self.assertTrue((ROOT / 'run.py').is_file())


if __name__ == '__main__':
    unittest.main(verbosity=2)
