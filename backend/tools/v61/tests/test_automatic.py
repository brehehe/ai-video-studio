import sys
import unittest
from pathlib import Path
from unittest.mock import patch
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
from automatic import analyse, OBJECTS
from common import load_json, ROOT
from local_director import DirectorError
from planner import plan_project
from validate import validate_project


class InvalidDialogue:
    model = 'test'

    def __init__(self,*args):
        pass

    def ask(self, stage, role, brief, fields, check=None):
        if stage in ('B1.dialog',) or stage.startswith('B2'):
            raise DirectorError('plan_invalid · simulasi koreksi')
        if stage=='B1':
            return dict(lokasi='kelas',utama='raka',teman='sari',benda='buku',kurang='-',
                        judul='Buku Siapa',masalah='Berebut buku',perubahan='Halaman kosong',akhir='Buku itu kosong',genre='komedi')
        return {k:v[0] for k,v in fields.items()}

    def proof(self):
        return {'mode':'mock'}


@patch('local_director.Qwen',InvalidDialogue)
class AutomaticTest(unittest.TestCase):
    def build(self,prompt,seconds=30,**options):
        result=plan_project(dict(prompt=prompt,options=dict(director='local',duration_seconds=seconds,
                            fps=30,visual_engine='canvas2d',**options)))
        plan=result['plan']
        self.assertEqual(validate_project(plan),[])
        self.assertEqual(sum(sh['ms'] for sh in plan['shots']),seconds*1000)
        return plan

    def test_automatically_repair_failed_line_in_free_story(self):
        plan=self.build('Raka dan Sari berebut buku di kelas. Ternyata buku itu kosong.')
        self.assertIn(6,plan['planner']['repaired_lines'])
        self.assertEqual(plan['shots'][-1]['speech'][0]['words'],'Ternyata buku itu kosong!')

    def test_ui_names_resolve_to_vectors(self):
        library=load_json(ROOT.parent/'canvas/vectors.json')
        self.assertGreater(len(set(OBJECTS['names'].values())),700)
        self.assertTrue(set(OBJECTS['names'].values()).issubset(library))
        self.assertEqual([i['icon'] for i in analyse('Ibu memasak wortel')['items']],['carrot'])
        self.assertIsNone(analyse('Sari dan Raka di sekolah.'))
        self.assertIsNone(analyse('Raka mendengar suara sepeda motor lewat.'))
        self.assertIsNone(analyse('Raka tanpa kucing.'))

    def test_fishing_is_composed_from_idea(self):
        for duration in (15,20,30,45,60,90,120):
            plan=self.build('Kakek memancing di kolam susu',duration)
            self.assertEqual(plan['illustration']['liquid'],'susu')
            self.assertEqual(plan['illustration']['items'][0]['icon'],'cookie')
            self.assertEqual(plan['cast'][0]['id'],'kakek')
            self.assertEqual(plan['shots'][-1]['beat'],'punchline')
        second=self.build('Dika memancing ikan di danau',15,narration='single')
        self.assertEqual(second['illustration']['shore'],'danau')
        self.assertEqual(second['illustration']['items'][0]['icon'],'fish')
        self.assertTrue(all(s['speech'][0]['speaker']=='narrator' for s in second['shots']))

    def test_actions_objects_and_no_sound(self):
        for idea,kind in [('Nenek membawa termos ungu','give'),('Ibu memasak wortel','cook'),
                     ('Raka naik sepeda','ride'),('Ibu menanam mangga','grow'),('Ayah mengejar bebek','chase'),
                     ('Sari mencari kucing','find'),('Dika menerbangkan layang-layang','fly')]:
            plan=self.build(idea+' tanpa efek suara',15)
            self.assertEqual(plan['illustration']['kind'],kind)
            self.assertFalse(any(sh['sfx'] for sh in plan['shots']))

    def test_untrusted_draw_commands_are_rejected(self):
        plan=self.build('Nenek membawa termos ungu di halaman')
        recipe=plan['illustration']['items'][0]['recipe']
        self.assertEqual(recipe,dict(bentuk='botol',warna='ungu',detail='tutup'))
        recipe['bentuk']='image src'
        self.assertTrue(validate_project(plan))
        plan=self.build('Sari mencari kucing')
        plan['illustration']['items'][0]['icon']='../oops'
        self.assertTrue(validate_project(plan))
