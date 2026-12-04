import os, tempfile, unittest
from unittest.mock import patch
from fastapi.testclient import TestClient
from api import create_app

class ApiTest(unittest.TestCase):
    def test_missing_model(self):
        with tempfile.TemporaryDirectory() as root, patch.dict(os.environ, MODEL_ARTIFACTS=root):
            client = TestClient(create_app())
            self.assertFalse(client.get('/health').json()['model_loaded'])
            self.assertEqual(client.post('/predict',files={'image':('a.png',b'broken','image/png')}).status_code,503)
            self.assertEqual(client.post('/predict').status_code,422)

class DemoApiTest(unittest.TestCase):
    def test_demo_contract_and_invalid_images(self):
        from pathlib import Path
        import io
        from PIL import Image
        root = Path(__file__).parent/'artifacts/demo'
        if not (root/'model.keras').exists():
            self.skipTest('Generate demo separately with create_demo.py')
        with patch.dict(os.environ, MODEL_ARTIFACTS=str(root), ML_DEMO='0'):
            self.assertFalse(TestClient(create_app()).get('/health').json()['model_loaded'])
        with patch.dict(os.environ, MODEL_ARTIFACTS=str(root), ML_DEMO='1'):
            client = TestClient(create_app())
            self.assertTrue(client.get('/health').json()['is_demo'])
            data = io.BytesIO()
            Image.new('RGB',(32,32)).save(data,format='PNG')
            response = client.post('/predict',files={'image':('a.png',data.getvalue(),'image/png')})
            self.assertEqual(response.status_code,200)
            result = response.json()
            self.assertTrue(result['is_demo'])
            self.assertIn('bukan hasil identifikasi valid',result['warning'])
            self.assertEqual(len(result['scores']),6)
            self.assertAlmostEqual(sum(result['scores'].values()),1,places=5)
            self.assertEqual(client.post('/predict',files={'image':('a.png',b'broken','image/png')}).status_code,422)
            self.assertEqual(client.post('/predict',files={'image':('a.png',b'x'*(5*1024*1024+1),'image/png')}).status_code,413)

class PreprocessingTest(unittest.TestCase):
    def test_actual_features_without_model(self):
        import io
        import numpy as np
        from PIL import Image
        from pipeline import rgb, extract_glcm_features
        with tempfile.TemporaryDirectory() as root, patch.dict(os.environ, MODEL_ARTIFACTS=root):
            client = TestClient(create_app())
            data = io.BytesIO()
            Image.new('RGB', (24, 32), (40, 100, 200)).save(data, format='PNG')
            response = client.post('/preprocess', files={'image': ('photo.png', data.getvalue(), 'image/png')})
            self.assertEqual(response.status_code, 200)
            result = response.json()
            self.assertEqual(len(result['features']), 24)
            np.testing.assert_allclose(result['features'], extract_glcm_features(rgb(io.BytesIO(data.getvalue()))))
            self.assertEqual(client.post('/preprocess', files={'image': ('photo.png', b'broken')}).status_code, 422)
            self.assertEqual(client.post('/preprocess', files={'image': ('photo.png', b'x'*(5*1024*1024+1))}).status_code, 413)

class EvaluationArtifactsTest(unittest.TestCase):
    def test_valid_report_and_mismatched_artifacts(self):
        import hashlib
        import json
        from pathlib import Path
        from api import read_evaluation
        from pipeline import CLASSES

        with tempfile.TemporaryDirectory() as temp:
            folder = Path(temp)
            self.assertIsNone(read_evaluation(folder, 'model-a'))
            history = json.dumps({key: [0.5] for key in ('loss', 'accuracy', 'val_loss', 'val_accuracy')}).encode()
            (folder/'training_history.json').write_bytes(history)
            matrix = [[int(i == j) for j in range(6)] for i in range(6)]
            report = {label: {'precision': 1, 'recall': 1, 'f1-score': 1, 'support': 1} for label in CLASSES}
            metrics = dict(model_version='model-a', history_sha256=hashlib.sha256(history).hexdigest(),
                           class_names=CLASSES, accuracy=1, confusion_matrix=matrix, report=report)
            path = folder/'metrics.json'
            path.write_text(json.dumps(metrics))
            self.assertEqual(read_evaluation(folder, 'model-a')['confusion_matrix'], matrix)
            self.assertIsNone(read_evaluation(folder, 'model-b'))
            metrics['report'][CLASSES[0]]['support'] = 2
            path.write_text(json.dumps(metrics))
            self.assertIsNone(read_evaluation(folder, 'model-a'))
