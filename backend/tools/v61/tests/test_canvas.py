import sys
import unittest
from pathlib import Path
from unittest.mock import patch

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
from cartoons import choose
from planner import plan_project
from render import frame_bounds, canvas_mode
from validate import validate_project


class Decisions:
    model = 'test'

    def __init__(self, *_):
        pass

    def ask(self, stage, role, brief, fields):
        return {key: values[0] for key, values in fields.items()}

    def proof(self):
        return {'mode': 'mock'}


class TestCanvas(unittest.TestCase):
    @patch('local_director.Qwen', Decisions)
    def test_durations_and_speech(self):
        for prompt, effect in [('Ayah Menanam Uang','ant'),('Ibu Menggoreng Beras','music'),
                              ('Ibu Menanam Cabai','sambal')]:
            for seconds in (15,30,45,60):
                for fps in (24,30):
                    opts = dict(visual_engine='canvas2d',director='local',duration_seconds=seconds,fps=fps)
                    plan = plan_project(dict(prompt=prompt,options=opts))['plan']
                    self.assertTrue(canvas_mode(plan))
                    self.assertEqual(validate_project(plan), [])
                    self.assertEqual(frame_bounds(plan)[-1], seconds*fps)
                    self.assertEqual(plan['shots'][-1]['cue'],effect)
                    self.assertEqual(plan['style'], 'kampung_2d')
                    self.assertEqual(len(plan['shots']), {15:6,30:12,45:16,60:20}[seconds])
                    self.assertEqual(plan['shots'][-1]['beat'], 'punchline')

    @patch('local_director.Qwen', Decisions)
    def test_porch_cast_and_anchor(self):
        from validate import validate_shot
        for seconds in (15,30,45,60):
            opts = dict(visual_engine='canvas2d', director='local', duration_seconds=seconds, fps=30)
            plan = plan_project(dict(prompt='Bel Pintu Misterius', options=opts))['plan']
            self.assertEqual(validate_project(plan), [])
            self.assertEqual(frame_bounds(plan)[-1], seconds*30)
            self.assertEqual(plan['narrator']['voice'], 'F5')
            self.assertEqual([c['voice'] for c in plan['cast']], ['F4','F2'])
            self.assertTrue(all(sh['layout']=='porch' for sh in plan['shots']))
            cues = [s['cue'] for s in plan['shots']]
            self.assertLess(cues.index('ring'),cues.index('open'))
            self.assertTrue(validate_shot(dict(plan['shots'][0],props=[])))

    def test_location_hints_preserve_explicit_location(self):
        from story_assets import constrain_outline, scene_rule
        fields={}
        constrain_outline('Ibu menekan bel pintu',fields)
        self.assertEqual(fields['lokasi'],['gang'])
        constrain_outline('Ibu menekan bel pintu di kelas',fields)
        self.assertEqual(fields['lokasi'],['kelas'])
        self.assertIsNone(scene_rule('Tanpa bel pintu'))
        self.assertIsNone(scene_rule('Ibu menggoreng beras lalu Ayah menanam uang'))
        self.assertIsNone(choose('Bel pintu misterius, ternyata ada Pak RT.'))

    @patch('local_director.Qwen', Decisions)
    def test_family_voices_can_be_overridden(self):
        opts = dict(visual_engine='canvas2d', director='local', duration_seconds=30, fps=30,
                    narrator_voice='M2',actor_voices={'ayah':'M4','ibu':'F3'})
        plan = plan_project(dict(prompt='Ayah menanam uang', options=opts))['plan']
        self.assertEqual(plan['narrator']['voice'],'M2')
        self.assertEqual([c['voice'] for c in plan['cast']],['M4','F3'])
        self.assertEqual(plan['shots'][-1]['layout'],'coin')

    @patch('local_director.Qwen', Decisions)
    def test_measured_pause_and_subtitles(self):
        import json
        import tempfile
        import numpy as np
        from cartoons import EPISODES
        from voice import synth_plan, SR

        # Keep the timing test independent of speech model availability.
        audio = np.sin(np.arange(SR)*.09).astype(np.float32)*.2
        with tempfile.TemporaryDirectory() as folder, patch('voice.project_speech', return_value=(audio, 'test', None)), \
                patch('voice.clear_speech', side_effect=lambda x, *_: x):
            root = Path(folder)
            for title, *_ in EPISODES.values():
                for seconds in (15, 30, 45, 60):
                    opts = dict(visual_engine='canvas2d', director='local', duration_seconds=seconds, fps=30)
                    plan = plan_project(dict(prompt=title, options=opts))['plan']
                    (root / 'plan.json').write_text(json.dumps(plan))
                    synth_plan(root)
                    data = json.loads((root / 'voice.json').read_text())
                    lines = data['lines']
                    self.assertEqual(lines[-1]['global_start_ms'] - lines[-2]['global_end_ms'], 320)
                    self.assertEqual([x['speaker'] for x in lines].count('narrator'), 1)
                    captions = data['captions']
                    self.assertTrue(all(a['end_ms'] <= b['start_ms'] for a,b in zip(captions, captions[1:])))
                    self.assertLessEqual(captions[-1]['end_ms'], seconds*1000)

    def test_ambience_and_foley(self):
        import numpy as np
        from mix import SR, scene_ambience
        shots = [dict(set=place, ms=1000) for place in ('halaman', 'kelas', 'dapur')]
        room = scene_ambience(shots, 3*SR, 'komedi', 7)
        self.assertTrue(np.any(room[:SR]))
        self.assertFalse(np.any(room[SR:2*SR]))
        self.assertTrue(np.any(room[2*SR:]))
        self.assertFalse(np.any(scene_ambience(shots, 3*SR, 'off', 7)))

    def test_dialogue_pacing(self):
        from voice import delivery
        profile=dict(voice='F2',pitch=1)
        a=delivery('ibu','Kamu yang pencet bel?',profile,'look',2500)
        b=delivery('ibu','Wah, bunyi sekali lagi!',profile,'ring',2500)
        self.assertNotEqual(a['emotion'],b['emotion'])
        self.assertLess(a['speed'],b['speed'])
        self.assertLess(a['pitch'],b['pitch'])

    def test_preserves_custom_directions(self):
        self.assertEqual(choose('Video komedi Ayah menanam uang 45 detik'), 'koin')
        self.assertEqual(choose('Ibu menanam sayur di halaman rumah, kemudian Bapak datang membawa terasi dan ingin menanamnya supaya bisa langsung panen sambal.'), 'cabai')
        for prompt in ['Ayah menanam uang di kelas','Ibu menggoreng beras bersama Sari',
                       'Ayah menanam uang dan muncul robot','Ibu menanam cabai sendiri',
                       'Ibu menggoreng beras "Kok keras?"','Raka mengejar bola di lapangan']:
            self.assertIsNone(choose(prompt))
        self.assertFalse(canvas_mode({}))
        self.assertFalse(canvas_mode({'options':{'visual_engine':'blender3d'}}))

    @patch('local_director.Qwen', Decisions)
    def test_cartoon_narration_and_optional_music(self):
        for prompt in ['Ibu menanam cabai','Ayah menanam uang','Ibu menggoreng beras']:
            for mode in ('hybrid', 'single', 'dialogue'):
                opts = dict(visual_engine='canvas2d',director='local',duration_seconds=30,fps=30,
                            narration=mode,narrator_voice='F5',background='soft')
                plan = plan_project(dict(prompt=prompt,options=opts))['plan']
                self.assertEqual(plan['narrator']['voice'],'F5')
                self.assertEqual(plan['options']['background'],'soft')
                self.assertEqual(plan['options']['audio_profile'],'clear')
                narrators = [s['speech'][0]['speaker']=='narrator' for s in plan['shots']]
                self.assertEqual(all(narrators),mode=='single')
                self.assertEqual(any(narrators),mode!='dialogue')
                self.assertEqual(validate_project(plan), [])

    def test_bed_ducking_loop_and_mute(self):
        import numpy as np
        from mix import music_bed,SR
        duck = np.ones(61*SR, dtype=np.float32)
        self.assertIsNone(music_bed('off',len(duck),duck))
        original = music_bed('komedi',len(duck),duck)
        self.assertEqual(len(original),len(duck))
        duck[SR:2*SR] = .43
        mixed = music_bed('komedi',len(duck),duck)
        self.assertTrue(np.allclose(mixed,original*duck))
        self.assertLess(np.abs(mixed).max(),1)
        self.assertLess(np.abs(music_bed('soft',len(duck),duck)).max(),np.abs(mixed).max())
