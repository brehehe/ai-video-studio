import sys
import unittest
from unittest.mock import Mock
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
from sound_design import design, assign_voices
from common import CATALOG
from voice import synth
from story_assets import constraints
from cartoons import episode
from validate import validate_project
from mix import synth_sfx, warung_audio, SR, write_wav
from tempfile import TemporaryDirectory
import numpy as np


class SoundTest(unittest.TestCase):
    def setUp(self):
        self.plan = dict(options={}, cast=[dict(id='ibu', voice='nina'),dict(id='bu_warung',voice='F2')],
                         shots=[dict(ms=3000, speech=[dict(speaker=k, words='Siapa di sana?', start_ms=100, end_ms=2750)])
                                for k in ('narrator','ibu','bu_warung')])

    def test_distinct(self):
        design(self.plan, 'Komedi', {'narrator_voice':'F2', 'actor_voices':{'ibu':'F1'}})
        self.assertEqual(self.plan['narrator_id'], 'F2')
        self.assertEqual([x['voice'] for x in self.plan['cast']], ['F1','F3'])
        assign_voices(self.plan)
        self.assertEqual([x['voice'] for x in self.plan['cast']], ['F1','F3'])

    def test_warung_tracks_match_dialog_level_and_do_not_overrun_end(self):
        with TemporaryDirectory() as directory:
            out = Path(directory)
            (out/'assets').mkdir()
            for file in ('gerobak', 'warung', 'denting'):
                write_wav(out/'assets'/f'{file}.wav', np.full(3*SR, .04, dtype=np.float32))
            for n in (SR, 6*SR):
                fx = np.zeros(n)
                cues = []
                schedule = [dict(shot='s1', text_display='Oh... nyicip.', end_ms=500),
                            dict(shot='s2', text_display='Pak, tiga!', end_ms=round(n*1000/SR))]
                music, background = warung_audio(out, np.full(n, .1), np.ones(n), schedule, fx, cues, 30)
                self.assertAlmostEqual(np.sqrt(np.mean(music**2)), .01)
                self.assertLess(np.max(background), .01)
                self.assertEqual([c['at_ms'] for c in cues], [400, round(n*1000/SR)-100])
                self.assertGreater(fx[-1], 0)

    def test_warung_midline_cue_uses_phrase_caption(self):
        with TemporaryDirectory() as directory:
            out = Path(directory)
            (out/'assets').mkdir()
            for file in ('gerobak', 'warung', 'denting'):
                write_wav(out/'assets'/f'{file}.wav', np.full(5*SR, .04, dtype=np.float32))
            n = 10*SR
            fx = np.zeros(n)
            cues = []
            schedule = [dict(id='s2_1', shot='s2', text_display='Oh... nyicip. Terus pentolnya ke mana?', end_ms=4000)]
            caps = [dict(line_id='s2_1', text='Oh... nyicip.', start_ms=800, end_ms=1600),
                    dict(line_id='s2_1', text='Terus pentolnya ke mana?', start_ms=1600, end_ms=4000)]
            warung_audio(out, np.full(n, .1), np.ones(n), schedule, fx, cues, 30, captions=caps)
            self.assertEqual([c['at_ms'] for c in cues], [1500])
            self.assertGreater(fx[round(1.5*SR)+20], 0)

    def test_fail_closed(self):
        engine=Mock(failed={})
        engine._speak_super.side_effect=ValueError('gagal')
        with self.assertRaisesRegex(RuntimeError, 'Supertonic'):
            synth(engine,'M2','Halo',1,1)
        self.assertEqual(len(engine.method_calls),1)
        with self.assertRaises(ValueError):
            synth(engine,'omar','Halo',1,1)

    def test_fx(self):
        prompt = 'Terdengar suara sepeda motor lewat, bel berbunyi, lalu Ibu membuka pintu.'
        self.assertFalse(constraints(prompt,30).get('missing'))
        self.assertIn('motor',constraints('Raka naik sepeda motor.',30)['missing'])
        design(self.plan,prompt,{})
        self.assertEqual(self.plan['options']['background'],'misteri')
        self.assertEqual([s['sfx'][0]['sound'] for s in self.plan['shots']],['motor','bel','buka_pintu'])
        for fx in CATALOG['sfx']:
            sound=synth_sfx(fx)
            self.assertTrue(np.isfinite(sound).all() and np.max(np.abs(sound))>.005,fx)
        design(self.plan,'Tanpa efek suara dan tanpa musik',{})
        self.assertEqual(self.plan['options']['background'],'off')
        self.assertFalse(any(s['sfx'] for s in self.plan['shots']))

    def test_visitor(self):
        q=Mock(model='test')
        q.ask.side_effect=lambda a,b,c,fields:{k:v[0] for k,v in fields.items()}
        q.proof.return_value={'mode':'ollama_local'}
        for sec in (15,30,45,60):
            for mode in ('hybrid','single','dialogue'):
                opts=dict(duration_seconds=sec,duration_ms=sec*1000,seed=12,fps=30)
                p=episode('Bel Pintu Misterius',opts,dict(narration=mode),q)['plan']
                design(p,'Bel Pintu Misterius',{})
                self.assertFalse(validate_project(p))
                self.assertEqual(sum(s['ms'] for s in p['shots']),sec*1000)
                self.assertIn('motor',[e['sound'] for sh in p['shots'] for e in sh['sfx']])
