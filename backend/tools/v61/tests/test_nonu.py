"""Tes V6.2 NONU Studio v2.0: analisis ilustrasi lokal, builder rencana, ucapan, adapter."""
import json
import sys
import tempfile
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT))
sys.path.insert(0, str(ROOT / 'engine'))

import nonu  # noqa: E402
import validate  # noqa: E402


def make_ppm(path, w=48, h=64):
    rows = []
    for y in range(h):
        row = []
        for x in range(w):
            if y < h * 0.38:
                rgb = (110, 175, 235)  # langit biru
            else:
                rgb = (78, 165, 86)    # rumput hijau
            # objek hangat di sisi kanan-tengah
            if int(h * 0.25) <= y < int(h * 0.78) and int(w * 0.62) <= x < int(w * 0.92):
                rgb = (235, 120, 55)
            row.extend(rgb)
        rows.append(bytes(row))
    data = b'P6\n%d %d\n255\n' % (w, h) + b''.join(rows)
    Path(path).write_bytes(data)
    return path


def cast(engine_id='nc_test0001', name='Sari', voice='F2'):
    return {
        'id': engine_id, 'character_id': 'char-' + engine_id, 'label': name, 'name': name,
        'rig': 'dewasa', 'shirt': '4A6B8A', 'pants': '2E3440', 'hair': 'kuncir', 'hair_color': '2A201D',
        'face': '', 'apron': '', 'skin': 'E3B088', 'style_type': 'human_realistic',
        'voice': voice, 'pitch': 1.02, 'speed': 1.02, 'age': 28, 'gender': 'perempuan', 'custom': True,
        'aliases': ['sari'], 'prompt_dna': 'Sari 28 tahun',
    }


class NonuImageTest(unittest.TestCase):
    def test_analisis_ilustrasi_lokal_mengenali_langit_rumput_dan_palet(self):
        with tempfile.TemporaryDirectory() as td:
            img = make_ppm(Path(td) / 'ilustrasi.ppm')
            res = nonu.analyze_image(img)
        self.assertEqual(res['method'], 'local-cpu-ffmpeg-numpy')
        for k in ('light', 'mood', 'horizon_ratio', 'subject_side', 'palette', 'dominant_colors', 'camera_hint'):
            self.assertIn(k, res)
        self.assertGreater(res['green_bottom'], 0.02)
        self.assertGreater(res['brightness'], 0.35)
        self.assertTrue(0.25 <= res['horizon_ratio'] <= 0.9)
        self.assertIn(res['subject_side'], ('left', 'center', 'right'))
        for key in ('sky', 'ground', 'far', 'grass'):
            self.assertRegex(res['palette'][key], r'^[0-9A-F]{6}$')
        # langit asli biru → komponen biru cenderung lebih besar daripada merah
        sky = res['palette']['sky']
        self.assertGreater(int(sky[4:6], 16), int(sky[0:2], 16))

    def test_gambar_hilang_menimbulkan_galat(self):
        with self.assertRaises(FileNotFoundError):
            nonu.analyze_image('/tmp/tidak-ada-ilustrasi-nonu.png')

    def test_palet_dan_blocking_dari_ilustrasi_masuk_rencana(self):
        with tempfile.TemporaryDirectory() as td:
            d = Path(td)
            img = make_ppm(d / 'scene.ppm')
            data = {
                'project': {'id': 'p1', 'title': 'Bakso Sore', 'visual_style': 'human_realistic',
                            'narrative_raw': 'Sari bertemu penjual bakso.',
                            'options': {'narrator_voice': 'M1', 'bgm': True, 'title_mode': 'hook', 'fps': 30,
                                        'intro_text': 'Selamat sore.', 'outro_text': 'Sampai jumpa.'}},
                'characters': [cast(), cast('nc_test0002', 'Jaka', 'M3')],
                'scenes': [
                    {'scene_order': 1, 'narration_text': 'Sari: "Pak, satu bakso hangat ya."', 'duration_sec': 5.0,
                     'action_emotion': 'memesan dengan ramah', 'character_ids': ['nc_test0001', 'nc_test0002'],
                     'illustration_path': str(img)},
                    {'scene_order': 2, 'narration_text': 'Narator: Mereka tertawa bersama.', 'duration_sec': 4.0,
                     'action_emotion': 'tertawa', 'character_ids': ['nc_test0001', 'nc_test0002'], 'illustration_path': None},
                ],
            }
            (d / 'nonu_input.json').write_text(json.dumps(data))
            res = nonu.build_plan(d)
            plan = json.loads((d / 'plan.json').read_text())
        self.assertTrue(res['ok'])
        self.assertEqual(plan['schema'], 'nonu_v2')
        self.assertEqual(plan['style'], 'human_realistic')
        self.assertEqual(plan['fps'], 30)
        self.assertEqual(validate.validate_project(plan), [])
        self.assertEqual(plan['options']['background'], 'soft')
        self.assertEqual(len(plan['shots']), 4)  # intro + 2 scene + outro
        intro, s1, s2, outro = plan['shots']
        self.assertEqual((intro['kind'], outro['kind']), ('intro', 'outro'))
        self.assertIn('palette', s1)
        self.assertIn('ground', s1['palette'])
        self.assertNotIn('palette', s2)
        self.assertEqual(s1['palette'], {k: s1['palette'][k] for k in ('sky', 'ground', 'far', 'grass')})
        self.assertTrue(any('blocking' == k for k in s1.keys()))
        # semua cast kustom diakui validator
        self.assertEqual(len(plan['cast']), 2)
        self.assertTrue(all(c.get('custom') for c in plan['cast']))
        self.assertTrue(all(c.get('style_type') == 'human_realistic' for c in plan['cast']))
        # batas frame kontinu dan berakhir sesuai durasi total
        prev = 0
        for sh in plan['shots']:
            self.assertEqual(sh['start_frame'], prev)
            self.assertGreater(sh['end_exclusive'], prev)
            prev = sh['end_exclusive']
        self.assertEqual(plan['shots'][-1]['end_exclusive'], round(plan['duration_ms'] * 30 / 1000))

    def test_ucapan_inline_nama_alias_dan_maksimum_empat_baris(self):
        chars = [cast(), cast('nc_test0002', 'Penjual Bakso', 'M1')]
        chars[1]['aliases'] = ['penjual bakso', 'penjual', 'pak udin']
        text = ('Sari: "Pak, satu bakso hangat ya." Penjual Bakso: "Siap, sebentar ya." '
                'Narator: Sari tersenyum melihat kuah hangat menguap.')
        lines = nonu.extract_speech(text, chars, ['nc_test0001', 'nc_test0002'])
        self.assertEqual([l['speaker'] for l in lines], ['nc_test0001', 'nc_test0002', 'narrator'])
        self.assertEqual(lines[0]['words'], 'Pak, satu bakso hangat ya.')
        self.assertIn('Siap, sebentar ya.', lines[1]['words'])
        many = nonu.extract_speech('Narator: satu. Narator: dua. Narator: tiga. Narator: empat. Narator: lima.', chars, [])
        self.assertLessEqual(len(many), 4)

    def test_tanpa_cast_boleh_dengan_tanda_allow_empty(self):
        with tempfile.TemporaryDirectory() as td:
            d = Path(td)
            data = {
                'project': {'id': 'p2', 'title': 'Edukasi Awan', 'visual_style': '3d_cartoon',
                            'narrative_raw': 'Awan bergerak di langit biru.',
                            'options': {'narrator_voice': 'M2', 'bgm': False, 'title_mode': 'none', 'fps': 30}},
                'characters': [],
                'scenes': [{'scene_order': 1, 'narration_text': 'Awan bergerak di langit biru.', 'duration_sec': 4.0,
                            'action_emotion': '', 'character_ids': [], 'illustration_path': None}],
            }
            (d / 'nonu_input.json').write_text(json.dumps(data))
            nonu.build_plan(d)
            plan = json.loads((d / 'plan.json').read_text())
        self.assertEqual(plan['title_mode'], 'none')
        self.assertEqual(plan['narration'], 'single_narrator')
        self.assertEqual(plan['options']['background'], 'off')
        self.assertEqual(validate.validate_project(plan), [])
        self.assertTrue(all(sh['cast'] == [] for sh in plan['shots']))
        self.assertTrue(all(sh.get('allow_empty_cast') for sh in plan['shots']))
        self.assertEqual(len(plan['shots']), 2)  # scene + penutup minimal 2 shot


if __name__ == '__main__':
    unittest.main(verbosity=2)
