import unittest, sys, json, tempfile, subprocess as sp
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT / "engine"))
import cli


class CheckPlan(unittest.TestCase):
    def setUp(self):
        temp = tempfile.TemporaryDirectory()
        self.addCleanup(temp.cleanup)
        self.path = Path(temp.name) / "uji.json"
        self.d = json.loads((ROOT / "contoh" / "nia.json").read_text())
        self.scene = self.d["scenes"][0]

    def invalid(self):
        self.path.write_text(json.dumps(self.d))
        with self.assertRaises(ValueError):
            cli.parse(self.path)

    def test_basic(self):
        for p in (ROOT / "contoh").glob("*.json"):
            cli.parse(p)

    def test_script(self):
        self.scene["python"] = "invalid"
        self.invalid()

    def test_missing_cast(self):
        self.scene["actors"][0]["id"] = "abc"
        self.invalid()

    def test_empty(self):
        self.d["scenes"] = []
        self.invalid()

    def test_color(self):
        self.d["cast"]["nia"]["color"] = "abc"
        self.invalid()

    def test_fps(self):
        self.scene["duration"] = 0.27
        self.invalid()

    def test_limit(self):
        self.scene["duration"] = 60
        self.invalid()

    def test_text(self):
        self.scene["caption"] = "abc\nxyz"
        self.invalid()

    def test_move(self):
        self.scene["actors"][0]["action"] = "walk"
        self.invalid()

    def test_position(self):
        self.scene["actors"][0]["x"] = float("nan")
        self.invalid()

    def test_duplicate(self):
        self.scene["actors"] *= 2
        self.invalid()

    def test_unknown(self):
        self.scene["location"] = "../../"
        self.invalid()

    def test_time(self):
        self.assertEqual(cli.timecode(60), "00:01:00,000")
        self.assertIn("00:00:05,000 --> 00:00:08,000", cli.captions(self.d["scenes"]))

    def test_wav(self):
        levels = cli.mouth(*cli.sound(ROOT / "contoh" / "nia.wav"), 8, 12)
        self.assertEqual(len(levels), 96)
        self.assertGreater(max(levels), 0.35)
        self.assertEqual(max(levels[36:60]), 0)

    def test_optional_story(self):
        from unittest.mock import patch

        answers = [
            {"models": [{"name": "qwen3:1.7b", "size": 12000000}]},
            {"response": "{}"},
            {"response": json.dumps(self.d)},
        ]
        args = cli.argparse.Namespace(prompt="Nia", model="qwen3:1.7b", out=self.path)
        with patch.object(cli, "local_api", side_effect=answers) as mock:
            cli.story(args)
            self.assertEqual(mock.call_count, 3)
        self.assertEqual(cli.parse(self.path)[1], 8)

    def test_safe_output(self):
        p = self.path.parent / "ada"
        p.mkdir()
        (p / "video.mp4").write_bytes(b"jaga")
        r = sp.run(
            [
                str(ROOT / "bin" / "studio"),
                "render",
                str(ROOT / "contoh" / "uji.json"),
                "--out",
                str(p),
            ],
            capture_output=True,
        )
        self.assertNotEqual(r.returncode, 0)
        self.assertEqual((p / "video.mp4").read_bytes(), b"jaga")


if __name__ == "__main__":
    unittest.main(verbosity=2)
