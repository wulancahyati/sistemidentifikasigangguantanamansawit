"""Integration test with temporary synthetic data; never research metrics."""
import argparse
import contextlib
import io
import json
import tempfile
import unittest
from pathlib import Path

import numpy as np
from PIL import Image

from pipeline import CLASSES, pair, prepare, run


class HybridIntegrationTest(unittest.TestCase):
    def test_training_evaluation_and_reload(self):
        import tensorflow as tf
        with tempfile.TemporaryDirectory(prefix='sawit-dummy-test-') as directory:
            root = Path(directory)
            rng = np.random.default_rng(42)
            for label in CLASSES:
                (root / label).mkdir()
                for index in range(3):
                    image = rng.integers(0, 256, (32, 32, 3), dtype=np.uint8)
                    Image.fromarray(image).save(root / label / f'{index}.png')
            manifest = root / 'manifest.json'
            with contextlib.redirect_stdout(io.StringIO()):
                prepare(argparse.Namespace(root=root, source='SYNTHETIC TEST ONLY', manifest=manifest))
            artifacts = root / 'artifacts'
            args = argparse.Namespace(command='train', manifest=manifest, artifacts=artifacts, epochs=1, weights='none')
            run(args)
            for name in ['model.keras', 'class_names.json', 'feature_config.json', 'normalization.json',
                         'manifest.json', 'experiment.json', 'training_history.json']:
                self.assertTrue((artifacts / name).is_file(), name)
            model = tf.keras.models.load_model(artifacts / 'model.keras')
            self.assertEqual([tuple(t.shape[1:]) for t in model.inputs], [(128,128,3),(24,)])
            norm = json.loads((artifacts / 'normalization.json').read_text())
            data = json.loads(manifest.read_text())
            from pipeline import extract_glcm_features, rgb
            train_features = np.stack([extract_glcm_features(rgb(r['path'])) for r in data['rows'] if r['split']=='train'])
            np.testing.assert_allclose(norm['mean'], train_features.mean(0))
            im, gl = pair(data['rows'][0]['path'], np.array(norm['mean']), np.array(norm['scale']))
            inputs = {'image_input': im[None], 'glcm_input': gl.astype('float32')[None]}
            scores = model(inputs, training=False).numpy()
            self.assertEqual(scores.shape, (1,6))
            self.assertTrue(np.isfinite(scores).all())
            np.testing.assert_allclose(scores.sum(1), 1, atol=1e-6)
            # Both branches must actually influence the fused classifier.
            with tf.GradientTape() as tape:
                image = tf.convert_to_tensor(inputs['image_input'])
                features = tf.convert_to_tensor(inputs['glcm_input'])
                tape.watch([image, features])
                score = model({'image_input':image, 'glcm_input':features}, training=False)[0,0]
            for gradient in tape.gradient(score, [image, features]):
                self.assertIsNotNone(gradient)
                self.assertGreater(float(tf.reduce_sum(tf.abs(gradient))), 0)
            model.save(artifacts / 'roundtrip.keras')
            restored = tf.keras.models.load_model(artifacts / 'roundtrip.keras')
            np.testing.assert_allclose(scores, restored(inputs, training=False).numpy(), atol=1e-6)
            args.command = 'evaluate'
            run(args)
            metrics = json.loads((artifacts / 'metrics.json').read_text())
            self.assertEqual(np.array(metrics['confusion_matrix']).shape, (6,6))
            self.assertEqual(np.sum(metrics['confusion_matrix']), 6)
            for label in CLASSES:
                self.assertEqual(metrics['report'][label]['support'], 1)
            for average in ['macro avg','weighted avg']:
                for name in ['precision','recall','f1-score']:
                    self.assertTrue(np.isfinite(metrics['report'][average][name]))
            with self.assertRaisesRegex(ValueError, 'new artifacts'):
                args.command = 'train'
                run(args)


if __name__ == '__main__':
    unittest.main()
