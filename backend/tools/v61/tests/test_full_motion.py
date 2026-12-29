import json
import subprocess
import sys
import tempfile
import unittest

import numpy as np
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
from full_motion import MODEL, REVISION, inspect_clip
from render import render_final


class FullMotionTest(unittest.TestCase):
    def test_motion_assembly(self):
        with tempfile.TemporaryDirectory() as temp:
            root = Path(temp)
            clips = root/'kaggle'/'clips'
            clips.mkdir(parents=True)
            work = root/'work'
            work.mkdir()
            meta = dict(model=MODEL, revision=REVISION, gpu='test', clips=[])
            for i in (1, 2, 3):
                name = f'motion_{i}.mp4'
                count = 8*i+1
                subprocess.run(['ffmpeg','-v','error','-f','lavfi','-i','testsrc2=s=96x168:r=12',
                                '-frames:v',str(count),'-c:v','libx264',str(clips/name)],check=True)
                meta['clips'].append(dict(name=name, frames=count))
            (clips/'motion_result.json').write_text(json.dumps(meta))
            plan = dict(artwork={'full_motion':True}, fps=30, shots=[{'ms':v} for v in (8000,10000,12000)],
                        width=90, height=160, duration_ms=30000)
            render_final(work,plan,height=160)
            report = json.loads((work/'render_report.json').read_text())
            self.assertEqual(report['engine'], 'kaggle_ltx')
            self.assertEqual(report['bounds'], [0,240,540,900])
            self.assertTrue((work/'poster.png').is_file())
            frames = subprocess.check_output(['ffprobe','-v','error','-select_streams','v:0',
                    '-show_entries','stream=nb_frames','-of','csv=p=0',str(work/'artwork.mp4')])
            self.assertEqual(int(frames),900)
            (clips/'motion_1.mp4').unlink()
            with self.assertRaises(subprocess.CalledProcessError):
                render_final(work,plan,height=160)

    def test_lip_sync_assigns_face_centers_and_keeps_open_smiles_safe(self):
        from lip_sync import _assign_boxes, warp_mouth
        boxes = [(0.9, 70, 70, 30, 30, None), (0.9, 300, 80, 20, 20, None)]
        marks = {'Jaka': {'x': 70/360, 'y': 70/640}, 'Sari': {'x': 300/360, 'y': 80/640}}
        self.assertEqual(_assign_boxes(boxes, ['Jaka', 'Sari'], marks, 360, 640, {}),
                         {'Jaka': 0, 'Sari': 1})
        closed = {'cx': 300, 'cy': 80, 'width': 20, 'angle': 0.0, 'gap': 1.0}
        frame = np.full((640, 360, 3), 120, dtype=np.uint8)
        before = frame.copy()
        out, changed = warp_mouth(frame, closed, 0.8)
        self.assertTrue(changed)
        self.assertTrue(np.any(out != before))
        smiling = dict(closed, gap=20 * 0.27)
        frame2 = np.full((640, 360, 3), 120, dtype=np.uint8)
        out2, changed2 = warp_mouth(frame2, smiling, 1.0)
        self.assertFalse(changed2)
        self.assertTrue(np.array_equal(out2, frame2))

    def test_reject_static(self):
        with tempfile.TemporaryDirectory() as temp:
            video = Path(temp)/'empty.mp4'
            subprocess.run(['ffmpeg','-v','error','-f','lavfi','-i','color=black:s=96x168:r=12',
                            '-frames:v','9','-c:v','libx264',str(video)],check=True)
            with self.assertRaisesRegex(RuntimeError,'gerakan'):
                inspect_clip(video,9)

    def test_external_speech_keeps_voice_ids_and_never_substitutes_local_speech(self):
        from voice import synth_plan
        with tempfile.TemporaryDirectory() as temp:
            out = Path(temp)
            plan = dict(source='nonu_v2', schema='nonu_v2', options={}, artwork={'speech_model':'eleven_v3'},
                        fps=30, duration_ms=3000, cast=[{'id':'c1','voice':'M3'}],
                        shots=[{'id':'s1','ms':3000,'speech':[dict(speaker='c1',words='Halo!',start_ms=100,end_ms=2000)]}])
            (out/'plan.json').write_text(json.dumps(plan))
            (out/'nonu_input.json').write_text('{"scenes":[]}')
            with self.assertRaisesRegex(ValueError,'belum lengkap'):
                synth_plan(out)
            audio = out/'demo.mp3'
            subprocess.run(['ffmpeg','-v','error','-f','lavfi','-i','sine=frequency=540:duration=1',str(audio)],check=True)
            row = {'voice':'voice123','source':'ElevenLabs eleven_v3','words':'Halo!','path':str(audio)}
            (out/'speech_inputs.json').write_text(json.dumps({'s1_1':row}))
            result = synth_plan(out)
            self.assertEqual(['ElevenLabs eleven_v3'],result['sources'])
            self.assertEqual('voice123',json.loads((out/'voice.json').read_text())['lines'][0]['voice_id'])
