import unittest
import tempfile
import argparse
import json
from pathlib import Path
import numpy as np
from PIL import Image
from pipeline import extract_glcm_features, pair, CONFIG, CLASSES, prepare, load_manifest

class PipelineTests(unittest.TestCase):
    def test_constant(self):
        f = extract_glcm_features(np.zeros((128,128,3), dtype=np.uint8))
        self.assertEqual(f.shape, (24,))
        np.testing.assert_allclose(f[:4], 0)
        np.testing.assert_allclose(f[8:16], 1)
        np.testing.assert_allclose(f[16:], 0)
        self.assertTrue(np.isfinite(f).all())

    def test_augmented_pair_matches(self):
        image = np.random.default_rng(1).integers(0,256,(128,128,3),dtype=np.uint8)
        with tempfile.TemporaryDirectory() as directory:
            path = Path(directory)/'image.png'
            Image.fromarray(image).save(path)
            im, features = pair(path, np.zeros(24), np.ones(24), np.random.default_rng(42))
            recovered = np.rint((im+1)*127.5).astype(np.uint8)
            np.testing.assert_allclose(features, extract_glcm_features(recovered))

    def test_schema_and_laravel(self):
        self.assertEqual(len(CONFIG['feature_names']),24)
        seeder = (Path(__file__).resolve().parents[1]/'database/seeders/DisorderClassSeeder.php').read_text()
        for slug in CLASSES:
            self.assertIn("'"+slug+"'",seeder)

    def test_prepare_split_and_integrity(self):
        with tempfile.TemporaryDirectory() as directory:
            root = Path(directory)
            rng = np.random.default_rng(7)
            for label in CLASSES:
                (root/label).mkdir()
                for i in range(7):
                    Image.fromarray(rng.integers(0,256,(16,16,3),dtype=np.uint8)).save(root/label/f'{i}.png')
            manifest = root/'manifest.json'
            args = argparse.Namespace(root=root, source='synthetic-test-only', manifest=manifest)
            prepare(args)
            first = manifest.read_bytes()
            prepare(args)
            self.assertEqual(first, manifest.read_bytes())
            data = load_manifest(manifest)
            for label in CLASSES:
                rows = [r for r in data['rows'] if r['label']==label]
                self.assertEqual([sum(r['split']==s for r in rows) for s in ['train','validation','test']], [5,1,1])
            Image.new('RGB',(16,16)).save(root/CLASSES[0]/'0.png')
            with self.assertRaisesRegex(ValueError, 'changed'):
                load_manifest(manifest)

    def test_conflicting_duplicate_rejected(self):
        with tempfile.TemporaryDirectory() as directory:
            root = Path(directory)
            for label in CLASSES[:2]:
                (root/label).mkdir()
                Image.new('RGB',(16,16)).save(root/label/'same.png')
            with self.assertRaisesRegex(ValueError, 'Duplicate'):
                prepare(argparse.Namespace(root=root,source='synthetic-test-only',manifest=root/'manifest.json'))

if __name__ == '__main__':
    unittest.main()

