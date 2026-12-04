import tempfile
import unittest
from pathlib import Path

from experiments import audit, grouped_split, read
from pipeline import CLASSES, save


class ExperimentTest(unittest.TestCase):
    def test_groups_are_kept_together_across_labels(self):
        rows = [dict(label=label, group=f'plant-{group}', checksum_sha256=f'{label}-{group}')
                for label in CLASSES for group in range(4)]
        grouped_split(rows, dict.fromkeys(CLASSES, 4))
        for group in range(4):
            self.assertEqual(len({row['split'] for row in rows if row['group'] == f'plant-{group}'}), 1)
        for label in CLASSES:
            self.assertEqual({row['split'] for row in rows if row['label'] == label},
                             {'train', 'validation', 'test'})
        for row in rows:
            row['group'] = 'single-plant'
        with self.assertRaises(ValueError):
            grouped_split(rows, dict.fromkeys(CLASSES, 4))

    def test_snapshot_rejects_missing_or_changed_file(self):
        with tempfile.TemporaryDirectory() as name:
            folder = Path(name)
            save(folder / 'inventory.json', [dict(id=1, label=CLASSES[0], file='1.png',
                                                 source='fixture', group=None, checksum_sha256='bad')])
            (folder / '1.png').write_bytes(b'changed')
            audit(folder)
            self.assertTrue(any('checksum berbeda' in item for item in read(folder / 'audit.json')['issues']))
            self.assertFalse((folder / 'split.json').exists())

    def test_snapshot_rejects_duplicate_pixels(self):
        import hashlib
        from PIL import Image

        with tempfile.TemporaryDirectory() as name:
            folder = Path(name)
            rows = []
            for i in range(2):
                file = folder / f'{i}.png'
                Image.new('RGB', (32, 32), 'green').save(file, compress_level=i)
                rows.append(dict(id=i, label=CLASSES[i], file=file.name, source='fixture', group=None,
                                 checksum_sha256=hashlib.sha256(file.read_bytes()).hexdigest()))
            self.assertNotEqual(rows[0]['checksum_sha256'], rows[1]['checksum_sha256'])
            save(folder / 'inventory.json', rows)
            audit(folder)
            self.assertTrue(any('gambar duplikat' in item for item in read(folder / 'audit.json')['issues']))
