import sys
import tempfile
import unittest
from pathlib import Path
from unittest.mock import patch

import numpy as np

sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
from common import CATALOG
from local_director import DirectorError, Qwen, missing_from_brief, spoken_line, story_brief
from planner import plan_project
from story_assets import constrain_outline, constraints
from voice import normalize_spoken, project_speech, write_wav
from mix import build_audio


class LocalDirectorTest(unittest.TestCase):
    def test_block_remote(self):
        for cfg in [{'url':'https://example.org'},{'model':'qwen3:cloud'},{'provider':'remote'}]:
            with self.assertRaisesRegex(DirectorError,'planner_unavailable'):
                Qwen(cfg,62)
        with patch.object(Qwen,'request',return_value={'models':[]}):
            with self.assertRaisesRegex(DirectorError,'model_missing'):
                Qwen({},62)
        with patch.object(Qwen,'request',side_effect=[{'models':[{'name':'qwen3:1.7b','digest':'abc'}]},
                {'remote_host':'external','details':{'family':'qwen3'},'capabilities':['completion']}] ):
            with self.assertRaisesRegex(DirectorError,'model_missing'):
                Qwen({},62)

    def test_unreachable_local_port(self):
        with patch('http.client.HTTPConnection.request',side_effect=ConnectionRefusedError):
            with self.assertRaisesRegex(DirectorError,'planner_unavailable'):
                Qwen({'url':'http://127.0.0.1:1'},62)

    def test_repair_limit(self):
        model='qwen3:1.7b'
        tags={'models':[{'name':model,'digest':'local','size_vram':0}]}
        show={'details':{'family':'qwen3'},'capabilities':['completion']}
        bad={'model':model,'done':True,'done_reason':'stop','message':{'content':'{"judul":'}}
        with patch.object(Qwen,'request',side_effect=[tags,show]+[bad,tags]*3):
            q=Qwen({},62)
            with self.assertRaisesRegex(DirectorError,'plan_invalid'):
                q.ask('B1','ide',{}, {'judul':20})
            self.assertEqual([s['stage'] for s in q.calls],['B1','B3','B3'])

    def test_explicit_brief(self):
        fields={}
        constrain_outline('Komedi Raka dan Sari berebut buku di kelas.',fields)
        self.assertEqual(fields,dict(utama=['raka'],teman=['sari'],lokasi=['kelas'],benda=['buku'],genre=['komedi']))
        self.assertEqual(constraints('Raka naik pesawat',30)['missing'],['pesawat'])
        self.assertEqual(constraints('Ayah menanam uang',30)['family'],'uang')

    def test_fresh_dialogue_alternative_and_final_cue(self):
        def select(self,stage,role,brief,fields,check=None):
            if stage=="B1.dialog":
                return {key:"Raka: Buku siapa ini?" for key in fields}
            if stage=='B1':
                out=dict(lokasi='kelas',utama='raka',teman='sari',benda='buku',kurang='pohon',
                         judul='Raka dan Sari Berebut Buku',masalah='berebut buku',
                         perubahan='tanpa narator',akhir='tanpa narator',genre='komedi')
            else:
                out={k:(v[0] if isinstance(v,list) else 'Raka: Buku siapa ini?') for k,v in fields.items()}
                if 'alternatif' in fields:
                    out['alternatif']='Coba buka halaman '+str(brief['shot'])
            check(out)
            return out
        idea='Raka dan Sari berebut buku. Ternyata buku itu kosong. Tanpa narator.'
        with patch.object(Qwen,'__init__',return_value=None),patch.object(Qwen,'ask',select),patch.object(Qwen,'proof',return_value={'mode':'ollama_local'}),patch.object(Qwen,'model','mock',create=True):
            p=plan_project({'prompt':idea,'options':{'director':'local','duration_seconds':30,'fps':30}})['plan']
        lines=[s['speech'][0] for s in p['shots']]
        self.assertEqual(lines[0]['words'],'Buku siapa ini?')
        self.assertEqual(lines[1]['words'],'Coba buka halaman 2')
        self.assertEqual(lines[-1]['words'],'Ternyata buku itu kosong!')
        self.assertEqual(set(v['speaker'] for v in lines),{'raka','sari'})

    def test_hallucinated_missing_prop(self):
        idea='Raka dan Sari berebut buku di kelas.'
        self.assertFalse(missing_from_brief('pohon',idea))
        self.assertFalse(missing_from_brief('buku',idea))
        self.assertTrue(missing_from_brief('payung','Raka membuka payung'))

    def test_duration_and_dialogue(self):
        def select(self,stage,role,brief,fields,check=None):
            if stage=="B1.dialog":
                return {key:"Raka: Buku siapa ini?" for key in fields}
            out={k:v[0] for k,v in fields.items()}
            if check:
                check(out)
            return out
        with patch.object(Qwen,'__init__',return_value=None),patch.object(Qwen,'ask',select),patch.object(Qwen,'proof',return_value={'mode':'ollama_local'}),patch.object(Qwen,'model','mock',create=True):
            for idea in ('Ibu Menggoreng Beras','Ayah Menanam Uang'):
                for seconds in (30,45,60):
                    p=plan_project({'prompt':idea,'options':{'director':'local','duration_seconds':seconds,'fps':30,'narration':'dialogue'}})['plan']
                    self.assertEqual(sum(s['ms'] for s in p['shots']),seconds*1000)
                    self.assertTrue(all(l['speaker']!='narrator' for s in p['shots'] for l in s['speech']))
                    self.assertEqual(len(p['shots']),round(seconds*.3))

    def test_explicit_ending(self):
        outline={'masalah':'komedi','perubahan':'tanpa narator','akhir':'tanpa narator'}
        brief=story_brief('Raka dan Sari berebut buku. Ternyata buku itu kosong. Tanpa narator.',outline)
        self.assertNotIn('narator',brief)
        self.assertEqual(outline['penutup'],'Ternyata buku itu kosong!')
        self.assertNotIn('narator',outline['perubahan'])

    def test_spoken(self):
        self.assertEqual(spoken_line('Raka: (kaget) “Kok tidak ada isinya?”'),'Kok tidak ada isinya?')
        self.assertEqual(spoken_line("Sari terkejut, 'Apa itu buku yang kosong?",'sari'),'Apa itu buku yang kosong?')
        self.assertEqual(spoken_line('Raka sedang memperhatikan buku di meja belajar.', 'raka'),'')
        self.assertEqual(spoken_line('Raka sedang memperhatikan buku di meja belajar.', 'narrator'),'Raka sedang memperhatikan buku di meja belajar.')
        self.assertEqual(normalize_spoken('pukul 06.30'),'pukul enam tiga puluh')
        self.assertIn('lima ribu rupiah',normalize_spoken('Rp5.000'))

    def test_private_reuse(self):
        with tempfile.TemporaryDirectory() as path, patch('voice.synth',return_value=(np.ones(17000)*.15,'Supertonic 3 M2',None)) as tts:
            for project,job,text in [('one','a','halo'),('one','b','halo'),('one','c','pagi'),('two','a','halo')]:
                project_speech(Path(path)/'animation'/project/job,None,'M2',text,1,1)
            self.assertEqual(tts.call_count,3)

    def test_damaged_wav(self):
        speech={'id':'s1_1','start_ms':0,'end_ms':500,'speaker':'narrator'}
        plan={'shots':[{'id':'s1','ms':1000,'speech':[speech]}]}
        with tempfile.TemporaryDirectory() as path:
            wav=Path(path)/'dialogue'/'s1_1.wav'
            wav.parent.mkdir()
            for data,error in [(None,'hilang'),(np.zeros(24000),'senyap'),(np.ones(48000)*.1,'durasi WAV')]:
                if data is not None:
                    write_wav(wav,data)
                with self.assertRaisesRegex(RuntimeError,error):
                    build_audio(path,plan,{})


if __name__=='__main__':
    unittest.main()
