import hashlib
import json
import numpy as np
from pipeline import CLASSES, CONFIG

RUN_ARTIFACTS = ('model.keras', 'class_names.json', 'feature_config.json', 'normalization.json',
                 'training_history.json', 'metrics.json', 'manifest.json')


def artifact_hashes(folder):
    return {name: hashlib.sha256((folder / name).read_bytes()).hexdigest() for name in RUN_ARTIFACTS}


def read_evaluation(folder, version):
    """Expose test results only if tied to this model and internally consistent."""
    try:
        metrics = json.loads((folder/'metrics.json').read_text())
        history_bytes = (folder/'training_history.json').read_bytes()
        if metrics['history_sha256'] != hashlib.sha256(history_bytes).hexdigest():
            return None
        history = json.loads(history_bytes)
        matrix = np.asarray(metrics['confusion_matrix'])
        if (metrics['model_version'] != version or metrics['class_names'] != CLASSES
                or matrix.shape != (6, 6) or matrix.dtype.kind not in 'iu'
                or (matrix < 0).any() or not matrix.sum()):
            return None
        rows = matrix.sum(axis=1)
        cols = matrix.sum(axis=0)
        correct = matrix.diagonal()
        for i, label in enumerate(CLASSES):
            row = metrics['report'][label]
            precision = correct[i]/cols[i] if cols[i] else 0
            recall = correct[i]/rows[i] if rows[i] else 0
            f1 = 2*precision*recall/(precision+recall) if precision+recall else 0
            if row['support'] != rows[i] or not np.allclose(
                    [row['precision'], row['recall'], row['f1-score']],
                    [precision, recall, f1]):
                return None
        if not np.isclose(metrics['accuracy'], correct.sum()/matrix.sum()):
            return None
        keys = ('loss', 'accuracy', 'val_loss', 'val_accuracy')
        values = np.asarray([history[k] for k in keys], dtype=float)
        if values.ndim != 2 or not values.shape[1] or not np.isfinite(values).all():
            return None
        return dict(accuracy=metrics['accuracy'], confusion_matrix=matrix.tolist(),
                    report={label: metrics['report'][label] for label in CLASSES},
                    history={key: values[i].tolist() for i, key in enumerate(keys)})
    except (OSError, ValueError, TypeError, KeyError, OverflowError):
        return None


def infer(model, rgb, glcm):
    scores = np.asarray(model({'image_input':rgb[None], 'glcm_input':glcm.astype('float32')[None]}, training=False))[0]
    if scores.shape != (6,) or not np.isfinite(scores).all() or (scores < 0).any() or (scores > 1).any() or abs(float(scores.sum())-1) > .001:
        raise ValueError()
    return scores


def load_model(folder, demo_mode, require_report=False):
    classes = json.loads((folder/'class_names.json').read_text())
    config = json.loads((folder/'feature_config.json').read_text())
    norm = json.loads((folder/'normalization.json').read_text())
    demo = (folder/'DEMO').exists()
    if demo != demo_mode:
        raise ValueError('Mode artifacts berbeda dengan mode layanan')
    if classes != CLASSES or config != CONFIG:
        raise ValueError('Mapping atau konfigurasi fitur tidak konsisten')
    mean, scale = np.asarray(norm['mean']), np.asarray(norm['scale'])
    if mean.shape != (24,) or scale.shape != (24,) or not np.isfinite(mean).all() or not np.isfinite(scale).all() or (scale <= 0).any():
        raise ValueError('Normalisasi tidak valid')
    import tensorflow as tf
    model = tf.keras.models.load_model(folder/'model.keras', compile=False)
    if {x.name.split(':')[0]: tuple(x.shape[1:]) for x in model.inputs} != {'image_input': (128,128,3), 'glcm_input': (24,)} or tuple(model.output_shape) != (None,6):
        raise ValueError('Shape model tidak konsisten')
    version = hashlib.sha256((folder/'model.keras').read_bytes()).hexdigest()
    evaluation = read_evaluation(folder, version)
    if require_report:
        manifest = json.loads((folder/'manifest.json').read_text(encoding='utf-8'))
        test = [row for row in manifest['rows'] if row['split'] == 'test']
        support = [sum(row['label'] == label for row in test) for label in CLASSES]
        if evaluation is None or support != np.sum(evaluation['confusion_matrix'], axis=1).tolist():
            raise ValueError('Laporan evaluasi hilang atau tidak konsisten')
    infer(model, np.zeros((128,128,3), np.float32), np.zeros(24, np.float32))
    return dict(model=model, mean=mean, scale=scale, demo=demo, error=None,
                version=version, evaluation=evaluation)
