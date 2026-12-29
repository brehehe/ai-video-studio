import json
import tempfile
import unittest
import wave
from pathlib import Path
from unittest.mock import patch
from test_nonu import cast
import numpy as np
import face_motion
import creative
import nonu
import voice


class CreativeTest(unittest.TestCase):
    def test_face_motion_matches_marks_instead_of_position_or_cast_order(self):
        boxes = [(.91,180,200,50,80,None),(.96,30,201,50,80,None)]
        marks = {'A':dict(x=.15,y=.5),'B':dict(x=.90,y=.5),'C':dict(x=.5,y=.1)}
        self.assertEqual(face_motion.bind(marks,boxes,200,400),{'A':1,'B':0})
        self.assertEqual(face_motion.bind({},boxes,200,400),{})

    def test_jaw_drive_waits_for_correct_speaker_and_audio_start(self):
        levels = voice.envelope(np.ones(24000),500,1000,2000,3000,30)
        self.assertEqual(levels,[0.0]*15+[1.0]*15+[0.0]*30)
        lines=[dict(speaker='a',shot='s',envelope=levels,start_ms=500,end_ms=1000,text='Hallo?')]
        shot=dict(id='s',start_frame=90,end_exclusive=150)
        a=face_motion.speech_curves(shot,'a',lines,30)
        b=face_motion.speech_curves(shot,'b',lines,30)
        self.assertTrue(all(not any(v) for v in b+a[:15]+a[30:]))
        self.assertGreater(a[20][0],.8)

    def test_storyboard_and_single_scene_revision(self):
        data = dict(prompt='Jaka membawa baskom', characters=[{'name':'Jaka'}], seed=12, duration=15, revise=1)
        scene = dict(speaker='Jaka', words='Bawa baskom saja!', action_emotion='Jaka berjalan membawa baskom',
                     location='gang', camera='dekat', illustration='Jaka di depan warung.')
        with patch.object(creative, 'ask',return_value={'scenes':[scene]}) as ask:
            result = creative.storyboard(data)
            self.assertEqual(result['scenes'][0]['narration_text'], 'Jaka: "Bawa baskom saja!"')
            self.assertEqual(ask.call_args.args[3]['scenes']['maxItems'],1)
        with patch.object(creative, 'ask',return_value={'scenes':[dict(scene, speaker='Sari')]}):
            with self.assertRaises(ValueError):
                creative.storyboard(data)

    def test_carry_and_recorded_dialog_duration(self):
        with tempfile.TemporaryDirectory() as td:
            folder = Path(td)
            take = folder/'take.wav'
            with wave.open(str(take),'wb') as w:
                w.setparams((1,2,48000,0,'NONE',''))
                w.writeframes(bytes.fromhex('002000e0')*72000)
            scenes = [dict(scene_order=i+1, duration_sec=2.5, recording=str(take),
                           narration_text='Jaka: "Kuahnya banyak!"', action_emotion=emotion,
                           direction={'location':'gang','camera':'lebar'}, character_ids=['nc_test0001','nc_test0002'])
                      for i,emotion in enumerate(['Jaka berjalan membawa baskom, Sari terkejut','Sari tertawa'])]
            data=dict(project=dict(title='Baskom',options=dict(ratio='16:9',resolution='fullhd')),
                      characters=[cast(),dict(cast('nc_test0002','Jaka','M2'),aliases=['jaka'])], scenes=scenes)
            (folder/'nonu_input.json').write_text(json.dumps(data))
            nonu.build_plan(folder)
            voice.synth_plan(folder)
            plan=json.loads((folder/'plan.json').read_text())
            self.assertEqual(plan['width'],1920)
            self.assertGreater(plan['duration_ms'],6000)
            for shot in plan['shots']:
                self.assertNotIn('mangkok',shot['props'])
                self.assertNotIn('sendok',shot['props'])
                self.assertEqual(shot['speech'][0]['source'],'Rekaman pengguna')
                self.assertEqual([a['who'] for a in shot['actions'] if a.get('target')=='baskom'],['nc_test0002'])
                self.assertLess(shot['speech'][0]['end_ms'],shot['ms'])
